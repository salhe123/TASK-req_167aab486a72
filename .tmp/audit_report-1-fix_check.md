# Follow-Up Review of Previously Reported Issues
Date: 2026-04-21

## Scope and Boundary
- Reviewed previously reported issues from `lexroute_delivery_acceptance_architecture_audit.md`
- Static analysis only
- Did not start the project, run tests, run Docker, or perform browser/manual checks
- Conclusions are limited to what is provable from current repository contents

## Summary
- Fixed: 6
- Partially Fixed: 1
- Not Fixed: 0

## Issue-by-Issue Verification

### 1. Assignment API does not enforce required pickup/drop topology for route plans
- Status: Fixed
- Rationale: The assignment service now enforces at least one `PICKUP` and one `DROP`, and rejects non-topological ordering where `PICKUP` appears after `DROP`.
- Evidence:
  - `app/Services/Delivery/DeliveryRequestService.php:96`
  - `app/Services/Delivery/DeliveryRequestService.php:117`

### 2. Offline queue module is imported from raw `/resources` path not declared in Vite inputs
- Status: Fixed
- Rationale: The Blade/Dusk flows no longer import `/resources/js/offline-queue.js` directly; the queue factory is now exposed through the Vite-built app bundle (`window.createOfflineQueue`).
- Evidence:
  - `resources/js/app.js:3`
  - `resources/views/livewire/courier/my-routes.blade.php:106`
  - `tests/Browser/OfflineReplayTest.php:50`
  - `tests/Browser/LiveCheckinReplayTest.php:63`

### 3. Unauthenticated auth endpoints set DB tenant session variable without `finally` cleanup
- Status: Fixed
- Rationale: All previously flagged unauthenticated auth paths now wrap `set_config('app.tenant_id', ...)` in `try/finally` and reset tenant context explicitly.
- Evidence:
  - `app/Http/Controllers/Api/AuthController.php:45`
  - `app/Http/Controllers/Api/AuthController.php:57`
  - `app/Http/Controllers/Api/AuthController.php:110`
  - `app/Http/Controllers/Api/AuthController.php:143`

### 4. Backup restore commit accepts caller-supplied staged path without strict location allowlist
- Status: Fixed
- Rationale: Commit now enforces directory constraints via `assertStagedPathAllowed`, preventing arbitrary staged path locations outside the archive directory.
- Evidence:
  - `app/Services/Backup/BackupService.php:101`
  - `app/Services/Backup/BackupService.php:216`
  - `app/Services/Backup/BackupService.php:225`

### 5. Backup restore path does not verify archive `manifest_hash` before stage/commit
- Status: Fixed
- Rationale: Manifest verification is now performed before both stage and commit, and mismatch throws.
- Evidence:
  - `app/Services/Backup/BackupService.php:81`
  - `app/Services/Backup/BackupService.php:111`
  - `app/Services/Backup/BackupService.php:199`

### 6. Field-level masking policy is defined but not integrated as a generalized enforcement layer
- Status: Partially Fixed
- Rationale: `MaskingPolicy` is now integrated in `LocationResource`, but there is still no evidence of generalized cross-resource enforcement layer; other resources (e.g., evaluations) continue custom serialization without `MaskingPolicy` usage.
- Evidence:
  - `app/Http/Resources/LocationResource.php:7`
  - `app/Http/Resources/LocationResource.php:53`
  - `app/Http/Resources/ServiceEvaluationResource.php:20`

### 7. Dead/unused method in `RequestCreate` references unresolved local type alias
- Status: Fixed
- Rationale: The unused trailing method block has been removed; class now ends after `render()`.
- Evidence:
  - `app/Livewire/Attorney/RequestCreate.php:134`
  - `app/Livewire/Attorney/RequestCreate.php:143`

## Final Assessment
Most previously reported issues are now statically addressed in code, including the major High-severity items around route topology, offline queue import architecture, auth tenant-context cleanup, and backup hardening. One architectural concern remains partially resolved: field-level masking is integrated for locations but is not yet demonstrably generalized across resources as a uniform enforcement layer.
Static boundary still applies:
- This recheck did not execute the project or tests
- Runtime integration behavior remains manual verification scope in general
