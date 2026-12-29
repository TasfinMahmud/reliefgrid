# ReliefGrid — Humanitarian Aid Distribution and Settlement Resilience Platform

CSE470 Software Engineering project. ReliefGrid helps humanitarian teams working in displacement
settlements register households, plan and distribute assistance (in kind and through vouchers), manage
warehouse stock and last-mile deliveries, run shelter repairs, handle grievances, and coordinate
preparedness, risk scoring and incident response at the level of settlement **blocks**.

The application is built with **Laravel 12 (MVC)**, **Blade + Bootstrap 5** views (bundled with Vite),
**PostgreSQL**, and **Laravel Breeze** for session-based authentication.

## Scope so far

All twenty approved features are implemented, on top of the supporting infrastructure (authentication,
roles, reference data):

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
| 13 | Damage severity grading from photos | 4 | Tuba | ✅ Implemented |
| 17 | Clean fuel (LPG) distribution tracking | 4 | Raihan | ✅ Implemented |
| 18 | Reforestation tracking | 4 | Lamisa | ✅ Implemented |
| 19 | Data-access review (privacy audit) | 4 | Tasfin | ✅ Implemented |
| 20 | Coordination and donor dashboards with export | 4 | Lamisa | ✅ Implemented |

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
| Testing | PHPUnit 11 feature tests (257 tests; each feature adds its own, plus cross-feature guards); pytest for the ML service (16 tests) |
| AI features | Transparent rule/keyword models in PHP (duplicate scoring, Holt forecasting, bilingual triage, damage grading), and an optional Python FastAPI service (`ml-service/`, scikit-learn and statsmodels) with trained models that the same features call when `ML_SERVICE_URL` is set |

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
```

`migrate --seed` creates all tables and loads a demo dataset (6 blocks, 24 households with tokens, an active
and a draft assistance cycle, warehouses with stock, distribution sessions, dispatches, a voucher programme,
grievances, block risk scores, review flags, a demand forecast, partner services, referrals, a day of
complaints to triage, graded shelter damage with photos, LPG enrolments, reforestation plots, a week of
access-log rows and two donor links – each feature adds its own demo data). To reset everything later:
`php artisan migrate:fresh --seed`. Uploaded repair and damage photos are kept on the private disk
(`storage/app/private`) and shown only to signed-in staff, so no `storage:link` is needed.

### 5. Run it

```powershell
php artisan serve
```

Open <http://localhost:8000> and log in with one of the demo accounts (password is `password` for all):

| Email | Role | What they can do |
|-------|------|------------------|
| `admin@reliefgrid.test` | Administrator | Everything, including user and role management |
| `coordinator@reliefgrid.test` | Coordinator | Activate cycles, approve transfers and repairs, issue alerts, verify incident closure, manage distribution points, voucher programmes and vendors, review and pay vendor claims, assign grievances, resolve delivery discrepancies, review duplicate / anomaly flags, maintain the partner directory, generate forecasts, suspend / exit LPG enrolments, close reforestation plots, review data-access flags, create donor links |
| `field@reliefgrid.test` | Field Officer | Register households (with the look-alike check), issue/reissue tokens, run the distribution counter (online or offline), redeem vouchers at vendors, confirm deliveries, handle grievances, triage complaints, refer people to partner services, record rainfall, submit repair requests, grade shelter damage, report incidents, enrol households for LPG and run refills, register plots and record plantings and surveys |
| `warehouse@reliefgrid.test` | Warehouse Officer | Receive and issue stock, request transfers, issue repair materials, plan and send dispatches, manage vehicles, run the distribution counter, generate demand forecasts, hand over LPG cylinders |
| `assessor@reliefgrid.test` | Shelter Assessor | Assess repair requests, upload geo-tagged verification photos, grade damage from photos, complete repairs |

Self-registration is open (`/register`) and always creates a Field Officer; an administrator promotes
accounts from *Setup → Users & roles*.

**Scheduled jobs** (grievance escalation, the nightly duplicate scan, forecast refresh, risk recompute and
the daily data-access review) run on Laravel's scheduler. Locally, keep it running in a second terminal
with `php artisan schedule:work`; each has a *Run now* button on its page as well.

**ML service (optional, Features 4, 6, 10 and 13).** Double-click `ml-service\START-ML-SERVICE.cmd` and leave
its window open: the four AI features then ask the trained models first (see *AI-assisted features* below).
Run `php artisan migrate:fresh --seed` while it is running to have the demo data scored by the models. Close
the window and the application uses its own rules again.

**Donor links (Feature 20).** *Reports → Create donor link* produces a public URL
(`/reports/donor/<token>`) that opens the aggregated report without a login until it expires or is revoked;
the demo seeds one live link, shown on the Reports page.

**Data-access log (Feature 19).** Every page that opens a household, case or referral is logged; *Privacy →
My data access* shows your own trail and managers review flagged patterns under *Privacy → Access review*.

**Offline distribution (Feature 3).** Open *Distribution → Sessions & counter*, open the counter of an open
session and wait for "Offline list ready". Then switch the browser offline (DevTools → Network → Offline):
cards are still verified, handovers are queued on the device and uploaded automatically when you go back
online. Browsers allow the offline service worker only on `localhost`/`127.0.0.1` or HTTPS.

### Running the automated tests

```powershell
php artisan test
```

The tests use an in-memory SQLite database (configured in `phpunit.xml`), so they never touch your
PostgreSQL data. They never call the ML service either: `phpunit.xml` clears its address and the tests that
cover the link fake its answers. The service has its own tests (`python -m pytest` inside `ml-service/`).

## How MVC is implemented

* **Models** (`app/Models`) are Eloquent models that own relationships, casts, scopes and small data
  helpers (e.g. `StockBatch::balance()`, `RepairStatus::canTransitionTo()`). Business rules that span several
  models live in **service classes** (`app/Services`, one per feature): `HouseholdService`, `EntitlementPlanner`,
  `StockService`, `ShelterRepairService`, `PreparednessService`, `DistributionService`, `DispatchService`,
  `VoucherService`, `GrievanceService`, `RiskScoringService`, `DuplicateDetectionService`,
  `DemandForecastService`, `PartnerDirectoryService`, `ReferralService`, `ComplaintTriageService`,
  `DamageGradingService`, `FuelService`, `ReforestationService`, `AccessReviewService`, `ReportingService`.
  Enums in `app/Enums` define statuses, roles and the allowed workflow transitions.
* **Views** (`resources/views`) are Blade templates with Bootstrap 5 markup. They only present data and
  collect input; they contain no business logic beyond `@can` checks for showing/hiding actions.
* **Controllers** (`app/Http/Controllers`) coordinate requests: they authorise through **Policies**
  (`app/Policies`), validate through **Form Requests** (`app/Http/Requests/<Feature>`, one class per action,
  which also checks the policy before any rule runs), call a service or model, and return a view or redirect. Route definitions are in `routes/web.php` (application) and `routes/auth.php`
  (Breeze authentication).

See [`docs/MVC_MAPPING.md`](docs/MVC_MAPPING.md) for a table of every model, view and controller per feature.

## Project structure

Each feature is self-contained and plugs into the application through its own files (see
[`CONTRIBUTING.md`](CONTRIBUTING.md)): a routes file, a sidebar entry, a dashboard widget and a seeder are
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
  layouts/nav/      One sidebar entry per feature (built from <x-side.menu> / <x-side.link>)
  dashboard/widgets/ One dashboard panel per feature
  <feature>/        Blade views grouped by feature
routes/
  web.php           Core routes + loader for routes/features/*.php
  features/         One routes file per feature
  schedules/        One scheduler file per feature (loaded by routes/console.php)
  auth.php          Breeze authentication routes
config/             duplicates.php, forecast.php, triage.php, risk.php, damage.php, fuel.php, reforestation.php,
                    access.php, reporting.php – the tunable rules of each feature; ml.php – optional ML service
app/Listeners/      LogDataAccess – request listener of Feature 19 (discovered automatically)
ml-service/         Optional Python FastAPI service with the four models (see its README)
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

Sprints 2 to 4 add no new PHP or JavaScript packages; the sidebar icons are inline SVGs from Bootstrap Icons
(MIT) in `app/View/Components/Icon.php`. The offline counter uses standard browser APIs (Service Worker,
IndexedDB, and BarcodeDetector for camera scanning where the browser supports it); damage photos are read
with PHP's bundled GD extension. The optional `ml-service/` uses `fastapi`, `uvicorn`, `scikit-learn`,
`statsmodels`, `joblib`, `numpy` and `pillow` (Python 3.10 or newer).

No package implements an assessed feature on the team's behalf: entitlement computation, the append-only
stock ledger, workflow state machines, geo-tag validation, offline replay, claim reconciliation, grievance
escalation, risk scoring, duplicate scoring (Jaro–Winkler), demand forecasting (Holt's method), complaint
triage, damage grading, the LPG refill rules, survival tracking, access-pattern rules and the cross-feature
reporting are implemented in the application code. In the optional ML service, scikit-learn and statsmodels
fit the models; the training data, feature engineering, method selection, evaluation, explanations and
fallbacks are the team's code.

## AI-assisted features (Sprints 3 and 4)

Features 4, 6, 10 and 13 are the "AI" features of the proposal. Each is implemented as a **transparent model
in PHP** that explains every suggestion (matching signals and points, forecast drivers, keyword evidence,
damage drivers) and always leaves the decision to a person: a reviewer confirms a duplicate, a warehouse
officer reads the forecast, a field officer confirms the triage, an assessor finalises the damage grade. The
rules live in `config/duplicates.php`, `config/forecast.php`, `config/triage.php` and `config/damage.php`.

The same four features can delegate their scoring to the Python FastAPI service in `ml-service/`
(`/duplicates`, `/forecast`, `/triage`, `/damage`). On Windows, double-click
`ml-service\START-ML-SERVICE.cmd`: it installs what the service needs on the first run, starts it on port
8100 and puts `ML_SERVICE_URL=http://127.0.0.1:8100` into `.env`. When the service is unreachable the PHP
rules take over (and the application does not try it again for a minute, `App\Support\MlService`), so
screens and tests do not depend on it, and each page says which of the two produced the result. The service serves **trained models** with the same explainable rules as a second fallback:

| Feature | Model in the service | Measured against the fixed rules, on data the model has not seen |
|---------|----------------------|-------------------------------------------------------------------|
| 4 – Duplicates | logistic regression on the comparison of two profiles, score calibrated to the threshold of 55 | finds 96% of the duplicates in simulated registers at 94% precision (rules: 74% at 95%) |
| 6 – Forecast | six methods tested on each series' recent weeks, the two best averaged (statsmodels) | error 11.3% of actual demand on generated series (rule: 16.6%) |
| 10 – Triage | TF-IDF + logistic regression over Bangla, English and Bangla typed in Latin letters | 78% of 115 test complaints in the right category (keywords: 44%); 83% of protection cases restricted (23%) |
| 13 – Damage | gradient-boosted regressor from picture statistics, moves the checklist score by at most ±15 | stand-in trained on drawn photos; no field result to report |

How these were measured, and their limits, is in [`ml-service/MODEL_CARD.md`](ml-service/MODEL_CARD.md), which
`python evaluate.py` regenerates. `python train.py` rebuilds the models (they are committed in
`ml-service/models/`) and `python -m pytest` runs the service's 16 tests; see
[`ml-service/README.md`](ml-service/README.md). `php artisan ml:export-rules` keeps the service's copy of the
point tables and keyword lists in step with `config/*.php`.

## Public demo (optional)

The repository can run as a public demo in **one container** on a free host that builds from the
`Dockerfile` (for example Render): the container holds the application, its built CSS and JavaScript and a
SQLite database, and `docker/start.sh` rebuilds the demo data every time it starts. The demo therefore
cleans itself – whatever visitors change or upload is gone at the next start – and needs no database
server and no secret.

1. On the host: new *Web Service* from this GitHub repository, runtime *Docker*, free instance. No setting
   is required; set `APP_URL` to the public address once you have a domain.
2. Domain: add it in the host's dashboard and create the DNS records it shows at your registrar.

Anyone can log in with the demo accounts above, so it is for demonstration only – no real data. The ML
service is not part of the demo (the features use their built-in rules), and the container runs PHP's own
server (`php artisan serve`), which is fine for a class demo and not meant for production traffic.

## Quality checks (all twenty features)

The whole application was put through the same checks before the final submission, and each is now a test
or a rule in `CONTRIBUTING.md`:

| Check | Result |
|-------|--------|
| Malformed input on every route (`HostileInputTest`: arrays for text, text for numbers and dates, out-of-range numbers, control characters) | no server error on any of the routes, signed in or not |
| Database queries per page (130 pages measured with the demo data) | no page repeats a query per row; a list or report costs the same number of queries whatever the number of plots and blocks (`QualityGuardsTest`) |
| Accessibility (axe-core, WCAG 2 A and AA, 123 pages) and phone width (390 px) | no violation, no sideways overflow |
| Input validation | every write action has its own Form Request class that authorises first (106 classes) |
| Exports | every CSV goes through `App\Support\Csv`, which neutralises spreadsheet formulas |
| Personal photos | repair and damage photos are on the private disk and served by a controller after the policy check |
| Audit trail | the data-access log cannot be deleted with an account; accounts are closed, not removed; a failure to log is reported |
| Record codes | derived from the row's own id inside the insert (`HasRecordCode`), so two simultaneous saves cannot collide |
| Public pages | donor links, registration and password reset are rate-limited; donor pages hide counts below 5 for complaints and referrals |

## Notes and known limitations (Sprint 4)

* The offline counter has been tested in Chrome/Edge with the network switched off; it has not yet been
  tried on low-end field tablets.
* Risk scores use rainfall entered by staff (no live weather feed) and a documented rule-based formula
  (`config/risk.php`); demo rainfall and terrain values are sample data.
* No labelled data from a real settlement exists. The ML service's models are trained on complaints the team
  wrote in three ways of writing (362 for training, 115 for development and 115 kept back as a test set),
  on simulated registers, generated demand series and drawn shelter photos. The results in
  `ml-service/MODEL_CARD.md` show a working, measured pipeline that beats the fixed rules on that kind of
  data; they are not accuracy in the field, and the photo model is a stand-in. Reviewers' corrections (the
  triage inbox shows the agreement rate) and graded field photos should be added to the training data. The
  in-app PHP rules stay explainable and are used whenever the service is off.
* The demo photos of Feature 13 are drawn by the seeder (open sky, mud, debris) so the photo model has
  something to read; they are placeholders, not photographs.
* Forecast history imported for the demo (October cycle) has no stock movements behind it; a point that
  distributes every second week shows a sawtooth history that the PHP rule reads as a falling trend (the ML
  service recognises the two-week cycle).
* Damage grading (Feature 13) reads EXIF position and picture statistics with GD; the ML service's photo
  model only adjusts the checklist score, bounded to ±15 points and shown as its own driver.
* The access log (Feature 19) covers the record pages listed in `config/access.php`; list pages and search
  results are not logged. Log rows are kept 180 days. "Close account" on the profile page switches the
  account off; the person's row, their records and their access trail stay.
* Donor links (Feature 20) are public to anyone holding the URL until they expire or are revoked; they show
  aggregated figures only, counts below 5 for complaints, protection cases and referrals appear as "fewer
  than 5", and the pages allow 30 requests a minute per visitor (`config/reporting.php`).
* Static analysis (PHPStan/Larastan) and a line-coverage figure are not part of the project.
* `composer.json` pins `config.platform.php` to 8.3.0 so dependency resolution stays compatible with PHP 8.3
  environments; the application itself runs on PHP 8.2–8.5.
* Email is logged to `storage/logs/laravel.log` (`MAIL_MAILER=log`); password-reset links appear there in
  development.
