<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;

/**
 * Rejects tokens whose `issued_at` (stored in the Sanctum token's `name` column)
 * differs from the current server clock by more than the configured skew.
 *
 * We track `issued_at` as the timestamp on `personal_access_tokens.created_at`
 * because Sanctum's token model exposes it directly.
 */
class TokenSkewMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token && $token->created_at) {
            $now = now();
            $maxSkewSeconds = config('lexroute.token_skew_seconds', 60);
            $minAllowed = $now->copy()->subYears(1);
            $maxAllowed = $now->copy()->addSeconds($maxSkewSeconds);

            if ($token->created_at->greaterThan($maxAllowed)) {
                throw DomainException::of('token_skew_exceeded', 'Token was issued beyond the accepted clock skew.', 401);
            }
            if ($token->created_at->lessThan($minAllowed)) {
                throw DomainException::of('token_expired', 'Token is older than the maximum session age.', 401);
            }
        }

        return $next($request);
    }
}
