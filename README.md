# ReliefGrid — Humanitarian Aid Distribution and Settlement Resilience Platform

CSE470 Software Engineering project. ReliefGrid helps humanitarian teams working in displacement
settlements register households, plan and distribute assistance (in kind and through vouchers), manage
warehouse stock and last-mile deliveries, run shelter repairs, handle grievances, and coordinate
preparedness, risk scoring and incident response at the level of settlement **blocks**.

The application is built with **Laravel 12 (MVC)**, **Blade + Bootstrap 5** views (bundled with Vite),
**PostgreSQL**, and **Laravel Breeze** for session-based authentication.

## Scope so far

Fifteen of the twenty approved features are implemented, on top of the supporting infrastructure
(authentication, roles, reference data):

| # | Feature | Sprint | Owner | Status |
|---|---------|--------|-------|--------|
| 1 | Household registration and token issuance | 1 | Tasfin | ✅ Implemented |
| 2 | Assistance cycle and entitlement planning | 1 | Tasfin | ✅ Implemented |
| 5 | Warehouse and stock management | 1 | Raihan | ✅ Implemented |
| 12 | Shelter repair workflow | 1 | Tuba | ✅ Implemented |
| 14 | Preparedness and incident response | 1 | Lamisa | ✅ Implemented |
| 3 | Distribution session and queue management (works offline) | 2 | Tasfin | ✅ Implemented |
| 7 | Last-mile dispatch and delivery confirmation | 2 | Raihan | ✅ Implemented |
| 16 | Cash and voucher assistance | 2 | Raihan | ✅ Implemented |
| 11 | Grievance resolution and accountability loop | 2 | Tuba | ✅ Implemented |
| 15 | Risk scoring by block | 2 | Lamisa | ✅ Implemented |
| 4 | Duplicate and anomaly detection | 3 | Tasfin | ✅ Implemented |
| 6 | Demand forecasting per distribution point | 3 | Raihan | ✅ Implemented |
| 8 | Partner service mapping | 3 | Tuba | ✅ Implemented |
| 9 | Referral management | 3 | Tuba | ✅ Implemented |
| 10 | Complaint triage (Bangla / English) | 3 | Lamisa | ✅ Implemented |

Feature descriptions, acceptance criteria and test scenarios are in [`docs/FEATURES.md`](docs/FEATURES.md).
The MVC mapping of every component is in [`docs/MVC_MAPPING.md`](docs/MVC_MAPPING.md).
Sprint goals and attainment are tracked in [`docs/SPRINTS.md`](docs/SPRINTS.md).

> Login, registration, logout, password reset and profile management are supporting capabilities
> (Laravel Breeze) and are **not** counted as project features, in line with the course guidelines.

## Technology stack

| Layer | Technology |
|-------|------------|
| Language | PHP 8.2+ (developed and tested on 8.3 and 8.5) |
| Framework | Laravel 12 — Model (Eloquent + service classes), View (Blade), Controller (HTTP controllers + Form Requests + Policies) |
| Frontend | Blade templates, Bootstrap 5.3, Alpine.js, Vite; `qrcode` (client-side QR rendering) |
| Database | PostgreSQL 16/17 (SQLite supported for quick local demos and used in-memory for the automated tests) |
| Auth | Laravel Breeze (bcrypt password hashing, session authentication, rate-limited login) |
| Testing | PHPUnit 11 feature tests (189 tests; each feature adds its own) |
| AI features | Transparent rule/keyword models in PHP (duplicate scoring, Holt forecasting, bilingual triage), with an optional Python FastAPI service (`ml-service/`) that the same features call when `ML_SERVICE_URL` is set |

## Running the project on Windows

### 1. Install the tools (once)

1. **Laravel Herd** — <https://herd.laravel.com/windows> (bundles PHP 8.4/8.5, Composer and nginx).
2. **PostgreSQL** — <https://www.postgresql.org/download/windows/>. Remember the password you set for the
   `postgres` user. Open **pgAdmin** and create a database named `reliefgrid`
   (right-click *Databases → Create → Database*).
3. **Node.js LTS** — <https://nodejs.org/> (only needed if you change CSS/JS; built assets are committed-free but
   produced with `npm run build`).
4. **Git for Windows** — <https://git-scm.com/download/win>.

Open a *new* PowerShell window after installing so the tools are on your PATH, and check:

```powershell
php -v
composer -V
node -v
```

### 2. Get the code and install dependencies

```powershell
git clone https://github.com/TasfinMahmud/reliefgrid.git
cd reliefgrid
composer install
npm install
npm run build
```

### 3. Configure the environment

```powershell
copy .env.example .env
php artisan key:generate
```

Open `.env` and set the database section to your PostgreSQL credentials:

```ini
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=reliefgrid
DB_USERNAME=postgres
DB_PASSWORD=your-postgres-password
```

### 4. Create the schema and demo data

```powershell
php artisan migrate --seed
php artisan storage:link
```

`migrate --seed` creates all tables and loads a demo dataset (6 blocks, 24 households with tokens, an active
and a draft assistance cycle, warehouses with stock, distribution sessions, dispatches, a voucher programme,
grievances, block risk scores, review flags, a demand forecast, partner services, referrals and a day of
complaints to triage – each feature adds its own demo data). To reset everything later: `php artisan migrate:fresh --seed`.

### 5. Run it

```powershell
php artisan serve
```

Open <http://localhost:8000> and log in with one of the demo accounts (password is `password` for all):

| Email | Role | What they can do |
|-------|------|------------------|
| `admin@reliefgrid.test` | Administrator | Everything, including user and role management |
| `coordinator@reliefgrid.test` | Coordinator | Activate cycles, approve transfers and repairs, issue alerts, verify incident closure, manage distribution points, voucher programmes and vendors, review and pay vendor claims, assign grievances, resolve delivery discrepancies, review duplicate / anomaly flags, maintain the partner directory, generate forecasts |
| `field@reliefgrid.test` | Field Officer | Register households (with the look-alike check), issue/reissue tokens, run the distribution counter (online or offline), redeem vouchers at vendors, confirm deliveries, handle grievances, triage complaints, refer people to partner services, record rainfall, submit repair requests, report incidents |
| `warehouse@reliefgrid.test` | Warehouse Officer | Receive and issue stock, request transfers, issue repair materials, plan and send dispatches, manage vehicles, run the distribution counter, generate demand forecasts |
| `assessor@reliefgrid.test` | Shelter Assessor | Assess repair requests, upload geo-tagged verification photos, complete repairs |

Self-registration is open (`/register`) and always creates a Field Officer; an administrator promotes
accounts from *Setup → Users & roles*.

**Grievance escalation (Feature 11)** runs on Laravel's scheduler. Locally, keep it running in a second
terminal with `php artisan schedule:work` (or press *Run escalation check* on the grievance list).

**Offline distribution (Feature 3).** Open *Distribution → Sessions & counter*, open the counter of an open
session and wait for "Offline list ready". Then switch the browser offline (DevTools → Network → Offline):
cards are still verified, handovers are queued on the device and uploaded automatically when you go back
online. Browsers allow the offline service worker only on `localhost`/`127.0.0.1` or HTTPS.

### Running the automated tests

```powershell
php artisan test
```

The tests use an in-memory SQLite database (configured in `phpunit.xml`), so they never touch your
PostgreSQL data.

## How MVC is implemented

* **Models** (`app/Models`) are Eloquent models that own relationships, casts, scopes and small data
  helpers (e.g. `StockBatch::balance()`, `RepairStatus::canTransitionTo()`). Business rules that span several
  models live in **service classes** (`app/Services`, one per feature): `HouseholdService`, `EntitlementPlanner`,
  `StockService`, `ShelterRepairService`, `PreparednessService`, `DistributionService`, `DispatchService`,
  `VoucherService`, `GrievanceService`, `RiskScoringService`. Enums in `app/Enums` define statuses, roles and
  the allowed workflow transitions.
* **Views** (`resources/views`) are Blade templates with Bootstrap 5 markup. They only present data and
  collect input; they contain no business logic beyond `@can` checks for showing/hiding actions.
* **Controllers** (`app/Http/Controllers`) coordinate requests: they authorise through **Policies**
  (`app/Policies`), validate through **Form Requests** (`app/Http/Requests`), call a service or model, and
  return a view or redirect. Route definitions are in `routes/web.php` (application) and `routes/auth.php`
  (Breeze authentication).

See [`docs/MVC_MAPPING.md`](docs/MVC_MAPPING.md) for a table of every model, view and controller per feature.

## Project structure

Each feature is self-contained and plugs into the application through its own files (see
[`CONTRIBUTING.md`](CONTRIBUTING.md)): a routes file, a navigation partial, a dashboard widget and a seeder are
discovered automatically, so team members can develop features in parallel without touching shared files.

```
app/
  Dashboard/        Widget interface + registry; Widgets/<Feature>Widget.php per feature
  Enums/            Role, statuses, hazard types, workflow transition tables
  Http/Controllers/ One controller per resource/workflow (+ Admin/UserController, Auth/*)
  Http/Middleware/  EnsureUserHasRole (route-level roles), EnsureUserIsActive
  Http/Requests/    Form Request validation classes
  Models/           Eloquent models
  Policies/         Authorisation rules per model/workflow step
  Services/         Domain logic for each feature
database/
  migrations/       Schema (PostgreSQL/SQLite compatible)
  seeders/          DatabaseSeeder (core data) + Features/<Feature>Seeder.php per feature
  factories/        Model factories used by tests and seeders
resources/views/
  layouts/nav/      One navigation partial per feature
  dashboard/widgets/ One dashboard panel per feature
  <feature>/        Blade views grouped by feature
routes/
  web.php           Core routes + loader for routes/features/*.php
  features/         One routes file per feature
  schedules/        One scheduler file per feature (loaded by routes/console.php)
  auth.php          Breeze authentication routes
config/             duplicates.php, forecast.php, triage.php, risk.php – the tunable rules of the AI/scoring features; ml.php – optional ML service
ml-service/         Optional Python FastAPI service with the same three models (see its README)
tests/Feature/      Feature tests per workflow (+ Breeze auth tests)
docs/               Feature list (+ docs/features/*.md), MVC mapping, sprint records
```

## Significant third-party packages

| Package | Purpose |
|---------|---------|
| `laravel/breeze` (dev) | Authentication scaffolding: login, registration, password reset, profile |
| `bootstrap` 5.3 + `@popperjs/core` | UI framework for the Blade views |
| `alpinejs` | Lightweight interactivity (bundled by Breeze) |
| `qrcode` (npm) | Renders the opaque token UID as a QR code on the printable token card (client side) |
| `laravel-vite-plugin` / `vite` | Asset bundling |
| `phpunit/phpunit`, `fakerphp/faker` (dev) | Automated tests and factories |

Sprints 2 and 3 add no new PHP or JavaScript packages. The offline counter uses standard browser APIs
(Service Worker, IndexedDB, and BarcodeDetector for camera scanning where the browser supports it). The
optional `ml-service/` uses `fastapi` and `uvicorn` only.

No package implements an assessed feature on the team's behalf: entitlement computation, the append-only
stock ledger, workflow state machines, geo-tag validation, offline replay, claim reconciliation, grievance
escalation, risk scoring, duplicate scoring (Jaro–Winkler), demand forecasting (Holt's method) and complaint
triage are implemented in the application code.

## AI-assisted features (Sprint 3)

Features 4, 6 and 10 are the "AI" features of the proposal. Each is implemented as a **transparent model in
PHP** that explains every suggestion (matching signals and points, forecast drivers, keyword evidence) and
always leaves the decision to a person: a reviewer confirms a duplicate, a warehouse officer reads the
forecast, a field officer confirms the triage. The rules live in `config/duplicates.php`,
`config/forecast.php` and `config/triage.php`.

The same three features can delegate their scoring to the Python FastAPI service in `ml-service/`
(`/duplicates`, `/forecast`, `/triage`). Set `ML_SERVICE_URL=http://127.0.0.1:8100` in `.env` and start
the service (`uvicorn main:app --port 8100` inside `ml-service/`); when it is unreachable the PHP rules take
over, so screens and tests do not depend on it. The service currently mirrors the rule-based models and is
the place where a trained model can be dropped in without touching the Laravel application.

## Notes and known limitations (Sprint 3)

* The offline counter has been tested in Chrome/Edge with the network switched off; it has not yet been
  tried on low-end field tablets.
* Risk scores use rainfall entered by staff (no live weather feed) and a documented rule-based formula
  (`config/risk.php`); demo rainfall and terrain values are sample data.
* Duplicate detection, demand forecasting and complaint triage are rule/keyword models, not trained models:
  they are deliberately explainable and were chosen because no labelled camp data exists. The ML service
  mirrors them; a trained model can replace an endpoint later. Keyword lists cover common Bangla, English
  and romanised Bangla wording and should grow from the reviewers' corrections (the triage inbox shows the
  agreement rate).
* Forecast history imported for the demo (October cycle) has no stock movements behind it; a point that
  distributes every second week shows a sawtooth history that reads as a falling trend.
* Feature 13 (damage severity from photos) and Features 17–20 remain for Sprint 4.
* `composer.json` pins `config.platform.php` to 8.3.0 so dependency resolution stays compatible with PHP 8.3
  environments; the application itself runs on PHP 8.2–8.5.
* Email is logged to `storage/logs/laravel.log` (`MAIL_MAILER=log`); password-reset links appear there in
  development.
