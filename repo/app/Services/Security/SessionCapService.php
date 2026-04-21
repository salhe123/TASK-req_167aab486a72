<?php

namespace App\Services\Security;

use App\Exceptions\DomainException;
use App\Models\ActiveSession;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Rbac\PermissionGrantChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Session/workstation policy (plan §2.5) — explicit semantics:
 *
 *   Slot model:
 *     Each user has up to `max_active_sessions` (default 2) concurrent
 *     `active_sessions` rows. Every login or token-issuance request consumes
 *     exactly one slot, tracked by `device_fingerprint` — a stable identifier
 *     computed from user-agent + ip + `lex_fp` cookie nonce.
 *
 *   Same-workstation behaviour:
 *     A repeat login from the same fingerprint **reuses the existing session
 *     row** (its last_seen_at is bumped). It does NOT consume an extra slot.
 *     This models "refreshing the same browser does not count as a second
 *     workstation".
 *
 *   Cross-workstation rule:
 *     A login from a fingerprint that differs from every currently-active
 *     fingerprint is blocked with 409 `concurrent_login_blocked` unless the
 *     user holds an active `admin_override:allow_concurrent` grant.
 *
 *   Hard cap:
 *     Even with admin override, the absolute 2-slot cap is enforced. When
 *     issuing a new session would exceed the cap, the oldest active session
 *     is evicted (revoked_at = now) and a SESSION_EVICTED audit row written.
 *
 *   Token coupling:
 *     Every Sanctum bearer token issued via AuthService::issueScopedToken()
 *     writes its token id onto the session row. The EnforceActiveSession
 *     middleware rejects any API request whose token id no longer matches a
 *     non-revoked session — no "orphan" tokens can bypass the cap.
 */
class SessionCapService
{
    public function __construct(
        private readonly PermissionGrantChecker $grants,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return ActiveSession the row representing this session (new or reused).
     */
    public function registerSession(User $user, string $deviceFingerprint): ActiveSession
    {
        return DB::transaction(function () use ($user, $deviceFingerprint) {
            $existing = ActiveSession::query()
                ->where('user_id', $user->id)
                ->where('device_fingerprint', $deviceFingerprint)
                ->whereNull('revoked_at')
                ->first();

            if ($existing) {
                $existing->last_seen_at = now();
                $existing->save();
                return $existing;
            }

            $active = ActiveSession::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->orderBy('last_seen_at')
                ->get();

            $cap             = (int) config('lexroute.auth.max_active_sessions');
            $activeFps       = $active->pluck('device_fingerprint')->unique();
            $hasAdminOverride = $this->grants->userHasGrant($user, 'admin_override:allow_concurrent');

            // Block any login from a different device/workstation immediately —
            // not just when the cap is reached. Admin override exempts the
            // different-workstation check (but NOT the absolute cap below).
            if ($activeFps->isNotEmpty() && ! $activeFps->contains($deviceFingerprint)) {
                if (! $hasAdminOverride) {
                    throw DomainException::of(
                        'concurrent_login_blocked',
                        'You already have an active session on another device.',
                        409,
                        ['active_sessions' => $active->count(), 'cap' => $cap],
                    );
                }
            }

            // Hard cap is always enforced. Admin override permits a
            // different-workstation login, but it cannot grow the number of
            // concurrent active sessions beyond the configured cap — when
            // over-cap, the oldest active session is evicted.
            if ($active->count() >= $cap) {
                $oldest = $active->first();
                $oldest->revoked_at = now();
                $oldest->save();

                $this->audit->record(
                    action: 'SESSION_EVICTED',
                    resourceType: 'active_session',
                    resourceId: $oldest->id,
                    payload: [
                        'reason' => $hasAdminOverride ? 'admin_override_cap_enforced' : 'same_device_overflow',
                    ],
                    actorUserId: $user->id,
                    tenantIdOverride: $user->tenant_id,
                );
            }

            $session = ActiveSession::query()->create([
                'id'                 => (string) Str::uuid(),
                'user_id'            => $user->id,
                'tenant_id'          => $user->tenant_id,
                'device_fingerprint' => $deviceFingerprint,
                'issued_at'          => now(),
                'last_seen_at'       => now(),
            ]);

            return $session;
        });
    }

    public function revoke(ActiveSession $session): void
    {
        $session->revoked_at = now();
        $session->save();
    }
}
