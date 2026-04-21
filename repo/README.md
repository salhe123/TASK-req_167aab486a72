# LexRoute

A multi-tenant, offline-first legal courier operations platform for law firms. Attorneys submit secure pickup/delivery requests; couriers run routes and check in per stop with photo evidence and an IndexedDB-backed offline queue; operations manage dispatch, evaluations, and allow/block lists; administrators oversee users, roles, sensitive-location grants, audit logs, and backups. The system enforces row-level tenant isolation in PostgreSQL, Argon2id password hashing, pgcrypto encryption of sensitive fields (addresses, coordinates, evaluation comments), and an append-only audit trail.

## Architecture & Tech Stack

* **Frontend:** Blade, Livewire 3, Alpine.js 3, TailwindCSS 3 (all local — no CDN, no external fonts)
* **Backend:** PHP 8.3, Laravel 11, Laravel Sanctum (opaque bearer tokens), Pest 3
* **Database:** PostgreSQL 16 with `pgcrypto` and Row-Level Security policies on every tenant table
* **Containerization:** Docker & Docker Compose (Required)

## Project Structure

```text
.
├── app/                    # Laravel app source (Controllers, Models, Services, Livewire, Middleware)
├── API_tests/              # Pest API test suite (real HTTP calls against the running stack)
├── bootstrap/              # Laravel bootstrap and middleware wiring
├── config/                 # Laravel + LexRoute config (lexroute.php)
├── database/               # Migrations, factories, seeders
├── docker/                 # Dockerfiles (app, web, db), nginx config, compose.test.yml, secrets
├── public/                 # Public entry point (index.php) and compiled assets
├── resources/              # Blade views, Livewire views, Tailwind input, Alpine + offline-queue.js
├── routes/                 # web.php (Livewire UI + health) and api.php (JSON API)
├── tests/                  # Pest Unit + Feature (Livewire component) tests
├── .env.example            # Example environment variables - MANDATORY FOR TASK WITH .ENV VARIABLE
├── docker-compose.yml      # Multi-container orchestration - MANDATORY
├── run_tests.sh            # Standardized test execution script - MANDATORY
└── README.md               # Project documentation - MANDATORY
```

## Prerequisites

To ensure a consistent environment, this project is designed to run entirely within containers. You must have the following installed:
* [Docker](https://docs.docker.com/get-docker/)
* [Docker Compose](https://docs.docker.com/compose/install/)

## Running the Application

1. **Copy the environment file:**
   ```bash
   cp .env.example .env
   ```

2. **Provision local secrets** (required before `docker-compose up` — the compose
   file mounts these as Docker secrets at `/run/secrets/<name>`):
   ```bash
   mkdir -p docker/secrets
   printf '%s' 'my_local_db_password' > docker/secrets/db_password
   head -c 32 /dev/urandom | base64 > docker/secrets/kek
   ```
   See `docker/secrets/README.md` for the full secret contract and production
   notes (production secrets must come from a secret manager, not this dir).

3. **Build and Start Containers:**
   ```bash
   docker-compose up --build -d
   ```

4. **Access the App:**
   * Frontend: `http://localhost:80`
   * Backend API: `http://localhost:80/api`
   * Health check: `http://localhost:80/health`

5. **Stop the Application:**
   ```bash
   docker-compose down -v
   ```

## Testing

All unit, integration, and E2E tests are executed via a single, standardized shell script. This script automatically handles any necessary container orchestration for the test environment.

Make sure the script is executable, then run it:

```bash
chmod +x run_tests.sh
./run_tests.sh
```
*Note: The `run_tests.sh` script should output a standard exit code (`0` for success, non-zero for failure) to integrate smoothly with CI/CD validators.*

## Seeded Credentials

The database is pre-seeded with the following test users on startup. Use these credentials to verify authentication and role-based access controls.

**Seeded Tenant ID:** `10000000-0000-4000-8000-000000000001`
(required by the login form and `/api/auth/login` payload — `tenant_id` field)

| Role | Username | Password | Notes |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@example.com` | `AdminTest123!` | Full access to all system modules including admin audit and backup. |
| **Attorney** | `user@example.com` | `UserTest123!` | Can create delivery requests, drop pins, and view own evaluations. |
| **Courier** | `guest@example.com` | `GuestTest123!` | Can view assigned routes, check in on stops, and upload photos. |

## Architecture Note — UI ↔ API

The web UI is built with **Laravel Livewire 3**. Per the prompt, mutations from
Livewire go through the same REST API surface external clients use, rather
than reaching into domain services directly.

The boundary is enforced by `app/Support/InternalApiClient.php` — a thin
in-process client that dispatches an HTTP `Request` through the full
routing + middleware stack (`auth:sanctum`, `tenancy`, `token.skew`,
`bind.tenant`). Livewire components construct a payload, call
`$api->post('/api/...', $payload)`, and handle the returned
`['status', 'body', 'ok']` envelope.

This preserves one path for validation, RBAC/ABAC, audit, and error-envelope
shaping — so UI users and external API clients get identical contract
behaviour. External clients still authenticate with Sanctum bearer tokens;
Livewire uses the session-authenticated user, primed onto the Sanctum guard
for the sub-request.

Representative wirings:
- Courier check-in: `MyRoutes::checkin()` → `POST /api/checkins/photos` then
  `POST /api/stops/{id}/checkins`
- Attorney request create: `RequestCreate::save()` → `POST /api/locations`
  (pin-drop side) then `POST /api/delivery-requests`
- Training import: `Questions::importUpload/Confirm/Discard` →
  `POST /api/questions/imports`, `:confirm`, `:discard`
