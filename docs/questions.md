## Business Logic Questions Log

### 1. How does the delivery-request and courier check-in state machine work?

- **Problem:** The prompt lists three required check-ins (Arrived, Picked Up, Delivered) with timestamps and optional photos but does not define transition ownership, ordering, or how offline check-ins reconcile.
- **My Understanding:** Requests progress forward-only, check-ins are stop-scoped in a fixed order, and timestamps are server-authoritative with a client-reported `observed_at` kept for forensics.
- **Solution:** `delivery_request` transitions `DRAFT → SUBMITTED → ASSIGNED → IN_PROGRESS → COMPLETED`, with `CANCELED` reachable only from `SUBMITTED` or `ASSIGNED`. Per `route_stop`, check-ins must follow `ARRIVED → PICKED_UP → DELIVERED` (pickup) or `ARRIVED → DELIVERED` (drop); out-of-order returns `409 checkin_order_violation`. Each `checkin` stores `server_received_at`, `observed_at`, optional `photo_id` (SHA-256 hashed, ≤10 MB, JPEG/PNG). Offline check-ins buffer in IndexedDB with a client `idempotency_key` and replay in `observed_at` order; server dedupes by `(stop_id, type, idempotency_key)`.

---

### 2. How is coordinate precision masked and how does the "Sensitive Location" grant work?

- **Problem:** Addresses mask by default (e.g., "1200 Block, Main St"), coords reduce to 3 decimals, full-precision is encrypted and fully logged — but the grant shape, masking enforcement point, and revocation are unspecified.
- **My Understanding:** The DB holds both reduced and full-precision columns (full encrypted), the API serializer picks based on grant, and every full-precision read is audited per record.
- **Solution:** Each location stores `address_masked` + `address_full` (pgcrypto AES with operator-mounted KEK), and `lat_reduced`/`lng_reduced` (3 decimals) + encrypted `lat_full`/`lng_full`. Masking is enforced in the API serializer so the wire never carries plaintext to unauthorized callers. `sensitive_location:view` grants are rows in `permission_grants` scoped by `(user_id, tenant_id, resource_type, resource_id|null, expires_at)`, require Admin + recorded reason, and are re-checked per request (no session caching). Every full-precision read appends a `SENSITIVE_LOCATION_ACCESS` audit row with actor, resource id, grant id, and purpose code.

---

### 3. How is the service-quality evaluation computed and how does the abnormal-rating recheck decide what goes to Operations?

- **Problem:** Anonymous 4-dimension 1–5 ratings with required comment when any ≤2, plus a recheck for patterns like 3+ 1-star ratings in 7 days — but the prompt does not define anonymity enforcement, score derivation, or "unusual reviewer behavior."
- **My Understanding:** Anonymity is enforced at read-time (identity stored for abuse detection, stripped from courier-visible views), and the recheck runs synchronously on submit.
- **Solution:** `service_evaluation` stores `delivery_request_id`, `submitted_by_user_id` (used only by abuse detection / Admin audit), four `SMALLINT` scores constrained 1..5, optional `comment` (server returns `422 comment_required` when any dimension ≤2), and derived `overall_score` (mean, one decimal). Non-Admin/Ops reads omit the submitter id and suppress `overall_score` when `count < 3` for the same `(courier_id, week)` to prevent de-anonymization. Recheck rules on submit: `COURIER_LOW_STAR_CLUSTER` (3+ min-1-star for a courier in 7 days), `REVIEWER_BURST` (5+ submissions in 24 h by same user), `REVIEWER_MONOTONE` (last 10 identical score vectors). Matches create `ops_review_queue` rows (`OPEN → IN_REVIEW → DISMISSED|ACTIONED`).

---

### 4. How do multi-tenant isolation, RBAC, ABAC, service tiers, and allow/block lists combine?

- **Problem:** The prompt requires tenant isolation, RBAC + ABAC (tenant/role/tier/ownership), and allow/block lists — but the decision order and tier-vs-role interaction are unspecified.
- **My Understanding:** Permission checks form a short-circuit pipeline, and block-list hits are a hard veto before the service layer.
- **Solution:** All primary tables carry `tenant_id`; the repository base appends `WHERE tenant_id = :caller_tenant_id` and PostgreSQL RLS enforces the same via `app.tenant_id`. Decision pipeline: (1) auth → (2) tenant scope → (3) allow/block list → (4) RBAC action → (5) ABAC row predicate → (6) field masking at serialization. Example ABAC: `delivery_request:update` for `Courier` only when `assigned_courier_id = caller.user_id` AND `status ∈ {ASSIGNED, IN_PROGRESS}`. Rush (<2h) and After-hours tiers require matching `tier:create:*` capabilities. Block-list hits return `403 location_blocked` / `403 courier_blocked` before ABAC runs; allow-list entries only boost dispatcher ranking. Every permission change logs `PERMISSION_CHANGE`; audit export requires `audit:export` (Admin) and itself logs `AUDIT_EXPORT`.

---

### 5. How does the training question bank handle rich content, publishing states, and bulk CSV/XLSX import?

- **Problem:** Questions draft/publish/offline, carry rich text + images + formulas, and support bulk CSV/XLSX import with inline validation — but offline semantics, asset storage, and validation flow are unspecified.
- **My Understanding:** Publishing is versioned (drafts preserved), assets are local-only references, and import validates row-by-row before a two-phase commit.
- **Solution:** `training_question` carries `status ∈ {DRAFT, PUBLISHED, OFFLINE}` with free forward/backward transitions; in-flight attempts keep the version they started on, so retracting never rewrites history. Rich content is sanitized HTML (allowlist: `p, ul, ol, li, strong, em, code, pre, img, span.math`); `<img src>` must match `local://question_asset/{uuid}` — any `http(s)://` is rejected. Formulas use sanitized MathJax TeX inside `<span class="math">`. Tags: free-form `topic` + `difficulty ∈ {EASY, MEDIUM, HARD}`. Bulk import streams `.csv`/`.xlsx` with columns `external_id, prompt_html, answer_html, topic, difficulty, tags[]`, emits per-row `{valid|invalid, errors[]}` for Livewire inline display, and commits in two phases: staging table → atomic promotion on confirm, or discard on cancel.

---

### 6. How do local auth, session caps, password recovery, and audit export work together offline?

- **Problem:** Local-only auth (≥12 chars, 5-failure 15-min lockout), two active sessions max with same-account different-workstation blocking unless Admin overrides, recovery by Admin reset or security questions (no email/SMS), and audit export by authorized Admins — but enforcement details are unspecified.
- **My Understanding:** Sessions are server-side rows keyed by device fingerprint, the override is a short-lived grant, and audit exports are themselves audited.
- **Solution:** Argon2id + per-record salt; API enforces min 12 chars (`422 password_policy_violation`); 5 failures in 15 min sets `locked_until` and returns `423 locked`. Sessions persist in `active_sessions` keyed by `(user_id, device_fingerprint)` where fingerprint = hash(user-agent + IP + cookie nonce); a 3rd login evicts the oldest and logs `SESSION_EVICTED`, and the superseded session gets `401 session_superseded`. A new fingerprint while at the cap returns `409 concurrent_login_blocked` unless the account holds an active `admin_override:allow_concurrent` grant (max TTL 24 h, single-use-per-workstation, audited). Recovery: Admin reset issues a single-use temporary password with forced-change-on-next-login; security-question path requires 2 of 3 Argon2id-hashed answers, then same forced-change flow; 5 failed question attempts lock recovery for 24 h. Audit is append-only (trigger-enforced). `audit:export` (Admin) streams NDJSON or CSV filtered by date range + action type and writes an `AUDIT_EXPORT` row with actor, filter, row count, and content hash.
