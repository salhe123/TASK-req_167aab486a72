# LexRoute Legal Courier Operations — API Specification

Base URL: `/api`
All authenticated endpoints require `Authorization: Bearer <session-token>`.
All state-changing requests from the Livewire UI require a CSRF double-submit header `X-CSRF-Token: <value>`.
Session tokens carry an embedded `issued_at`; the server rejects tokens whose skew exceeds 60 seconds.
Every authenticated request is tenant-scoped server-side — cross-tenant resource ids return `404 not_found` (never leak existence).
All list endpoints support `page` and `size` query parameters.

---

## 1. Authentication & Session (`/api/auth`)  *(addresses Q6)*

### POST `/login`
Request:
```json
{ "username": "courier1", "password": "MinimumTwelveCharsPass" }
```
Response:
```json
{
  "token": "opaque-signed-session-token",
  "expiresInSeconds": 28800,
  "roles": ["COURIER"],
  "fieldViewAllowlist": [],
  "tenantId": "uuid"
}
```
Errors:
- 401 `unauthenticated` — invalid credentials
- 422 `password_policy_violation` — new password < 12 chars (on `/change-password`)
- 423 `locked` — 5 failed attempts within 15 minutes
- 409 `concurrent_login_blocked` — already at the 2-session cap from a different device fingerprint and no active Admin override

### POST `/logout`
Invalidates the current session row.

### POST `/change-password`
```json
{ "oldPassword": "...", "newPassword": "AtLeastTwelveChars" }
```
Errors:
- 422 `password_policy_violation` — new password < 12 chars

### POST `/recover/start`
Initiates security-question recovery for a username.
```json
{ "username": "courier1" }
```
Response:
```json
{ "recoveryId": "uuid", "questions": ["First pet's name?", "Mother's maiden name?", "First street lived on?"] }
```

### POST `/recover/verify`
Requires 2 of 3 correct answers. Issues a single-use temp password with forced change on next login.
```json
{ "recoveryId": "uuid", "answers": [{ "questionId": "uuid", "answer": "..." }, { "questionId": "uuid", "answer": "..." }] }
```
Errors:
- 423 `recovery_locked` — 5 failed recovery attempts; locked 24 h

### GET `/session`
Current session metadata including active roles, tenant id, remaining idle time, and field-view allowlist.

---

## 2. Delivery Requests (`/api/delivery-requests`)  *(addresses Q1, Q4)*

### POST `/`  *(Attorney/Client)*
Create a delivery request. Block-list hits are rejected **before** RBAC.
```json
{
  "serviceTier": "RUSH_2H",
  "pickupLocationId": "uuid",
  "dropoffLocationId": "uuid",
  "notes": "Sealed envelope, hand to counsel of record"
}
```
Response:
```json
{ "id": "uuid", "state": "SUBMITTED", "slaDueAt": "04/20/2026 05:45 PM" }
```
Errors:
- 403 `location_blocked` — pickup or dropoff on tenant block-list
- 403 `tier_not_entitled` — caller lacks `tier:create:rush` / `tier:create:after_hours`
- 422 `validation_failed`

### GET `/`
Filters: `state`, `assignedCourierId`, `serviceTier`, `dateFrom`, `dateTo`.
Attorney callers see only their own rows (ABAC). Courier callers see only requests assigned to `self`.

### GET `/{id}`
Returns the request with the caller's visible fields; sensitive address/coord fields are masked unless §4 grant is held.

### POST `/{id}:assign`  *(Operations, Administrator)*
```json
{ "courierId": "uuid", "stops": [ { "locationId": "uuid", "stopType": "PICKUP" }, { "locationId": "uuid", "stopType": "DROP" } ] }
```
Transitions `SUBMITTED → ASSIGNED`. Produces ordered `route_stops` with server-computed `mileEstimate`.
Errors:
- 403 `courier_blocked` — courier on block-list

### POST `/{id}:cancel`  *(Operations, Administrator)*
```json
{ "reason": "Client withdrew request" }
```
Reachable from `SUBMITTED` or `ASSIGNED`.

### GET `/{id}/route`
Returns the ordered stop list with mile estimates and per-stop check-in status. Courier-visible addresses are masked per §4.

---

## 3. Check-ins & Offline Replay (`/api/checkins`)  *(addresses Q1)*

### POST `/`  *(Courier)*
Record a check-in. Safe to replay from the client's IndexedDB buffer — server dedupes by `(stopId, type, idempotencyKey)`.
```json
{
  "stopId": "uuid",
  "type": "ARRIVED",
  "observedAt": "04/20/2026 02:13 PM",
  "idempotencyKey": "client-generated-uuid",
  "photoId": "uuid",
  "latFull": "40.712345",
  "lngFull": "-74.005987"
}
```
Response:
```json
{ "id": "uuid", "serverReceivedAt": "04/20/2026 02:14 PM", "lateArrival": false, "deduped": false }
```
Behavior:
- Enforced order per stop: `ARRIVED → PICKED_UP → DELIVERED` (pickup) or `ARRIVED → DELIVERED` (drop)
- Coordinates, if provided, store reduced-precision in a clear column and full-precision encrypted at rest (§4)
- First `ARRIVED` on the first stop transitions the request to `IN_PROGRESS`; final `DELIVERED` on the last stop transitions to `COMPLETED`

Errors:
- 409 `checkin_order_violation` — e.g., `PICKED_UP` before `ARRIVED`
- 403 `out_of_scope` — stop not on a request assigned to caller
- 409 `invalid_transition` — request already `COMPLETED` or `CANCELED`

### POST `/photos`  *(Courier)*
`multipart/form-data`. JPEG or PNG, ≤10 MB. Server computes SHA-256 content hash; files are stored on a local volume, never external.
Response:
```json
{ "photoId": "uuid", "sha256": "...", "bytes": 812345 }
```

---

## 4. Locations & Sensitive Location Grants (`/api/locations`, `/api/permission-grants`)  *(addresses Q2)*

### POST `/locations`  *(Attorney/Client, Operations)*
Create a saved location via offline pin-drop canvas or manual entry.
```json
{
  "label": "Main St Office",
  "addressFull": "1247 Main St, Suite 300",
  "latFull": "40.712345",
  "lngFull": "-74.005987"
}
```
Server stores `address_masked` (e.g., `1200 Block, Main St`) and reduced-precision coords in clear columns; full forms are encrypted at rest.

### GET `/locations/{id}`
Response (caller without `sensitive_location:view` grant):
```json
{
  "id": "uuid",
  "label": "Main St Office",
  "address": "1200 Block, Main St",
  "lat": "40.712",
  "lng": "-74.006"
}
```
Response (caller with grant):
```json
{
  "id": "uuid",
  "label": "Main St Office",
  "address": "1247 Main St, Suite 300",
  "lat": "40.712345",
  "lng": "-74.005987"
}
```
Each full-precision read appends a `SENSITIVE_LOCATION_ACCESS` audit row.

### GET `/delivery-requests/{id}/trajectory`
Returns time-series points for the assigned courier's movement. Reduced-precision by default; full precision returned only with `sensitive_location:view` grant scoped to the trajectory's `delivery_request_id` or tenant-wide.

### POST `/permission-grants`  *(Administrator)*
```json
{
  "userId": "uuid",
  "resourceType": "delivery_request",
  "resourceId": "uuid",
  "reason": "Ops follow-up on abnormal review W-842",
  "expiresAt": "04/27/2026 05:00 PM"
}
```
Response:
```json
{ "id": "uuid" }
```
Writes `PERMISSION_CHANGE` audit.

### POST `/permission-grants/{id}:revoke`  *(Administrator)*
Immediate — grants are re-checked per request, not cached in sessions.

---

## 5. Service Evaluations (`/api/evaluations`)  *(addresses Q3)*

### POST `/`  *(Attorney/Client — submitter of the delivery request)*
Anonymous on read; submitter id is stored but never exposed to the Courier or their chain.
```json
{
  "deliveryRequestId": "uuid",
  "timeliness": 5,
  "professionalism": 4,
  "handling": 2,
  "communication": 3,
  "comment": "Package arrived slightly damaged."
}
```
Server validates:
- All four dimensions in 1..5
- If **any** dimension ≤ 2 and `comment` is empty → `422 comment_required`

Response:
```json
{ "id": "uuid", "overallScore": "3.5" }
```
If the submission triggers an abnormal-rating rule, the response additionally carries `flagged: true` (the Operations queue entry is created server-side; submitter does not see which rule).

### GET `/`  *(Operations, Administrator)*
Filters: `courierId`, `dateFrom`, `dateTo`, `minScore`, `maxScore`.

### GET `/couriers/{courierId}/summary`  *(Operations, Administrator, Courier self)*
Courier-visible summary strips submitter identity and suppresses `overallScore` when `count < 3` for the same `(courierId, week)`:
```json
{ "courierId": "uuid", "windowDays": 7, "count": 2, "overallScore": null, "dimensions": null }
```

### GET `/{id}`
Returns the full evaluation (Operations/Admin) or a redacted view (any other role).

---

## 6. Abnormal-Review Queue (`/api/ops/review-queue`)  *(addresses Q3)*

### GET `/`  *(Operations, Administrator)*
Filters: `ruleCode`, `status`, `courierId`, `dateFrom`, `dateTo`.
Response item:
```json
{
  "id": "uuid",
  "ruleCode": "COURIER_LOW_STAR_CLUSTER",
  "courierId": "uuid",
  "submitterId": null,
  "evidenceRef": ["uuid", "uuid", "uuid"],
  "status": "OPEN",
  "createdAt": "04/20/2026 10:05 AM"
}
```

### POST `/{id}:claim`  *(Operations)*
Transitions `OPEN → IN_REVIEW`.

### POST `/{id}:dismiss`  *(Operations)*
```json
{ "resolutionNote": "Legitimate complaints; courier coached via separate flow." }
```

### POST `/{id}:action`  *(Operations)*
```json
{
  "resolutionNote": "Moving courier to block-list pending review.",
  "allowBlockChange": { "targetType": "COURIER", "targetId": "uuid", "mode": "BLOCK", "reason": "Pattern of 1-star complaints" }
}
```
If `allowBlockChange` is supplied, the created entry is linked via `allow_block_change_id`.

---

## 7. Service Tiers & Allow/Block Lists (`/api/admin/service-tiers`, `/api/admin/allow-block`)  *(addresses Q4)*

### GET `/service-tiers`
Returns the tenant's tiers: `STANDARD`, `RUSH_2H`, `AFTER_HOURS`, with `slaMinutes` and `isActive`.

### PUT `/service-tiers/{code}`  *(Administrator)*
```json
{ "slaMinutes": 120, "isActive": true }
```

### GET `/allow-block`
Filters: `targetType` (`COURIER` | `LOCATION`), `mode` (`ALLOW` | `BLOCK`).

### POST `/allow-block`  *(Operations, Administrator)*
```json
{ "targetType": "LOCATION", "targetId": "uuid", "mode": "BLOCK", "reason": "Courthouse restricted after hours" }
```
Writes `ALLOW_BLOCK_EDIT` audit.

### DELETE `/allow-block/{id}`  *(Operations, Administrator)*

---

## 8. Training Question Bank (`/api/questions`)  *(addresses Q5)*

### POST `/`  *(Operations, Administrator)*
```json
{
  "promptHtml": "<p>What is the correct chain-of-custody form?</p>",
  "answerHtml": "<p>Form CC-17-A</p>",
  "topic": "chain-of-custody",
  "difficulty": "MEDIUM",
  "tags": ["intake", "paperwork"]
}
```
Server sanitizes HTML (allowlist: `p, ul, ol, li, strong, em, code, pre, img, span.math`); any `<img src>` not matching `local://question_asset/{uuid}` → `422 invalid_question_asset_src`.

### GET `/`
Filters: `status`, `topic`, `difficulty`, `tag`, `keyword`.

### GET `/{id}`
Returns the currently active `training_question_version`.

### PUT `/{id}`  *(Operations, Administrator)*
Edits produce a new immutable `training_question_version` — historical attempts retain the version they saw.

### POST `/{id}:publish`  *(Operations, Administrator)*
Transition `DRAFT → PUBLISHED` or `OFFLINE → PUBLISHED`. Writes `QUESTION_PUBLISH_CHANGE` audit.

### POST `/{id}:offline`  *(Operations, Administrator)*
Transition `PUBLISHED → OFFLINE`. In-flight attempts continue on the version they started on.

### POST `/assets`  *(Operations, Administrator)*
Upload a local asset. `multipart/form-data`. Returns a `local://question_asset/{uuid}` URL usable in `promptHtml` / `answerHtml`.

### POST `/imports`  *(Operations, Administrator)*
Chunked upload for `.csv` / `.xlsx` bulk import. Streams per-row validation back to the client.
Columns: `external_id, prompt_html, answer_html, topic, difficulty, tags[]`.
Response (stream, newline-delimited JSON):
```json
{ "rowNo": 1, "valid": true }
{ "rowNo": 2, "valid": false, "errors": ["difficulty must be one of EASY|MEDIUM|HARD"] }
{ "rowNo": 3, "valid": false, "errors": ["external_id duplicate within file"] }
```
Final message:
```json
{ "importBatchId": "uuid", "totalRows": 120, "validRows": 117 }
```

### POST `/imports/{batchId}:confirm`  *(Operations, Administrator)*
Phase 2 — atomically promotes staging rows to `training_questions` in a transaction.

### POST `/imports/{batchId}:discard`  *(Operations, Administrator)*
Discards the staging batch.

### GET `/exports`
Query: `format=csv|xlsx`, optional `topic`, `difficulty`, `tag`. Returns a streaming file; caller's field-view allowlist is applied to sensitive content.

---

## 9. Administration (`/api/admin`)  *(addresses Q4, Q6)*

### Users — `/admin/users`

#### POST `/`  *(Administrator)*
```json
{ "username": "courier1", "password": "AtLeastTwelveChars", "roleIds": ["uuid"] }
```

#### GET `/`
Filters: `role`, `status`, `keyword`.

#### PUT `/{id}`

#### PUT `/{id}/unlock`  *(Administrator)*
Clears failed-attempt lockout.

#### POST `/{id}/reset-password`  *(Administrator)*
Issues single-use temp password with forced change on next login.

#### GET `/{id}/sessions`  *(Administrator)*
List active sessions for a user (device fingerprint, issued_at, last_seen_at).

#### POST `/{id}/sessions/{sessionId}:revoke`  *(Administrator)*

#### POST `/{id}/admin-overrides`  *(Administrator)*
Issue an `allow_concurrent` override for a specific account.
```json
{ "scope": "allow_concurrent", "expiresAt": "04/21/2026 06:00 PM" }
```
Writes `ADMIN_OVERRIDE_ISSUED` audit.

### Roles — `/admin/roles`

#### POST `/`  *(Administrator)*
```json
{
  "name": "OPERATIONS",
  "fieldViewAllowlist": ["service_evaluations.comment", "service_evaluations.submitter"],
  "permissions": [
    { "resource": "delivery_request", "action": "assign" },
    { "resource": "allow_block_list", "action": "write" },
    { "resource": "ops_review_queue", "action": "work" }
  ]
}
```

#### GET `/`

#### PUT `/{id}`

#### DELETE `/{id}`

### Permissions — `/admin/permissions`

#### GET `/`
Returns the resource/action catalog.

### Audit Logs — `/admin/audit`

#### GET `/logs`
Append-only — no mutation endpoints.
Filters: `actorUserId`, `resourceType`, `resourceId`, `action`, `dateFrom`, `dateTo`.
Covered actions: `PERMISSION_CHANGE`, `SENSITIVE_LOCATION_ACCESS`, `SESSION_EVICTED`, `ADMIN_OVERRIDE_ISSUED`, `ALLOW_BLOCK_EDIT`, `EVALUATION_ANONYMOUS_SUBMIT`, `ABNORMAL_RECHECK_MATCH`, `QUESTION_PUBLISH_CHANGE`, `AUDIT_EXPORT`, `BACKUP_RESTORE`.

#### POST `/logs:export`  *(Administrator, `audit:export`)*
```json
{ "format": "ndjson", "dateFrom": "04/01/2026", "dateTo": "04/20/2026", "actions": ["PERMISSION_CHANGE", "SENSITIVE_LOCATION_ACCESS"] }
```
Streams NDJSON or CSV; writes `AUDIT_EXPORT` audit row with actor, filter, row count, and content hash.

### Backups & Restore — `/admin/backups`

#### GET `/`
List nightly backup archives with size, manifest hash, and age (30-day retention).

#### POST `/{archiveId}/restore:stage`  *(Administrator)*
Phase 1: enter maintenance mode, verify KEK against archive header, restore into staging schema.

#### POST `/{archiveId}/restore:commit`  *(Administrator)*
Phase 2: atomic swap to live schema. Writes `BACKUP_RESTORE` audit.

#### POST `/{archiveId}/restore:abort`  *(Administrator)*
Exits maintenance mode without swap.

---

## 10. Health & Diagnostics

### GET `/health`
Process liveness. `200 { "status": "ok" }`.

### GET `/health/ready`
Checks DB connectivity, migrations applied, and KEK loaded.

### GET `/metrics`
```json
{
  "requestsTotal": 18423,
  "errorsTotal": 12,
  "activeSessions": 17,
  "opsReviewQueueOpen": 4,
  "checkinReplayDedupes": 138,
  "sensitiveLocationReadsTotal": 23
}
```

---

## 11. Conventions

- **Tenant isolation:** every authenticated request scopes by caller's `tenant_id`; cross-tenant ids return `404 not_found` (never leak existence).
- **Permission pipeline:** auth → tenant scope → allow/block list → RBAC → ABAC → field masking at serialization.
- **CSRF:** state-changing requests include `X-CSRF-Token`; missing/invalid → 403.
- **Token anti-replay:** sessions carry `issued_at`; skew > 60 s → 401 `token_skew_exceeded`.
- **Session cap:** two active sessions per account; 3rd login evicts oldest (`401 session_superseded` on its next request); new fingerprint at cap → 409 `concurrent_login_blocked` unless Admin override held.
- **Masking:** sensitive fields return masked unless the caller's `fieldViewAllowlist` grants the field; coordinates reduced to 3 decimals, addresses collapsed to block level.
- **Idempotency:** check-in endpoints dedupe on `(stopId, type, idempotencyKey)`; replays safe.
- **Timestamps:** dates render MM/DD/YYYY and times 12-hour AM/PM on API responses; stored internally as UTC `TIMESTAMPTZ`.
- **Errors:** always envelope `{ "error": "<code>", "message": "...", "details": { ... } }`.

| HTTP | Common codes |
|------|--------------|
| 400 | `validation_failed` |
| 401 | `unauthenticated`, `session_expired`, `token_skew_exceeded`, `session_superseded` |
| 403 | `forbidden`, `out_of_scope`, `location_blocked`, `courier_blocked`, `tier_not_entitled` |
| 404 | `not_found` |
| 409 | `checkin_order_violation`, `concurrent_login_blocked`, `invalid_transition`, `version_conflict` |
| 422 | `comment_required`, `password_policy_violation`, `invalid_question_asset_src` |
| 423 | `locked`, `recovery_locked` |
| 429 | `rate_limited` |
| 500 | `internal_error` |
