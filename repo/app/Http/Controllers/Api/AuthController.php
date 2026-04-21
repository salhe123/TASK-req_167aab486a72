<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username'  => ['required', 'string', 'max:190'],
            'password'  => ['required', 'string', 'min:1'],
            'tenant_id' => ['required', 'uuid'],
        ]);

        $nonce = $request->cookie('lex_fp') ?: Str::random(32);

        // Scope the lookup to the provided tenant to prevent cross-tenant auth collisions.
        $user = User::query()->withoutGlobalScopes()
            ->where('tenant_id', $data['tenant_id'])
            ->where('username', $data['username'])
            ->whereHas('tenant', fn ($q) => $q->where('is_active', true))
            ->first();

        if (! $user) {
            throw DomainException::of('invalid_credentials', 'Invalid username or password.', 401);
        }

        // BindTenantConnection doesn't run on the unauthenticated login route,
        // so set app.tenant_id manually before AuthService writes to
        // active_sessions (fail-closed RLS). Reset it in finally to guard
        // against tenant-context leaking across requests on reused connections
        // (Octane/long-lived FPM workers).
        try {
            DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$user->tenant_id]);

            $result = $this->auth->login(
                user: $user,
                password: $data['password'],
                request: [
                    'user_agent'   => (string) $request->userAgent(),
                    'ip'           => (string) $request->ip(),
                    'cookie_nonce' => $nonce,
                ],
            );
        } finally {
            DB::statement("SELECT set_config('app.tenant_id', '', false)");
        }

        return response()->json([
            'token' => $result['token'],
            'user' => [
                'id'                  => $result['user']->id,
                'username'            => $result['user']->username,
                'display_name'        => $result['user']->display_name,
                'tenant_id'           => $result['user']->tenant_id,
                'must_change_password' => $result['user']->must_change_password,
                'roles'               => $result['user']->roles()->pluck('name')->all(),
            ],
            'session' => [
                'id'        => $result['session']->id,
                'issued_at' => $result['session']->issued_at?->toIso8601String(),
            ],
        ])->withCookie(Cookie::make('lex_fp', $nonce, 60 * 24 * 365, httpOnly: true));
    }

    public function logout(Request $request): JsonResponse
    {
        $token   = $request->user()->currentAccessToken();
        $tokenId = $token && method_exists($token, 'getKey') ? (string) $token->getKey() : null;
        $this->auth->logout($request->user(), $tokenId);
        return response()->json(['ok' => true]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password'     => ['required', 'string', 'min:12'],
        ]);
        $this->auth->changePassword($request->user(), $data['current_password'], $data['new_password']);
        return response()->json(['ok' => true]);
    }

    public function recoverStart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'username'  => ['required', 'string', 'max:190'],
        ]);

        $user = User::query()->withoutGlobalScopes()
            ->where('tenant_id', $data['tenant_id'])
            ->where('username', $data['username'])
            ->first();

        $questions = [];
        if ($user) {
            try {
                DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$user->tenant_id]);
                $questions = $this->auth->recoveryQuestions($user);
            } finally {
                DB::statement("SELECT set_config('app.tenant_id', '', false)");
            }
        }
        return response()->json(['questions' => $questions]);
    }

    public function recoverVerify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'username'  => ['required', 'string', 'max:190'],
            'answers'   => ['required', 'array'],
            'answers.*' => ['required', 'string'],
        ]);

        $user = User::query()->withoutGlobalScopes()
            ->where('tenant_id', $data['tenant_id'])
            ->where('username', $data['username'])
            ->first();
        if (! $user) {
            throw DomainException::of('recovery_failed', 'The provided answers were not accepted.', 401);
        }

        // Recovery routes are unauthenticated — set app.tenant_id so tenant
        // table writes pass fail-closed RLS, and reset in finally to prevent
        // context leakage across requests on reused connections.
        try {
            DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$user->tenant_id]);
            $temp = $this->auth->recoveryVerify($user, $data['answers']);
        } finally {
            DB::statement("SELECT set_config('app.tenant_id', '', false)");
        }
        return response()->json([
            'temporary_password'  => $temp,
            'must_change_password' => true,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->user();
        return response()->json([
            'id'                  => $u->id,
            'username'            => $u->username,
            'display_name'        => $u->display_name,
            'tenant_id'           => $u->tenant_id,
            'must_change_password' => $u->must_change_password,
            'roles'               => $u->roles()->pluck('name')->all(),
        ]);
    }

    /**
     * Authenticated users set or replace their 3 recovery security questions
     * in a single call. Answers are Argon2id-hashed (same hasher the
     * recovery flow uses), so only hashes are stored and verification works
     * in `AuthService::recoveryVerify()`.
     */
    public function setSecurityQuestions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'questions'                   => ['required', 'array', 'size:3'],
            'questions.*.question_text'   => ['required', 'string', 'max:500'],
            'questions.*.answer'          => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $user   = $request->user();
        $hasher = app(\App\Services\Security\Argon2Hasher::class);

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $hasher) {
            // Replace any existing questions — the recovery flow expects
            // exactly the set most recently configured by the user.
            \App\Models\SecurityQuestion::query()
                ->where('user_id', $user->id)
                ->delete();

            foreach ($data['questions'] as $q) {
                \App\Models\SecurityQuestion::query()->create([
                    'id'            => (string) \Illuminate\Support\Str::uuid(),
                    'tenant_id'     => $user->tenant_id,
                    'user_id'       => $user->id,
                    'question_text' => $q['question_text'],
                    'answer_hash'   => $hasher->hash($q['answer']),
                ]);
            }
        });

        app(\App\Services\Audit\AuditService::class)->record(
            action: 'SECURITY_QUESTIONS_SET',
            resourceType: 'user',
            resourceId: $user->id,
            payload: ['count' => count($data['questions'])],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );

        return response()->json(['ok' => true, 'count' => count($data['questions'])]);
    }

    /**
     * Returns the authenticated user's security question prompts (never the
     * hashed answers) so the UI can render "your current recovery questions"
     * on a settings page.
     */
    public function listSecurityQuestions(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = \App\Models\SecurityQuestion::query()
            ->where('user_id', $user->id)
            ->get(['id', 'question_text']);

        return response()->json(['questions' => $rows]);
    }

    public function adminReset(Request $request, string $userId): JsonResponse
    {
        $admin = $request->user();
        $this->requireAnyRole($admin, ['Administrator']);

        $target = User::query()->find($userId);
        if (! $target || $target->tenant_id !== $admin->tenant_id) {
            throw DomainException::of('not_found', 'User not found.', 404);
        }

        $temp = $this->auth->adminReset($admin, $target);
        return response()->json([
            'temporary_password'   => $temp,
            'must_change_password' => true,
        ]);
    }

    public function adminUnlock(Request $request, string $userId): JsonResponse
    {
        $admin = $request->user();
        $this->requireAnyRole($admin, ['Administrator']);

        $target = User::query()->find($userId);
        if (! $target || $target->tenant_id !== $admin->tenant_id) {
            throw DomainException::of('not_found', 'User not found.', 404);
        }

        $target->failed_attempts = 0;
        $target->locked_until    = null;
        $target->save();

        app(\App\Services\Audit\AuditService::class)->record(
            action: 'ADMIN_UNLOCK',
            resourceType: 'user',
            resourceId: $target->id,
            payload: [],
            actorUserId: $admin->id,
            tenantIdOverride: $target->tenant_id,
        );

        return response()->json(['ok' => true]);
    }
}
