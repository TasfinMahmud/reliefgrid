# Contributing to ReliefGrid

Every feature is developed by one team member and plugs into the application through its **own files**, so
two people can work in parallel without editing the same shared file. Follow this checklist when you add a
feature.

## Where a feature lives

| Concern | Location | Example (Feature 1) |
|---------|----------|---------------------|
| Routes | `routes/features/<feature>.php` — loaded automatically inside the authenticated group of `routes/web.php` | `routes/features/households.php` |
| Sidebar entry | `resources/views/layouts/nav/<feature>.blade.php` — one `<x-side.link icon="…">` or an `<x-side.menu icon="…" label="…">` with `<x-side.link>` items; every file in that folder is shown automatically by `layouts/navigation.blade.php` (in its section, or under "More"); icons are listed in `app/View/Components/Icon.php` | `layouts/nav/households.blade.php` |
| Dashboard | `app/Dashboard/Widgets/<Feature>Widget.php` (cards, quick actions, optional panel) + `resources/views/dashboard/widgets/<feature>.blade.php` — discovered by `App\Dashboard\WidgetRegistry` | `HouseholdWidget` |
| Demo data | `database/seeders/Features/Feature<NN><Name>Seeder.php` — run by `DatabaseSeeder` in file order; must be idempotent (return early if its data exists) | `Feature01HouseholdSeeder` |
| Models / enums | `app/Models`, `app/Enums` | `Household`, `HouseholdStatus` |
| Business rules | `app/Services/<Feature>Service.php` | `HouseholdService` |
| HTTP | `app/Http/Controllers`, `app/Http/Requests/<Feature>/`, `app/Policies` | `HouseholdController`, `HouseholdPolicy` |
| Views | `resources/views/<feature>/` | `resources/views/households/` |
| Migrations | `database/migrations/2026_11_07_000<NN>x_*.php` | `..._000010_create_households_table.php` |
| Scheduled jobs | an artisan command in `app/Console/Commands` (discovered automatically) + `routes/schedules/<feature>.php` with the `Schedule::command(...)` line — loaded automatically by `routes/console.php` | `routes/schedules/review.php` (Feature 4), `routes/schedules/forecasts.php` (Feature 6) |
| Tunable rules | `config/<feature>.php` (weights, thresholds, keyword lists) | `config/duplicates.php`, `config/forecast.php`, `config/triage.php` |
| Colours | never hard-code a brand colour in a view: use Bootstrap classes and the theme variables at the top of `resources/css/app.css` (`--rg-primary`, `--rg-sidebar`, neutrals); green / amber / red stay reserved for status | `.stat-card`, `.btn-rg` |
| Event listeners | `app/Listeners/<Name>.php` with a typed `handle(Event $event)` — discovered automatically by Laravel, so `AppServiceProvider` is never edited | `LogDataAccess` (Feature 19) |
| Public pages | the rare route that must work without a login stays in the feature's routes file with `->withoutMiddleware(['auth', 'active'])`, keyed by an expiring token | `reports.donor` (Feature 20) |
| Tests | `tests/Feature/<Feature>Test.php` | `HouseholdRegistrationTest` |
| Documentation | `docs/features/<NN>-<feature>.md`, linked from `docs/FEATURES.md` | — |

Shared files you **may** touch, but only in your own region: a relation method on an existing model
(e.g. `Block::incidents()`), an extra column on a shared list page, or an `@includeIf` already present in a layout.
If you think a feature needs a change to a core file (`routes/web.php`, `DashboardController`,
`DatabaseSeeder`, layouts), discuss it first so it is done once.

## Rules every feature follows

These came out of the final review of all twenty features; each is enforced by a test.

* **Validation** – every action that takes input has a Form Request in `app/Http/Requests/<Feature>`.
  Its `authorize()` runs the policy check, so a person who may not do something gets "forbidden", not a
  list of validation errors. Rules that would fail on the wrong type start with `bail`.
* **Never a server error for bad input** – `HostileInputTest` calls every route with malformed values;
  a new route is covered automatically.
* **List pages** – filters, search and page number are single short values; `NormaliseQueryString` drops
  anything else. Load what a list needs with the list (`with`, `withSum`, a scope such as
  `ReforestationPlot::withFigures()`), never one query per row.
* **Record codes** – use `HasRecordCode` and a `CODE_FORMAT`; do not pass a code when creating.
* **CSV** – return `Csv::download($rows, $filename)`; never `fputcsv` user text directly.
* **Photos and other files about a person** – store and serve them through `Support\EvidencePhotos`
  (private disk, controller route with a policy check); never the public disk.
* **Dates** – a date that follows from another one is checked against it (a refill after the previous
  refill, a survey after the planting, a response after the complaint).
* **Templates** – every `<select>` and input has a label, an `id` with a `<label for>`, or an
  `aria-label`; every image has alternative text; no `{!! !!}`. Colours for text come from the theme
  variables, which are chosen to keep a contrast of 4.5:1.
* **Public or unauthenticated routes** carry a rate limiter.

## Dependencies between features

Features may *use* each other (Feature 12 issues repair materials through the Feature 5 stock ledger, Feature 9
refers from a Feature 11 grievance, Feature 10 opens Feature 11 grievances) but must not *require* each other to
install. Resolve cross-feature services lazily (`app(StockService::class)` inside
the method that needs it), guard optional links with `class_exists(...)` / `Schema::hasTable(...)` / `Route::has(...)`, keep a foreign key
to another feature's table "soft" (a plain `unsignedBigInteger` column), let a seeder call the other feature's
seeder when it needs its data (`$this->call(Feature11GrievanceSeeder::class)` guarded by `class_exists`), and skip
tests that need the other feature when it is absent (`$this->markTestSkipped(...)`).

AI features (4, 6, 10, 13) keep their model in PHP as an explainable rule set and *may* delegate to the optional
`ml-service/` through `App\Support\MlService::url()` (call `MlService::failed($e)` in the catch); the PHP rules
must stay the fallback so tests never need the service.
The service reads the same point tables and keyword lists from `ml-service/rules.json`: after changing
`config/duplicates.php`, `forecast.php`, `triage.php` or `damage.php` run `php artisan ml:export-rules` and
retrain (`python train.py`), otherwise `MlRulesExportTest` fails. Measure a changed model with
`python evaluate.py` on the development set; `ml-service/data/complaints_test.csv` is for the final check only.

## Git workflow

1. `git clone https://github.com/TasfinMahmud/reliefgrid.git` and make sure `git config user.name` /
   `user.email` match your GitHub account.
2. Work on `main` (small team) or on a branch `feature/<nn>-<name>` and open a pull request.
3. Commit in meaningful steps with messages that say *what changed*: "Implement Feature 5: warehouse and stock
   management", "Add stock ledger tests and demo data" — never "update" or "final".
4. Run `php artisan test` before pushing. Push at least at the end of every sprint, including unfinished work
   (mark it clearly in the commit message).

## Definition of done for a feature

* Models, migrations, service, controllers, policies, views, routes file, sidebar entry, widget, seeder.
* Feature tests covering the normal path, invalid input and boundary cases.
* `docs/features/<NN>-<feature>.md` with purpose, workflow, acceptance criteria and test scenarios.
* The feature row in the README and the MVC mapping table updated.
