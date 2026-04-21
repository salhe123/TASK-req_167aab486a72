<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function showForm()
    {
        if (Auth::check()) {
            return redirect()->to('/requests');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username'  => 'required|string',
            'password'  => 'required|string',
            'tenant_id' => 'required|uuid',
        ]);

        $user = User::query()
            ->where('username', $data['username'])
            ->where('tenant_id', $data['tenant_id'])
            ->first();

        if (! $user) {
            return back()->withErrors(['username' => 'Invalid credentials.'])->withInput();
        }

        // Mint a stable per-workstation nonce on first web login so different
        // browsers with identical UA/IP don't collapse to the same fingerprint
        // (which would defeat the concurrent-workstation blocking rule). Same
        // cookie name as the API login path (`lex_fp`).
        $nonce = $request->cookie('lex_fp') ?: Str::random(32);

        try {
            app(TenantContext::class)->set($user->tenant_id);
            // Login route is unauthenticated so BindTenantConnection never runs —
            // set app.tenant_id manually so active_sessions RLS allows the INSERT.
            // The inner try/finally guarantees the DB session var is reset even
            // when AuthService throws, preventing leakage on reused connections.
            try {
                DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$user->tenant_id]);
                $result = $this->auth->login(
                    user: $user,
                    password: $data['password'],
                    request: [
                        'user_agent'   => $request->userAgent() ?? '',
                        'ip'           => $request->ip() ?? '',
                        'cookie_nonce' => $nonce,
                    ],
                );
            } finally {
                DB::statement("SELECT set_config('app.tenant_id', '', false)");
            }
        } catch (DomainException $e) {
            return back()->withErrors(['username' => $e->getMessage()])->withInput();
        }

        Auth::login($user);
        $request->session()->regenerate();
        // Store the Sanctum token id so we can revoke it on web logout.
        $request->session()->put('lex_token_id', $result['session']->token_id);

        // Persist the workstation nonce as an HTTP-only cookie so the next
        // login from this browser produces the same device fingerprint.
        return redirect()->intended('/requests')
            ->withCookie(Cookie::make('lex_fp', $nonce, 60 * 24 * 365, httpOnly: true));
    }

    public function logout(Request $request)
    {
        $user    = Auth::user();
        $tokenId = $request->session()->get('lex_token_id');

        if ($user) {
            // Revoke the Sanctum token created during web login.
            if ($tokenId) {
                $user->tokens()->where('id', $tokenId)->delete();
            }
            $this->auth->logout($user, $tokenId);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
