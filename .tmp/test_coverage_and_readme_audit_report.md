# Test Coverage Audit

## Project Type Detection
- README top section does **not** explicitly declare one of: `backend | fullstack | web | android | ios | desktop` (observed in `README.md:1`).
- Light static inference indicates **fullstack**:
  - Backend API + web routes: `routes/api.php`, `routes/web.php`
  - Frontend assets/tests: `resources/js/offline-queue.js`, `resources/js/__tests__/offline-queue.test.js`
  - Browser E2E: `tests/Browser/LiveCheckinReplayTest.php`, `tests/Browser/OfflineReplayTest.php`
- Strict-mode assumed type: **fullstack**.

## Backend Endpoint Inventory

### API Endpoints (from `routes/api.php`, resolved with Laravel API prefix `/api`)
1. `POST /api/auth/login`
2. `POST /api/auth/recover/start`
3. `POST /api/auth/recover/verify`
4. `POST /api/auth/logout`
5. `POST /api/auth/change-password`
6. `GET /api/auth/me`
7. `POST /api/auth/admin-reset/{userId}`
8. `POST /api/locations`
9. `GET /api/locations/{id}`
10. `POST /api/permission-grants`
11. `POST /api/permission-grants/{id}:revoke`
12. `POST /api/delivery-requests`
13. `POST /api/delivery-requests/{id}:assign`
14. `POST /api/delivery-requests/{id}:cancel`
15. `POST /api/stops/{stopId}/checkins`
16. `POST /api/checkins/photos`
17. `POST /api/delivery-requests/{id}/evaluations`
18. `GET /api/evaluations/{id}`
19. `GET /api/delivery-requests/{id}/trajectory`
20. `GET /api/service-tiers`
21. `POST /api/service-tiers`
22. `PUT /api/service-tiers/{id}`
23. `GET /api/allow-block`
24. `POST /api/allow-block`
25. `DELETE /api/allow-block/{id}`
26. `POST /api/training/assets`
27. `GET /api/training/assets/{uuid}`
28. `GET /api/ops/review-queue`
29. `POST /api/ops/review-queue/{id}:claim`
30. `POST /api/ops/review-queue/{id}:dismiss`
31. `POST /api/ops/review-queue/{id}:action`
32. `POST /api/questions`
33. `PUT /api/questions/{id}`
34. `POST /api/questions/{id}:publish`
35. `POST /api/questions/{id}:offline`
36. `POST /api/questions/imports`
37. `POST /api/questions/imports/{id}:confirm`
38. `POST /api/questions/imports/{id}:discard`
39. `GET /api/questions/exports`
40. `GET /api/admin/audit/logs`
41. `POST /api/admin/audit/logs:export`
42. `GET /api/admin/backups`
43. `POST /api/admin/backups:dump`
44. `POST /api/admin/backups/{id}/restore:stage`
45. `POST /api/admin/backups/{id}/restore:commit`

### Web Endpoints (from `routes/web.php` + `bootstrap/app.php`)
- `GET /`, `GET /login`, `POST /login`, `POST /logout`
- `GET /health`, `GET /health/ready`, `GET /metrics`, `GET /up`
- `GET /requests`, `GET /requests/new`, `GET /requests/{requestId}/evaluate`
- `GET /my-routes`
- `GET /dispatch`, `GET /review-queue`, `GET /questions`, `GET /questions/export`, `GET /allow-block`, `GET /service-tiers`
- `GET /admin/users`, `GET /admin/audit`

## API Test Mapping Table

| Endpoint | Covered | Test Type | Test Files | Evidence |
|---|---|---|---|---|
| `POST /api/auth/login` | yes | true no-mock HTTP | `API_tests/Phase2/AuthLoginTest.php`, `API_tests/Phase2/AuthFlowTest.php` | `it('POST /api/auth/login returns token...')`, login calls in AuthFlow |
| `POST /api/auth/recover/start` | yes | true no-mock HTTP | `API_tests/Phase2/AuthFlowTest.php` | `it('recovers password via 2-of-3...')` |
| `POST /api/auth/recover/verify` | yes | true no-mock HTTP | `API_tests/Phase2/AuthFlowTest.php` | same test + `it('rejects recover/verify for unknown user')` |
| `POST /api/auth/logout` | yes | true no-mock HTTP | `API_tests/Phase2/AuthFlowTest.php` | `it('logs out and deletes the token')` |
| `POST /api/auth/change-password` | yes | true no-mock HTTP | `API_tests/Phase2/AuthFlowTest.php` | `it('changes a password...')`, `it('rejects change-password...')` |
| `GET /api/auth/me` | yes | true no-mock HTTP | `API_tests/Phase2/AuthFlowTest.php`, `tests/Feature/Phase2/TokenSkewTest.php` | `it('serves /api/auth/me')`, token skew tests |
| `POST /api/auth/admin-reset/{userId}` | yes | true no-mock HTTP | `API_tests/Phase2/AdminResetTest.php` | `it('admin can reset another user password...')` |
| `POST /api/locations` | yes | true no-mock HTTP | `API_tests/Phase3/LocationMaskingTest.php` | `it('returns masked address...')` |
| `GET /api/locations/{id}` | yes | true no-mock HTTP | `API_tests/Phase3/LocationMaskingTest.php` | same file, multiple `getJson('/api/locations/...')` |
| `POST /api/permission-grants` | yes | true no-mock HTTP | `API_tests/Phase3/PermissionGrantApiTest.php` | `it('admin creates a grant and revokes it')` |
| `POST /api/permission-grants/{id}:revoke` | yes | true no-mock HTTP | `API_tests/Phase3/PermissionGrantApiTest.php`, `API_tests/Phase3/LocationMaskingTest.php` | revoke tests |
| `POST /api/delivery-requests` | yes | true no-mock HTTP | `API_tests/Phase4/DeliveryFlowTest.php`, `API_tests/Phase10/FullFlowOfflineReplayTest.php` | create request tests |
| `POST /api/delivery-requests/{id}:assign` | yes | true no-mock HTTP | `API_tests/Phase4/DeliveryFlowTest.php`, `API_tests/Phase4/AssignmentValidationTest.php` | assignment tests |
| `POST /api/delivery-requests/{id}:cancel` | yes | true no-mock HTTP | `API_tests/Phase4/DeliveryFlowTest.php` | cancel tests |
| `POST /api/stops/{stopId}/checkins` | yes | true no-mock HTTP | `API_tests/Phase4/DeliveryFlowTest.php`, `API_tests/Phase4/CrossTenantStopCheckinTest.php`, `API_tests/Phase10/FullFlowOfflineReplayTest.php` | check-in flow + cross-tenant |
| `POST /api/checkins/photos` | yes | true no-mock HTTP | `API_tests/Phase4/DeliveryFlowTest.php` | `it('uploads a photo and rejects oversized / wrong-mime uploads')` |
| `POST /api/delivery-requests/{id}/evaluations` | yes | true no-mock HTTP | `API_tests/Phase5/EvaluationApiTest.php`, `API_tests/Phase5/EvaluationAuthzTest.php`, `API_tests/Phase5/EvaluationDuplicateTest.php` | submit + authz + duplicate tests |
| `GET /api/evaluations/{id}` | yes | true no-mock HTTP | `API_tests/Phase5/EvaluationApiTest.php`, `API_tests/Phase5/EvaluationAuthzTest.php` | evaluation read tests |
| `GET /api/delivery-requests/{id}/trajectory` | yes | true no-mock HTTP | `API_tests/Phase4/TrajectoryAccessTest.php`, `API_tests/Phase4/CrossTenantStopCheckinTest.php` | trajectory access tests |
| `GET /api/service-tiers` | yes | true no-mock HTTP | `API_tests/Phase3/ServiceTierApiTest.php` | `it('ops can list service tiers')` |
| `POST /api/service-tiers` | yes | true no-mock HTTP | `API_tests/Phase3/ServiceTierApiTest.php` | create tier test |
| `PUT /api/service-tiers/{id}` | yes | true no-mock HTTP | `API_tests/Phase3/ServiceTierApiTest.php` | deactivate tier test |
| `GET /api/allow-block` | yes | true no-mock HTTP | `API_tests/Phase3/AllowBlockApiTest.php` | list allow/block test |
| `POST /api/allow-block` | yes | true no-mock HTTP | `API_tests/Phase3/AllowBlockApiTest.php` | create allow/block test |
| `DELETE /api/allow-block/{id}` | yes | true no-mock HTTP | `API_tests/Phase3/AllowBlockApiTest.php` | delete allow/block test |
| `POST /api/training/assets` | yes | HTTP with mocking | `API_tests/Phase7/TrainingAssetAccessTest.php` | `Storage::fake('local')` + upload tests |
| `GET /api/training/assets/{uuid}` | yes | HTTP with mocking | `API_tests/Phase7/TrainingAssetAccessTest.php` | same file, show endpoint tests with fake storage |
| `GET /api/ops/review-queue` | yes | true no-mock HTTP | `API_tests/Phase5/OpsReviewApiTest.php`, `API_tests/Phase10/FullFlowOfflineReplayTest.php` | list queue tests |
| `POST /api/ops/review-queue/{id}:claim` | yes | true no-mock HTTP | `API_tests/Phase5/OpsReviewApiTest.php`, `API_tests/Phase10/FullFlowOfflineReplayTest.php` | claim tests |
| `POST /api/ops/review-queue/{id}:dismiss` | yes | true no-mock HTTP | `API_tests/Phase5/OpsReviewApiTest.php`, `API_tests/Phase10/FullFlowOfflineReplayTest.php` | dismiss tests |
| `POST /api/ops/review-queue/{id}:action` | yes | true no-mock HTTP | `API_tests/Phase5/OpsReviewApiTest.php` | action test |
| `POST /api/questions` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionCrudTest.php` | create question test |
| `PUT /api/questions/{id}` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionCrudTest.php` | update question test |
| `POST /api/questions/{id}:publish` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionCrudTest.php` | publish test |
| `POST /api/questions/{id}:offline` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionCrudTest.php` | offline test |
| `POST /api/questions/imports` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionImportTest.php`, `API_tests/Phase7/QuestionXlsxTest.php` | `$this->call('POST', '/api/questions/imports', ...)` |
| `POST /api/questions/imports/{id}:confirm` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionImportTest.php`, `API_tests/Phase7/QuestionXlsxTest.php` | confirm tests |
| `POST /api/questions/imports/{id}:discard` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionImportTest.php` | discard test |
| `GET /api/questions/exports` | yes | true no-mock HTTP | `API_tests/Phase7/QuestionCrudTest.php`, `API_tests/Phase7/QuestionXlsxTest.php` | CSV/XLSX export tests |
| `GET /api/admin/audit/logs` | yes | true no-mock HTTP | `API_tests/Phase9/AdminAuditApiTest.php`, `API_tests/Phase9/AdminAuditValidationTest.php` | list/filter tests |
| `POST /api/admin/audit/logs:export` | yes | true no-mock HTTP | `API_tests/Phase9/AdminAuditApiTest.php`, `API_tests/Phase9/AdminAuditValidationTest.php` | export + validation tests |
| `GET /api/admin/backups` | yes | true no-mock HTTP | `API_tests/Phase9/AdminBackupApiTest.php`, `API_tests/Phase9/AdminBackupFullFlowTest.php` | backup list tests |
| `POST /api/admin/backups:dump` | **no** | not covered | none | route exists in `routes/api.php`; no matching HTTP test call found |
| `POST /api/admin/backups/{id}/restore:stage` | yes | true no-mock HTTP | `API_tests/Phase9/AdminBackupApiTest.php`, `API_tests/Phase9/AdminBackupFullFlowTest.php`, `API_tests/Phase9/AdminBackupHardeningTest.php` | stage tests |
| `POST /api/admin/backups/{id}/restore:commit` | yes | true no-mock HTTP | `API_tests/Phase9/AdminBackupApiTest.php`, `API_tests/Phase9/AdminBackupFullFlowTest.php`, `API_tests/Phase9/AdminBackupHardeningTest.php` | commit tests |

## API Test Classification

### 1) True No-Mock HTTP
- `API_tests/Phase2/*`, `Phase3/*`, `Phase4/*`, `Phase5/*`, `Phase7/Question*`, `Phase9/AdminAudit*`, `Phase9/AdminBackup*`, `Phase10/FullFlowOfflineReplayTest.php`
- Also relevant HTTP API behavior checks in `tests/Feature/Phase2/TokenSkewTest.php`, `tests/Feature/Phase2/UnauthTenantContextCleanupTest.php`

### 2) HTTP with Mocking
- `API_tests/Phase7/TrainingAssetAccessTest.php`
  - `Storage::fake('local')` changes storage backend used in request execution path.

### 3) Non-HTTP (unit/integration without HTTP)
- `tests/Unit/**/*.php` (pure unit)
- Many `tests/Feature/Phase4/Phase5/Phase6` service-level tests (direct service invocation)
- Livewire component tests via `Livewire::test(...)` in `tests/Feature/Phase8/*`

## Mock Detection (Strict)
- `Storage::fake('local')` in `API_tests/Phase7/TrainingAssetAccessTest.php`
  - Mocked element: storage disk/backend for training asset upload/show path.
- `$this->app->singleton(KekProvider::class, ...)` in `tests/Feature/Phase9/HealthMetricsTest.php`
  - Mocked element: DI override for readiness dependency in `/health/ready` failure-path test.
- Browser-side mocked transport in `tests/Browser/OfflineReplayTest.php`
  - Mocked element: client fetch (`window.__lex_fake_fetch`) during offline queue drain.

## Coverage Summary
- Total API endpoints: **45**
- API endpoints with HTTP tests (any): **44**
- API endpoints with TRUE no-mock HTTP tests: **42**
- HTTP coverage: **97.78%** (`44 / 45`)
- True API coverage: **93.33%** (`42 / 45`)
- Uncovered API endpoint: `POST /api/admin/backups:dump`

## Unit Test Analysis

### Backend Unit Tests
- Unit files:
  - `tests/Unit/Phase2/Argon2HasherTest.php`
  - `tests/Unit/Phase2/CanonicalJsonTest.php`
  - `tests/Unit/Phase2/CanonicalJsonExtraTest.php`
  - `tests/Unit/Phase2/DeviceFingerprintTest.php`
  - `tests/Unit/Phase2/DomainExceptionTest.php`
  - `tests/Unit/Phase2/SecretFileTest.php`
  - `tests/Unit/Phase3/CoordinateMaskerTest.php`
  - `tests/Unit/Phase7/HtmlSanitizerTest.php`
- Modules covered:
  - Services/utilities: `Argon2Hasher`, `DeviceFingerprint`, `CoordinateMasker`, `HtmlSanitizer`
  - Support/exception primitives: `CanonicalJson`, `SecretFile`, `DomainException`
- Additional backend service coverage exists in feature tests:
  - `PhotoService`, `EvaluationService`, `RbacService`, `AbacService`, `TierEntitlementService` (e.g., `tests/Feature/Phase4/PhotoServiceTest.php`, `tests/Feature/Phase5/EvaluationRulesTest.php`, `tests/Feature/Phase6/*`)
- Important backend modules not directly unit-tested:
  - API controllers as unit targets (`app/Http/Controllers/Api/*.php`) are mainly covered via HTTP tests, not unit tests.
  - `BackupService` has feature/service tests but no direct dedicated unit tests.
  - Middleware unit isolation is limited (token skew covered through HTTP behavior, not dedicated middleware unit suite).

### Frontend Unit Tests (STRICT)
- Frontend test files:
  - `resources/js/__tests__/offline-queue.test.js`
  - `resources/js/__tests__/setup.js`
- Framework/tools detected:
  - Vitest (`vitest.config.js`, `package.json` scripts)
  - `fake-indexeddb` test environment shim
- Components/modules covered:
  - `resources/js/offline-queue.js` only
- Important frontend modules/components not tested:
  - `resources/js/app.js`
  - `resources/js/bootstrap.js`
  - Livewire frontend behavior for key screens (`/requests/new`, `/my-routes`, `/review-queue`, `/questions`, `/service-tiers`) lacks JS unit/component tests; existing checks are mostly PHP Livewire tests.

### Mandatory Verdict
- **Frontend unit tests: PRESENT**
- Strict sufficiency judgment (fullstack): **insufficient breadth** (single JS module only) → **CRITICAL GAP**.

### Cross-Layer Observation
- Testing is backend-heavy: strong API and service coverage.
- Frontend automated unit coverage is narrow to offline queue logic; UI-layer test balance is weak.

## API Observability Check
- Strong examples with explicit endpoint/input/response assertions:
  - `API_tests/Phase4/DeliveryFlowTest.php`
  - `API_tests/Phase5/EvaluationApiTest.php`
  - `API_tests/Phase7/QuestionCrudTest.php`
- Weak/partial observability cases (status-only or limited payload assertions):
  - Several authz/negative-path cases in `API_tests/Phase9/AdminBackupApiTest.php`
  - Some role-denial checks in `API_tests/Phase3/ServiceTierApiTest.php` and `API_tests/Phase3/AllowBlockApiTest.php`

## Test Quality & Sufficiency
- Success paths: broadly covered across auth, delivery lifecycle, evaluations, questions, admin audit/backup stage/commit.
- Failure/edge cases: substantial (lockout, token skew, invalid topology, duplicate submissions, cross-tenant isolation, invalid formats).
- Auth/permissions: strong across roles and tenant boundaries.
- Integration boundaries: good API integration depth, including browser E2E (`tests/Browser/LiveCheckinReplayTest.php`).
- Over-mocking risk: generally low; notable only in training asset storage tests and specific readiness/browser scenarios.
- `run_tests.sh` check:
  - Docker-based orchestration: **OK** (`docker compose -f docker/compose.test.yml ...`).
  - Local host dependency requirement: **not required** for PHP/Node/DB runtime (installs happen inside container).

## End-to-End Expectations (Fullstack)
- Real FE↔BE E2E exists:
  - `tests/Browser/LiveCheckinReplayTest.php` (real browser to real backend)
- Partial mocked FE flow also exists:
  - `tests/Browser/OfflineReplayTest.php` (fake fetch path)
- Conclusion: fullstack E2E is **present but narrow in scope** (mainly check-in/offline queue flow).

## Tests Check
- Static-only inspection performed: **yes**.
- Runtime execution performed: **no** (per constraint).
- Evidence completeness: high for route→test mapping; medium for behavioral sufficiency due static-only limitation.

## Test Coverage Score (0–100)
- **78 / 100**

## Score Rationale
- High endpoint HTTP coverage and strong negative-path/security testing raise score.
- Penalties:
  - uncovered API endpoint `POST /api/admin/backups:dump`
  - two API endpoints only covered with mocked storage backend
  - frontend unit coverage breadth is insufficient for a fullstack project (critical gap)
  - multiple web routes not directly exercised via HTTP route tests

## Key Gaps
1. Missing direct HTTP coverage for `POST /api/admin/backups:dump`.
2. Frontend unit suite is too narrow (only `offline-queue.js`) for fullstack scope (**CRITICAL GAP**).
3. Training asset endpoint coverage relies on `Storage::fake`, so no true no-mock API execution evidence for storage path.
4. Web route coverage is partial; several Livewire pages are not route-hit tested.

## Confidence & Assumptions
- Confidence: **high** on endpoint inventory and API mapping (direct route + test file inspection).
- Confidence: **medium** on sufficiency quality due static-only analysis.
- Assumptions:
  - Laravel API prefix `/api` is applied via framework routing (`bootstrap/app.php` with `api: routes/api.php`).
  - No hidden route registration outside inspected route files.

---

# README Audit

## README Location
- Found at required path: `README.md`.

## Hard Gate Evaluation

### Formatting
- PASS: markdown is structured and readable (`README.md`).

### Startup Instructions (Backend/Fullstack)
- PASS: includes Docker startup command containing `docker-compose up` (`README.md`, "Running the Application").

### Access Method
- PASS: explicit URL/port access listed (`http://localhost:80`, `/api`, `/health`).

### Verification Method
- **FAIL**: no explicit end-user verification flow (e.g., concrete curl/Postman command sequence or explicit UI scenario with expected outputs).

### Environment Rules (Strict)
- PASS (README content): does not instruct host-level `npm install`, `pip install`, `apt-get`, or manual DB provisioning.
- Note: `README.md` includes `cp .env.example .env`; this is not package/db install, but it is a manual setup step.

### Demo Credentials (Conditional Auth)
- Auth is clearly present (login routes + role middleware in `routes/web.php`, `routes/api.php`).
- README provides credentials for Administrator/Attorney/Courier only.
- **FAIL**: missing credentials for **Operations** role (required: all roles).

## Engineering Quality
- Tech stack clarity: good.
- Architecture explanation: good (UI↔API boundary note present).
- Testing instructions: moderate (script usage present, but no validation outcomes/examples).
- Security/roles explanation: partial (mentions controls, but seeded role coverage is incomplete).
- Workflow clarity: moderate.
- Presentation quality: good.

## High Priority IssuesSSS
1. Missing required verification procedure to confirm system works (no concrete API/Web validation workflow).
2. Missing seeded/demo credentials for the Operations role while auth/role model clearly exists.

## Medium Priority Issues
1. Project type is not explicitly declared at top (`backend/fullstack/web/android/ios/desktop`), forcing inference.
2. Startup guidance includes manual `.env` copy without clarifying whether compose auto-handles this in all environments.

## Low Priority Issues
1. "API Documentation (if applicable): /health" is semantically unclear (`/health` is health endpoint, not API docs).
2. Some wording is normative/aspirational ("should") vs deterministic setup guarantees.

## Hard Gate Failures
1. Verification Method: **FAILED**
2. Demo Credentials for all roles (auth-enabled project): **FAILED**

## README Verdict
- **FAIL**
