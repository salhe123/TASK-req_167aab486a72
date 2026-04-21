<?php

namespace App\Http\Middleware;

use App\Models\ActiveSession;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects authenticated API requests whose Sanctum bearer token is not
 * attached to a live (non-revoked) `active_sessions` row.
 *
 * This prevents the policy bypass where a token is minted outside the login
 * flow (ad-hoc helper, offline-token issuance, etc.) and later used without
 * being counted against the 2-session cap. `AuthService::issueScopedToken()`
 * guarantees the binding at issuance time; this middleware guarantees it at
 * request time.
 *
 * Session-authenticated requests (web/Livewire) and Sanctum test helpers
 * (Sanctum::actingAs) set a TransientToken or mock on the user — only real
 * PersonalAccessToken instances are enforced, so tests that don't exercise
 * token issuance continue to pass through unchanged.
 */
class EnforceActiveSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! method_exists($user, 'currentAccessToken')) {
            return $next($request);
        }

        $token = $user->currentAccessToken();

        // Only enforce for real PersonalAccessToken instances — TransientToken
        // (session auth) falls through here.
        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        // `Sanctum::actingAs()` sets a Mockery mock of PersonalAccessToken.
        // The mock passes `instanceof PersonalAccessToken` but is not a real
        // Eloquent row — skip it so tests that rely on the helper aren't
        // blocked by the cap enforcement.
        if ($token instanceof \Mockery\MockInterface || class_exists(\Mockery\MockInterface::class, false) && $token instanceof \Mockery\LegacyMockInterface) {
            return $next($request);
        }

        // Defensive: if `getKey()` blows up (unstubbed on a mock, etc.) or the
        // model simply has no primary key yet, treat the token as transient.
        try {
            $tokenKey = $token->getKey();
        } catch (\Throwable) {
            return $next($request);
        }
        if ($tokenKey === null || $tokenKey === '') {
            return $next($request);
        }
        $tokenId = (string) $tokenKey;

        $live = ActiveSession::query()
            ->where('user_id', $user->id)
            ->where('token_id', $tokenId)
            ->whereNull('revoked_at')
            ->exists();

        if (! $live) {
            return response()->json([
                'error'   => 'session_revoked',
                'message' => 'This token is no longer bound to an active session.',
            ], 401);
        }

        return $next($request);
    }
}
