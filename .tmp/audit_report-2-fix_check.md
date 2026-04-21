# Follow-Up Review of Previously Reported Issues
Date: 2026-04-21

## Scope and Boundary
- Reviewed previously reported issues from `.tmp/delivery_acceptance_architecture_audit_2026-04-21_codex_static_audit.md`
- Static analysis only
- Did not start the project, run tests, run Docker, or perform browser/manual checks
- Conclusions are limited to what is provable from current repository contents

## Summary
- Fixed: 3
- Partially Fixed: 1
- Not Fixed: 0

## Issue-by-Issue Verification

### 1. Web login does not establish stable device nonce, weakening workstation-concurrency controls
- Status: Fixed
- Rationale: Web login now mints/persists a stable `lex_fp` cookie nonce and passes it into auth fingerprint input, aligning with API behavior and addressing the root cause of unstable workstation identity.
- Evidence:
  - app/Http/Controllers/Auth/LoginController.php:49
  - app/Http/Controllers/Auth/LoginController.php:65
  - app/Http/Controllers/Auth/LoginController.php:83
  - app/Services/Security/SessionCapService.php:19

### 2. Location read endpoint lacks object-level record scope beyond tenant+role
- Status: Fixed
- Rationale: `LocationController::show` now enforces object-level ABAC checks for non-Ops/Admin users (attorney ownership/request linkage, courier assigned-stop linkage, or explicit sensitive-location grant), and denies unmatched access as not found.
- Evidence:
  - app/Http/Controllers/Api/LocationController.php:45
  - app/Http/Controllers/Api/LocationController.php:62
  - app/Http/Controllers/Api/LocationController.php:72
  - app/Http/Controllers/Api/LocationController.php:81

### 3. Tenant isolation is not fail-closed at DB layer for key bridge/auth tables
- Status: Partially Fixed
- Rationale: Bridge-table integrity improved via DB triggers (`user_roles`, `role_permissions`), which addresses part of the original root cause. However, auth/session tables (`personal_access_tokens`, `framework_sessions`) are still intentionally left without tenant RLS/tenant column fail-closed enforcement, so DB-layer tenant isolation remains incomplete for the full issue scope.
- Evidence:
  - database/migrations/2026_04_30_000001_bridge_tables_tenant_integrity.php:10
  - database/migrations/2026_04_30_000001_bridge_tables_tenant_integrity.php:19
  - database/migrations/2026_04_20_000012_create_personal_access_tokens_table.php:11
  - database/migrations/2026_04_20_000002_create_users_table.php:27

### 4. Courier UI conditionally hides 0.0-mile estimates
- Status: Fixed
- Rationale: The Blade condition now checks for non-null (`!== null`) instead of truthiness, so `0.0` mile estimates render correctly while preserving null suppression behavior.
- Evidence:
  - resources/views/livewire/courier/my-routes.blade.php:46
  - app/Services/Delivery/DeliveryRequestService.php:155

## Final Assessment
Most previously reported issues are now resolved in static code review: workstation nonce persistence, location object-level authorization, and 0.0-mile rendering are fixed. One high-severity issue is only partially resolved because bridge-table integrity hardening was added but fail-closed DB-level tenant isolation is still not fully implemented for key auth/session tables.
Static boundary still applies:
- This recheck did not execute the project or tests
- Runtime integration behavior remains manual verification scope in general
