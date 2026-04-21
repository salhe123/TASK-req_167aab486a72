<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Runs last in the pipeline. After TenancyMiddleware has resolved the tenant,
 * this middleware SETs app.tenant_id on the PostgreSQL session so RLS policies
 * activate. Also resets the setting after the response so pooled connections
 * don't leak between requests.
 */
class BindTenantConnection
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next)
    {
        $tenantId = $this->context->id();

        if ($tenantId) {
            DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tenantId]);
        }

        try {
            return $next($request);
        } finally {
            DB::statement("SELECT set_config('app.tenant_id', '', false)");
        }
    }
}
