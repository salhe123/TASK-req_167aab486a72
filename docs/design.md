# LexRoute Legal Courier Operations — System Design Document

## 1. Overview

LexRoute is an offline-first fullstack application for law firms and courier teams to manage secure pickup-and-delivery work, courier route execution, service-quality evaluation, and an internal training question bank — all inside a local network with no outbound dependencies. The UI is delivered by Laravel + Livewire screens that feel responsive without full page reloads; a Laravel controller layer exposes a decoupled REST-styled API used by the same UI and by integration scripts; PostgreSQL persists multi-tenant state with row-level security, encrypted sensitive columns, and an append-only audit trail.

Primary roles: **Attorney/Client**, **Courier**, **Operations**, **Administrator**. The system runs on a single deployment host, tenanted per firm, with every firm's data logically separated and permission-scoped down to menu, API, row, and field.

---

## 2. Architecture

### 2.1 Technology Stack

| Layer | Technology |
|-------|------------|
| Frontend UI | Laravel Blade + Livewire 3, Alpine.js, Tailwind CSS, Vite |
| Backend HTTP | Laravel 11 (PHP 8.3) |
| DB driver / ORM | Laravel Eloquent + query builder |
| Migrations | Laravel migrations |
| Database | PostgreSQL 16 (with `pgcrypto` for column encryption; RLS for tenant isolation) |
| Password & answer hashing | Argon2id (salted), via `password_hash(... PASSWORD_ARGON2ID)` |
| Session Tokens | Signed opaque tokens (Laravel Sanctum) with anti-replay timestamp (60 s skew) |
| Field Encryption at Rest | `pgcrypto` AES using an operator-mounted KEK |
| Offline client queue | Browser IndexedDB buffer with `idempotency_key` replay |
| Backups | Nightly encrypted `pg_dump`, 30-day retention on local volume |
| Deployment | Docker Compose — nginx, PHP-FPM (Laravel), PostgreSQL — single host, offline |
| Logging | Structured JSON, append-only audit table |

### 2.2 High-Level Architecture

```text
Browser (Livewire over HTTP; IndexedDB offline buffer)
        |
        | HTTPS / JSON (same-origin, nginx reverse proxy)
        v
nginx → PHP-FPM (Laravel)
        |
        v
Middleware: Session/Token → Anti-replay → CSRF → TenantScope → RBAC → ABAC → AllowBlock → Audit
        |
        v
Livewire components + REST controllers
        |
        v
Service Layer
  ├─ Delivery / routing / check-in
  ├─ Coordinate masking & Sensitive Location grants
  ├─ Service evaluation & abnormal-rating recheck
  ├─ Training question bank + CSV/XLSX import
  ├─ Allow/block lists + service tiers
  └─ Auth / session cap / audit
        |
        v
Eloquent → PostgreSQL (pgcrypto + RLS) + local file volumes (photos, imports, backups)
```

### 2.3 Backend Module Structure

- `Auth` — local login, session issuance, lockout, two-session cap, Admin override, security-question recovery
- `Tenancy` — tenant resolution middleware, RLS session setting, field-view allowlists
- `DeliveryRequests` — request lifecycle, service tier selection, assignment
- `Routes` — ordered `route_stop` lists, mile estimates, check-in ingestion (Arrived/Picked Up/Delivered)
- `Locations` — saved offices, offline pin-drop intake, address masking, Sensitive Location grants
- `Trajectories` — time-series points, reduced-precision storage, encrypted full-precision
- `Evaluations` — 4-dimension anonymous review, abnormal-rating recheck → Operations queue
- `ServiceTiers` — Standard / Rush (<2h) / After-hours capability gating
- `AllowBlockLists` — per-tenant courier & location lists (hard veto + soft boost)
- `TrainingQuestions` — draft/publish/offline states, asset storage, CSV/XLSX import with inline validation
- `Admin` — users, roles, permissions, audit read/export, backup/restore
- `Common` — error envelope, pagination, validators, masking helpers

### 2.4 Frontend (Livewire) Module Structure

- `Livewire/DeliveryRequest/*` — create/edit request, pin-drop canvas, tier picker
- `Livewire/Courier/*` — route plan view, stop list, check-in form with photo upload
- `Livewire/Evaluation/*` — 4-dimension rating with conditional comment, anonymous submit
- `Livewire/Operations/*` — abnormal-review queue, allow/block list editor, dispatch dashboard
- `Livewire/QuestionBank/*` — rich-text editor (TinyMCE + MathJax), tag editor, CSV/XLSX import wizard
- `Livewire/Admin/*` — user/role management, audit log viewer, session override console
- `js/offline-queue.js` — IndexedDB buffer + replay loop for offline check-ins

---

## 3. Security Model

### 3.1 Authentication (addresses Q6)

- Local username + password only (no external IdP, no outbound calls, no email/SMS flows)
- Password policy: minimum 12 characters, Argon2id salted hash
- Lockout: 5 failed attempts in a rolling 15-minute window → `locked_until = now() + 15m` → `423 locked` until expiry
- Session tokens: signed opaque bearer (Sanctum) with embedded `issued_at`; server rejects skew > 60 s
- Two active sessions per account keyed by `(user_id, device_fingerprint)` where fingerprint = hash(UA + IP + cookie nonce); a 3rd login evicts the oldest (`SESSION_EVICTED` audit) and the superseded session gets `401 session_superseded`
- A new fingerprint while already at the cap returns `409 concurrent_login_blocked` unless the account holds an active `admin_override:allow_concurrent` grant (max TTL 24 h, single-use-per-workstation, audited)
- Password recovery: Admin reset with forced-change-on-next-login, OR 2-of-3 security-question answers stored as Argon2id hashes; 5 failed recovery attempts lock recovery for 24 h

### 3.2 Roles, RBAC, and ABAC (addresses Q4)

Each role composes: (a) resource-action permissions, (b) row-level ABAC predicates, (c) field-view allowlist.

| Role | Scope |
|------|-------|
| Attorney/Client | Creates own delivery requests; reads own requests and evaluations; no access to other tenants or PII of other requesters |
| Courier | Reads route plans assigned to `self`; performs check-ins only on stops in `ASSIGNED` / `IN_PROGRESS` requests assigned to `self` |
| Operations | Dispatches requests, manages allow/block lists, works the abnormal-review queue, reads evaluations tenant-wide |
| Administrator | Manages users, roles, permissions, `sensitive_location:view` grants, audit export, backup/restore |

Decision pipeline per request: **auth → tenant scope → allow/block list → RBAC action → ABAC row predicate → field masking at serialization**. Tenant scope is enforced twice — once in the Eloquent repository base (`where tenant_id = ?`) and once in PostgreSQL RLS bound to an `app.tenant_id` session setting.

### 3.3 Sensitive Location Grant (addresses Q2)

- Addresses and coordinates store both a masked form (address: `1200 Block, Main St`; coords: 3 decimals) and an encrypted full form (pgcrypto AES, KEK from operator-mounted file)
- Masking is applied at the API serializer, not the UI — the wire never carries plaintext to unauthorized callers
- `sensitive_location:view` grants live in `permission_grants` scoped by `(user_id, tenant_id, resource_type, resource_id|null, expires_at)`; granting requires Admin + recorded reason
- Grants are re-checked on every request (no session caching); every full-precision read appends a `SENSITIVE_LOCATION_ACCESS` audit row with actor, resource id, grant id, and purpose code

### 3.4 Transport & Request Hardening

- CSRF: Laravel's standard double-submit token validated on all state-changing requests
- XSS: Livewire/Blade auto-escapes; rich-text input is sanitized server-side with a strict allowlist
- SQL injection: all DB access parameterized via Eloquent / query builder — no raw string concatenation
- Rate limits: per-user and per-IP caps on login and check-in endpoints; 60 evaluations/min per submitter

### 3.5 Audit & Export

- `audit_logs` is append-only (trigger rejects UPDATE/DELETE; no mutation endpoints)
- Actions covered: `PERMISSION_CHANGE`, `SENSITIVE_LOCATION_ACCESS`, `SESSION_EVICTED`, `ADMIN_OVERRIDE_ISSUED`, `ALLOW_BLOCK_EDIT`, `EVALUATION_ANONYMOUS_SUBMIT`, `ABNORMAL_RECHECK_MATCH`, `QUESTION_PUBLISH_CHANGE`, `AUDIT_EXPORT`, `BACKUP_RESTORE`
- Audit export requires `audit:export` (Admin), is tenant-scoped, streams NDJSON or CSV with date range + action filter, and writes an `AUDIT_EXPORT` row with actor, filter, row count, and content hash

### 3.6 Data at Rest

- Sensitive columns (full-precision coords, full address, security-question answers, evaluator comments when flagged) encrypted with `pgcrypto` using an operator-mounted KEK; the DB never holds the KEK
- Nightly encrypted `pg_dump` to a mounted local volume, 30-day retention, verified by manifest hash
- Restore is an Administrator-only two-phase workflow: maintenance mode → staging restore with KEK verification → atomic swap → `BACKUP_RESTORE` audit entry

---

## 4. Core Modules

### 4.1 Delivery Requests, Routing, and Check-ins (addresses Q1)

**Request states:** `DRAFT → SUBMITTED → ASSIGNED → IN_PROGRESS → COMPLETED`, with `CANCELED` reachable from `SUBMITTED` or `ASSIGNED` only (Ops-required reason).

**Transition authority:**

| Transition | Actor | Gate |
|------------|-------|------|
| DRAFT → SUBMITTED | Attorney/Client | Tier capability + allow/block check; SLA timer starts |
| SUBMITTED → ASSIGNED | Operations (or auto-dispatch) | Binds `courier_id`, produces ordered `route_stop` list with mile estimates |
| ASSIGNED → IN_PROGRESS | Courier | First `ARRIVED` check-in on first stop |
| IN_PROGRESS → COMPLETED | Courier | Final `DELIVERED` on last stop |
| * → CANCELED | Operations / Admin | Required reason |

**Check-in model per `route_stop`:**
- Enforced order: `ARRIVED → PICKED_UP → DELIVERED` (pickup stop) or `ARRIVED → DELIVERED` (drop stop) — out-of-order → `409 checkin_order_violation`
- Each `checkin` stores `server_received_at` (authoritative), `observed_at` (client-reported, display only), optional `photo_id` (local file, SHA-256 hashed, ≤10 MB, JPEG/PNG), and optional GPS governed by §3.3

**Offline behavior:**
- Livewire UI buffers check-ins in IndexedDB with a client-generated `idempotency_key`
- On reconnect, replays in `observed_at` order; server dedupes by `(stop_id, type, idempotency_key)`
- Timestamp inversions are accepted but flagged `late_arrival=true` in audit — never rewritten

### 4.2 Coordinate Masking & Sensitive Location Access (addresses Q2)

- Each location row stores `address_masked` + encrypted `address_full`, `lat_reduced`/`lng_reduced` (3 decimals, ~110 m) + encrypted `lat_full`/`lng_full`
- `address_masked` is computed at write time: street number collapsed to the nearest 100-block (e.g., `1247 Main St → 1200 Block, Main St`)
- `trajectory_points` always persist reduced precision in a clear column for routine map display; full precision is only decrypted on authorized replay and never joined into routine list responses
- Full-precision access requires `sensitive_location:view` grant (§3.3); revocation is immediate because grants are re-checked per request

### 4.3 Service-Quality Evaluation & Abnormal-Rating Recheck (addresses Q3)

**Evaluation form:**
- Four dimensions (`timeliness`, `professionalism`, `handling`, `communication`), each `SMALLINT` 1..5
- Optional `comment`; server enforces **required** when any dimension ≤ 2 → `422 comment_required`
- Derived `overall_score` = arithmetic mean, one decimal, half-away-from-zero rounding
- `submitted_by_user_id` is always populated (for abuse detection & Admin audit) but stripped from any response accessible to the Courier or their chain; small-sample suppression: hide `overall_score` when `count < 3` for the same `(courier_id, week)`

**Abnormal-rating recheck (synchronous on submit):**

| Rule | Trigger |
|------|---------|
| `COURIER_LOW_STAR_CLUSTER` | 3+ evaluations for the same `courier_id` with `min(dimension) = 1` in a 7-day rolling window |
| `REVIEWER_BURST` | 5+ evaluations in 24 h by the same `submitted_by_user_id` |
| `REVIEWER_MONOTONE` | Last 10 evaluations by the same submitter have identical score vectors |

Matches create an `ops_review_queue` row (`rule_code`, `evidence_ref[]`, subject) with state `OPEN → IN_REVIEW → {DISMISSED, ACTIONED}`; `ACTIONED` optionally links to an allow/block-list change.

### 4.4 Service Tiers & Allow/Block Lists (addresses Q4)

- Service tiers: `STANDARD`, `RUSH_2H`, `AFTER_HOURS` — selection of `RUSH_2H` / `AFTER_HOURS` requires the caller's role to hold `tier:create:rush` / `tier:create:after_hours`; otherwise `403 tier_not_entitled`
- Allow/block lists are per-tenant for couriers and client locations
  - **Block-list = hard veto**, enforced before RBAC: creating a request with a blocked `location_id` → `403 location_blocked`; assigning a blocked `courier_id` → `403 courier_blocked`
  - **Allow-list = soft signal**: entries boost the dispatcher's ranking but never gate

### 4.5 Training Question Bank (addresses Q5)

**Lifecycle:** `DRAFT → PUBLISHED → OFFLINE` with free forward/backward transitions. In-flight attempts keep the version they started on (`training_question_version` table, immutable) so retracting never rewrites historical scores.

**Rich content:**
- Sanitized HTML allowlist: `p, ul, ol, li, strong, em, code, pre, img, span.math`
- `<img src>` must match `local://question_asset/{uuid}`; any `http(s)://` is rejected — assets live on a local filesystem volume mounted by Laravel
- Formulas: sanitized MathJax TeX inside `<span class="math">`

**Tagging:**
- `topic` (free-form, tenant-scoped taxonomy) + `difficulty ∈ {EASY, MEDIUM, HARD}`

**Bulk import/export:**
- Chunked upload for `.csv` and `.xlsx` with fixed columns: `external_id, prompt_html, answer_html, topic, difficulty, tags[]`
- Server streams rows, emits per-row `{valid|invalid, errors[]}` shown inline by Livewire as the file uploads
- Two-phase commit: (1) valid rows → `training_question_staging` with error summary; (2) "Confirm import" atomically promotes to `training_question`, or discards on cancel
- Export uses the same schema, tenant-scoped, with caller's field-view allowlist applied

---

## 5. Data Model

Primary keys are UUID v4. Timestamps are stored as `TIMESTAMPTZ` in UTC. All primary tables carry `tenant_id UUID NOT NULL` with a PostgreSQL RLS policy binding to `current_setting('app.tenant_id')`.

**Identity & access:**
- `tenants` — id, name, is_active
- `users` — id, tenant_id, username, password_hash (Argon2id), failed_attempts, locked_until, is_active
- `roles` — id, tenant_id, name, field_view_allowlist (JSONB)
- `permissions` — id, resource, action
- `role_permissions` — role_id, permission_id
- `user_roles` — user_id, role_id
- `permission_grants` — id, user_id, tenant_id, resource_type, resource_id nullable, reason, granted_by, expires_at
- `active_sessions` — id, user_id, device_fingerprint, issued_at, last_seen_at, revoked_at
- `security_questions` — id, user_id, question_text, answer_hash (Argon2id)
- `audit_logs` — id, tenant_id, actor_user_id, action, resource_type, resource_id, content_hash, payload (JSONB, non-sensitive only), created_at (append-only)

**Deliveries, routes, trajectories:**
- `locations` — id, tenant_id, label, address_masked, address_full_encrypted, lat_reduced, lng_reduced, lat_full_encrypted, lng_full_encrypted, is_allowlisted, is_blocklisted
- `delivery_requests` — id, tenant_id, attorney_user_id, service_tier, pickup_location_id, dropoff_location_id, state, canceled_reason, assigned_courier_id, created_at
- `route_stops` — id, delivery_request_id, sequence, location_id, stop_type (`PICKUP` | `DROP`), mile_estimate NUMERIC
- `checkins` — id, stop_id, type (`ARRIVED` | `PICKED_UP` | `DELIVERED`), server_received_at, observed_at, photo_id nullable, idempotency_key, late_arrival BOOL
- `photos` — id, tenant_id, sha256, path, bytes, mime
- `trajectory_points` — id, delivery_request_id, courier_user_id, captured_at, lat_reduced, lng_reduced, lat_full_encrypted, lng_full_encrypted

**Evaluations & Operations queue:**
- `service_evaluations` — id, tenant_id, delivery_request_id, submitted_by_user_id, timeliness, professionalism, handling, communication, overall_score NUMERIC(3,1), comment_encrypted nullable, created_at
- `ops_review_queue` — id, tenant_id, rule_code, courier_id nullable, submitter_id nullable, evidence_ref UUID[], status, resolution_note, allow_block_change_id nullable

**Tiers, allow/block:**
- `service_tiers` — id, tenant_id, code, sla_minutes, is_active
- `allow_block_list_entries` — id, tenant_id, target_type (`COURIER` | `LOCATION`), target_id, mode (`ALLOW` | `BLOCK`), reason, created_by

**Training question bank:**
- `training_questions` — id, tenant_id, status, current_version_id
- `training_question_versions` — id, question_id, version_no, prompt_html, answer_html, topic, difficulty, tags TEXT[], created_at (immutable)
- `training_question_assets` — id, tenant_id, question_id, uuid, path, mime, bytes
- `training_question_staging` — id, tenant_id, import_batch_id, row_no, payload (JSONB), errors (JSONB)
- `training_question_imports` — id, tenant_id, actor_user_id, source_filename, total_rows, valid_rows, status (`PENDING` | `CONFIRMED` | `DISCARDED`)

**Backups:**
- `backup_archives` — id, created_at, path, size_bytes, manifest_hash, kek_fingerprint
- `restore_events` — id, archive_id, administrator_user_id, started_at, finished_at, outcome

**High-selectivity indexes:**
- `(tenant_id, username)` UNIQUE on `users`
- `(user_id, device_fingerprint)` UNIQUE partial (`revoked_at IS NULL`) on `active_sessions`
- `(tenant_id, state, assigned_courier_id)` on `delivery_requests`
- `(delivery_request_id, sequence)` UNIQUE on `route_stops`
- `(stop_id, type, idempotency_key)` UNIQUE on `checkins` (offline replay dedupe)
- `(delivery_request_id, captured_at)` on `trajectory_points`
- `(tenant_id, courier_id, created_at)` on `service_evaluations` (powers 7-day cluster rule)
- `(tenant_id, submitted_by_user_id, created_at)` on `service_evaluations` (powers reviewer burst/monotone)
- `(question_id, version_no)` UNIQUE on `training_question_versions`
- `(actor_user_id, created_at)` on `audit_logs`

---

## 6. Cross-Cutting Concerns

### 6.1 Tenant Isolation (addresses Q4)

- Every Eloquent repository appends `where tenant_id = :caller_tenant_id`
- PostgreSQL RLS policies on every primary table gate reads/writes by `current_setting('app.tenant_id')`, set by the tenancy middleware at the start of every request
- A bypass in one layer is still caught by the other

### 6.2 Permission Pipeline

Per request:
1. Authentication (token valid, not skewed, session not evicted)
2. Tenant scope set (`app.tenant_id`)
3. Allow/block-list check (hard veto on blocked target → 403)
4. RBAC action permission
5. ABAC row predicate (e.g., `assigned_courier_id = caller.user_id`)
6. Field-view masking at response serialization

### 6.3 Offline-First Behavior

- All UI paths function with no internet: local assets, no external fonts, no map tile downloads (pin-drop canvas renders on a local grid)
- IndexedDB buffer for check-ins and evaluations; server-side idempotency dedupes replays
- No email/SMS, no push notifications — reminders are in-app banners

### 6.4 Audit Trail (addresses Q6)

- Append-only `audit_logs`; trigger rejects UPDATE/DELETE
- Actions covered: `PERMISSION_CHANGE`, `SENSITIVE_LOCATION_ACCESS`, `SESSION_EVICTED`, `ADMIN_OVERRIDE_ISSUED`, `ALLOW_BLOCK_EDIT`, `EVALUATION_ANONYMOUS_SUBMIT`, `ABNORMAL_RECHECK_MATCH`, `QUESTION_PUBLISH_CHANGE`, `AUDIT_EXPORT`, `BACKUP_RESTORE`
- Sensitive payloads (coords, addresses, comments) stored as content hash + encrypted column ref rather than plaintext

### 6.5 Observability

- Structured JSON logs: `request_id`, `tenant_id`, `user_id`, `method`, `path`, `status`, `duration_ms`
- `/health` — process liveness
- `/health/ready` — DB connectivity + migrations applied + KEK loaded
- `/metrics` — request counters, abnormal-review queue depth, offline-replay dedupes

---

## 7. Error Envelope

All error responses share a common JSON shape:
```json
{ "error": "<code>", "message": "<human>", "details": { ... } }
```

| HTTP | Code examples |
|------|---------------|
| 400 | `validation_failed` |
| 401 | `unauthenticated`, `session_expired`, `token_skew_exceeded`, `session_superseded` |
| 403 | `forbidden`, `out_of_scope`, `location_blocked`, `courier_blocked`, `tier_not_entitled` |
| 404 | `not_found` |
| 409 | `checkin_order_violation`, `concurrent_login_blocked`, `version_conflict` |
| 422 | `comment_required`, `password_policy_violation`, `invalid_question_asset_src` |
| 423 | `locked` |
| 429 | `rate_limited` |
| 500 | `internal_error` |

---

## 8. Deployment

- Docker Compose on one host: `web` (nginx serving Livewire/Blade via PHP-FPM), `app` (Laravel/PHP-FPM), `db` (PostgreSQL with `pgcrypto`)
- Reverse proxy routes all traffic to Laravel; static assets served by nginx
- No outbound network dependencies
- Config via environment variables: `DB_CONNECTION`, `DB_HOST`, `APP_KEY`, `KEK_PATH`, `SESSION_SIGNING_KEY`, `BACKUP_VOLUME`, `ASSET_VOLUME`
- Laravel migrations applied at container startup
- Nightly backup job inside the `db` container writes encrypted `pg_dump` to `BACKUP_VOLUME`

---

## 9. Testing Strategy

### Testing Protocol (`run_tests.sh`)

Testing must validate actual functionality, not just check boxes.

- **Docker Mandatory:** `run_tests.sh` must execute all tests entirely within Docker. Do not rely on local dependencies (e.g., local PHP, Node, or PostgreSQL environments).
- **Native Languages:** Write tests in the primary development language of the project (PHP via Pest/PHPUnit for backend and Livewire components; JavaScript for any Alpine/Dusk browser interactions). Do not write test suites in Bash.
- **Deep Validation:** API tests must call the actual endpoints and validate the response payload, not just the status code. Do not use simple regex or string checks. Make sure API tests actually hit the API routes. Coverage target ≥ 90% across all suites.
- **Comprehensive Coverage:** Include full frontend component tests, backend unit tests, and E2E tests.
- **Frontend-Only Exceptions:** Does not apply — LexRoute is a fullstack project. The `API_tests` folder is retained and exercised against the running container.

The script builds the app + DB images, applies migrations, runs the suites, and tears the stack down. The suite has three tiers — unit, component (Livewire), and API — with an `API_tests` folder retained.

**Backend unit tests (Pest/PHPUnit)** — target ≥90% line coverage.
- Delivery state machine (all transitions in §4.1) and check-in order enforcement per stop type
- Offline-replay idempotency dedupe on `(stop_id, type, idempotency_key)`
- Coordinate masking: block-level address transform, 3-decimal truncation, encryption round-trip for full precision
- Sensitive Location grant resolution: scoped, expires_at, revocation
- Evaluation `comment_required` rule when any dimension ≤ 2; small-sample suppression for `count < 3`
- Abnormal-rating recheck: all three rules against seeded fixtures
- RBAC + ABAC decision pipeline order, including block-list hard veto precedence
- Training question publish/offline versioning preserving in-flight attempts
- CSV/XLSX import two-phase commit; inline row validation error shapes
- Argon2id verify, 5-in-15 lockout math, two-session eviction, 409 concurrent_login_blocked vs admin override
- Audit append-only trigger and export content-hash computation

**Frontend component tests (Pest Livewire + Dusk)** — target ≥80% line coverage.
- Delivery request form: pin-drop canvas, tier picker (disabled tiers for non-entitled roles)
- Courier stop list: forced check-in order; photo upload flow
- Evaluation form: comment field becomes required when any rating drops to ≤ 2
- Abnormal-review queue UI: rule badge, evidence drill-down, action disposition
- Question bank editor: rich-text sanitization, rejected `http(s)://` image src, formula rendering
- CSV/XLSX import wizard: inline per-row error surfacing, confirm-vs-discard flow
- Admin session console: two-session cap display, override issuance with TTL

**API tests (Pest + Laravel HTTP against the running container)** — call real HTTP endpoints and assert on full JSON payload shape, not just status codes.
- Auth: login → session → logout; 5 failed attempts → 423; token skew > 60 s rejected; two-session cap & 409 concurrent_login_blocked; admin override allows and is audited
- Deliveries: create → assign → check-in sequence; out-of-order → 409 checkin_order_violation; replay same idempotency key → dedupe, not duplicate
- Sensitive Location: unauthorized caller gets masked payload; grant issued → full precision returned and `SENSITIVE_LOCATION_ACCESS` row appended
- Evaluations: dimension ≤ 2 without comment → 422; anonymous view omits submitter id; `count < 3` suppresses `overall_score`; abnormal rules populate Operations queue
- Tenancy: cross-tenant read returns 404 (never leaks existence); RLS enforced even with raw query attempts
- Allow/block: blocked location → 403 location_blocked before ABAC runs
- Question bank: publish → offline → in-flight attempt unaffected; raw `http://` image src rejected; bulk import two-phase commit with inline errors
- Admin: audit append-only (UPDATE/DELETE rejected at DB trigger); `audit:export` writes `AUDIT_EXPORT` with content hash; backup/restore flow records `BACKUP_RESTORE`
- Health: `/health/ready` fails cleanly when KEK absent

**Load check** — a `k6` run inside the Docker network verifies check-in ingestion and evaluation submission paths under sustained concurrent load, with no cross-tenant leakage under contention.
