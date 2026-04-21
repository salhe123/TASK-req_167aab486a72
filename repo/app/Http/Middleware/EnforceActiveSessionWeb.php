<?php

namespace App\Http\Middleware;

use App\Models\ActiveSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the active-session policy on **web (session-authenticated) paths**
 * so Livewire and blade requests obey the same cap/revocation rules as
 * bearer-token API requests.
 *
 * How it works:
 *   1. Web login stores the Sanctum token id in the Laravel session
 *      (`LoginController::login` → `session->put('lex_token_id', …)`).
 *   2. Every subsequent authenticated request hits this middleware, which
 *      looks up the matching `active_sessions` row and refuses the request
 *      when it's missing or `revoked_at` is set (admin revoke, session
 *      eviction, cap enforcement from a new login).
 *   3. On refusal, the Laravel session is invalidated and the user is
 *      redirected to the login page so they can re-authenticate.
 *
 * This closes the gap where a bearer-token issued via `AuthService::issueScopedToken`
 * is enforced, but the equivalent session cookie was not.
 */
class EnforceActiveSessionWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $tokenId = $request->session()->get('lex_token_id');

        // If there's no token id stored in the session, this is a session we
        // can't bind to an active_sessions row (e.g. a manually-created
        // session in tests). Leave untouched — `auth` middleware already
        // guarded the route and there's no cap policy to validate against.
        if (! $tokenId) {
            return $next($request);
        }

        $live = ActiveSession::query()
            ->where('user_id', Auth::id())
            ->where('token_id', $tokenId)
            ->whereNull('revoked_at')
            ->exists();

        if (! $live) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->withErrors([
                'username' => 'Your session has been ended. Please sign in again.',
            ]);
        }

        return $next($request);
    }
}
