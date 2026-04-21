<?php

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Models\ActiveSession;
use App\Models\SecurityQuestion;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Security\Argon2Hasher;
use App\Services\Security\DeviceFingerprint;
use App\Services\Security\SessionCapService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthService
{
    public function __construct(
        private readonly Argon2Hasher $hasher,
        private readonly SessionCapService $sessionCap,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array{user: User, token: string, session: ActiveSession}
     */
    public function login(User $user, string $password, array $request): array
    {
        if (! $user->is_active) {
            // Never distinguish "no such user" from "bad password" — leak nothing.
            throw DomainException::of('invalid_credentials', 'Invalid username or password.', 401);
        }

        if ($user->locked_until && CarbonImmutable::parse($user->locked_until)->isFuture()) {
            throw DomainException::of('locked', 'Account is temporarily locked. Try again later.', 423, [
                'retry_after' => CarbonImmutable::parse($user->locked_until)->toIso8601String(),
            ]);
        }

        if (! $this->hasher->verify($password, $user->password_hash)) {
            $this->recordFailure($user);
            throw DomainException::of('invalid_credentials', 'Invalid username or password.', 401);
        }

        // Successful password verify — clear failed_attempts and lockout.
        $user->failed_attempts = 0;
        $user->locked_until = null;
        $user->save();

        $fingerprint = DeviceFingerprint::compute(
            userAgent: $request['user_agent'] ?? '',
            ip: $request['ip'] ?? '',
            cookieNonce: $request['cookie_nonce'] ?? '',
        );

        $result = $this->issueScopedToken($user, $fingerprint, 'login');

        $this->audit->record(
            action: 'LOGIN',
            resourceType: 'user',
            resourceId: $user->id,
            payload: ['session_id' => $result['session']->id, 'fingerprint' => $fingerprint],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );

        return ['user' => $user, 'token' => $result['token'], 'session' => $result['session']];
    }

    /**
     * Issue a new Sanctum token that is **bound to an `active_sessions` row**
     * via `token_id`. All token issuance paths (login + ad-hoc helpers like
     * the courier offline token) must go through this method so
     * SessionCapService observes every token.
     *
     * The returned token is pre-bound: middleware (`EnforceActiveSession`)
     * rejects any bearer token whose id doesn't match a non-revoked session.
     *
     * @return array{token: string, session: ActiveSession}
     */
    public function issueScopedToken(User $user, string $fingerprint, string $name, ?\DateTimeInterface $expiresAt = null): array
    {
        $session  = $this->sessionCap->registerSession($user, $fingerprint);
        $rawToken = $user->createToken($name, ['*'], $expiresAt)->plainTextToken;

        $tokenId = explode('|', $rawToken, 2)[0] ?? null;
        if ($tokenId) {
            $session->token_id = $tokenId;
            $session->save();
        }

        return ['token' => $rawToken, 'session' => $session];
    }

    public function logout(User $user, ?string $tokenId): void
    {
        // Revoke the Sanctum token
        if ($token = $user->currentAccessToken()) {
            $token->delete();
        }

        if ($tokenId) {
            $session = ActiveSession::query()
                ->where('user_id', $user->id)
                ->where('token_id', $tokenId)
                ->whereNull('revoked_at')
                ->first();
            if ($session) {
                $session->revoked_at = now();
                $session->save();
            }
        }

        $this->audit->record(
            action: 'LOGOUT',
            resourceType: 'user',
            resourceId: $user->id,
            payload: ['token_id' => $tokenId],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );
    }

    public function changePassword(User $user, string $current, string $new): void
    {
        if (! $this->hasher->verify($current, $user->password_hash)) {
            throw DomainException::of('invalid_credentials', 'Current password does not match.', 401);
        }

        $minLen = (int) config('lexroute.auth.min_password_length');
        if (mb_strlen($new) < $minLen) {
            throw DomainException::of(
                'password_too_short',
                "Passwords must be at least {$minLen} characters.",
                422,
                ['min_length' => $minLen],
            );
        }

        $user->password_hash = $this->hasher->hash($new);
        $user->must_change_password = false;
        $user->save();

        $this->audit->record(
            action: 'PASSWORD_CHANGED',
            resourceType: 'user',
            resourceId: $user->id,
            payload: [],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );
    }

    /**
     * Returns the security questions (prompts only — never the hashes) so the
     * client can present them. This endpoint is unauthenticated by design —
     * legitimate recovery requires it — but we still rate-limit in the
     * controller.
     */
    public function recoveryQuestions(User $user): array
    {
        return SecurityQuestion::query()
            ->where('user_id', $user->id)
            ->get(['id', 'question_text'])
            ->map(fn ($q) => ['id' => $q->id, 'question' => $q->question_text])
            ->all();
    }

    /**
     * Verify 2-of-3 answers, and if successful issue a single-use temporary
     * password the user must change on next login. Tracks failed recovery
     * attempts per user; 5 failures → 24h recovery lock.
     */
    public function recoveryVerify(User $user, array $answers): string
    {
        $required = (int) config('lexroute.auth.recovery_questions_required');

        $questions = SecurityQuestion::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('id');

        $matched = 0;
        foreach ($answers as $qid => $plain) {
            $q = $questions->get($qid);
            if ($q && $this->hasher->verify((string) $plain, $q->answer_hash)) {
                $matched++;
            }
        }

        if ($matched < $required) {
            $this->recordFailure($user, kind: 'recovery');
            throw DomainException::of(
                'recovery_failed',
                'The provided answers were not accepted.',
                401,
                ['matched' => $matched, 'required' => $required],
            );
        }

        $tempPassword = Str::random(16);
        $user->password_hash = $this->hasher->hash($tempPassword);
        $user->must_change_password = true;
        $user->failed_attempts = 0;
        $user->locked_until = null;
        $user->save();

        $this->audit->record(
            action: 'PASSWORD_RECOVERED',
            resourceType: 'user',
            resourceId: $user->id,
            payload: [],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );

        return $tempPassword;
    }

    private function recordFailure(User $user, string $kind = 'login'): void
    {
        $max = (int) config('lexroute.auth.lockout_attempts');
        $windowMin = (int) config('lexroute.auth.lockout_window_minutes');
        $lockMin = (int) config('lexroute.auth.lockout_duration_minutes');

        $withinWindow = $user->locked_until === null
            || CarbonImmutable::parse($user->updated_at)->diffInMinutes(now()) <= $windowMin;

        if (! $withinWindow) {
            $user->failed_attempts = 1;
        } else {
            $user->failed_attempts = ($user->failed_attempts ?? 0) + 1;
        }

        if ($user->failed_attempts >= $max) {
            $lockHours = $kind === 'recovery' ? (int) config('lexroute.auth.recovery_lock_hours') : 0;
            $user->locked_until = $lockHours > 0
                ? now()->addHours($lockHours)
                : now()->addMinutes($lockMin);
        }
        $user->save();

        $this->audit->record(
            action: $kind === 'recovery' ? 'RECOVERY_FAILED' : 'LOGIN_FAILED',
            resourceType: 'user',
            resourceId: $user->id,
            payload: ['attempts' => $user->failed_attempts],
            actorUserId: $user->id,
            tenantIdOverride: $user->tenant_id,
        );
    }

    /**
     * Admin-initiated password reset: generates a single-use temporary password,
     * revokes all active sessions, and sets must_change_password so the user is
     * forced to set a new password on next login.
     */
    public function adminReset(User $admin, User $target): string
    {
        $temp = Str::random(20);

        $target->password_hash       = $this->hasher->hash($temp);
        $target->must_change_password = true;
        $target->failed_attempts     = 0;
        $target->locked_until        = null;
        $target->save();

        // Revoke all active sessions so existing tokens cannot be used.
        ActiveSession::query()
            ->where('user_id', $target->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $this->audit->record(
            action: 'ADMIN_RESET',
            resourceType: 'user',
            resourceId: $target->id,
            payload: [],
            actorUserId: $admin->id,
            tenantIdOverride: $target->tenant_id,
        );

        return $temp;
    }
}
