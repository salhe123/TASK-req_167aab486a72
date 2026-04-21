<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Resolves the tenant from the authenticated user and stashes it in TenantContext.
 * Must run AFTER `auth:sanctum`. If no user is authenticated this bails with 401.
 *
 * Note on lifecycle: TenantContext is a container singleton. `terminate()` runs
 * after the response is sent so that under long-lived worker models (Octane,
 * queue workers reused between jobs) the tenant id from one request cannot
 * leak into the next. Also resets the Postgres `app.tenant_id` session var.
 */
class TenancyMiddleware
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            throw new HttpException(401, 'Authentication is required.');
        }

        if (empty($user->tenant_id)) {
            throw new HttpException(500, 'Authenticated user has no tenant.');
        }

        $this->context->set($user->tenant_id);

        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        $this->context->clear();
        try {
            \Illuminate\Support\Facades\DB::statement("SELECT set_config('app.tenant_id', '', false)");
        } catch (\Throwable) {
            // Swallow: DB may not be reachable during shutdown; the next
            // request will set its own context before any query runs anyway.
        }
    }
}
