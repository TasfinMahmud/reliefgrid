# Sprint records

One-week sprints. Each sprint starts (Saturday) with goals and ends (Friday) with an attainment report.

## Sprint 1 — 7 Nov 2026 → 13 Nov 2026

### Goals (set at sprint start)

1. Project skeleton: Laravel 12, Breeze authentication (login/register/logout/password reset/profile),
   Bootstrap 5 UI, PostgreSQL schema, role model (Admin, Coordinator, Field Officer, Warehouse Officer,
   Shelter Assessor) with Policies.
2. Feature 1 — Household registration and token issuance: register/update/deactivate, consent capture,
   opaque QR token card, lost-token reissue with history.
3. Feature 2 — Assistance cycle and entitlement planning: cycles, size-band rules, preview, approval that
   locks rules and materialises entitlements.
4. Feature 5 — Warehouse and stock management: batch receipts with expiry, issues, approved transfers,
   append-only ledger, reconciliation and expiry reports.
5. Feature 12 — Shelter repair workflow: assessment → approval → material issuance (ledger-linked) →
   completion blocked until a geo-tagged verification photo exists.
6. Feature 14 — Preparedness and incident response: block-level hazard alerts, evacuation site
   capacity/occupancy, incident lifecycle to verified closure.
7. Automated feature tests for every workflow (normal, invalid and boundary cases); README with setup.

### Attainment

| Goal | Status | Evidence |
|------|--------|----------|
| Skeleton, auth, roles | Done (Tasfin) | `app/Enums/Role.php`, `app/Policies`, Breeze tests |
| Feature 1 | Done (Tasfin) | `HouseholdRegistrationTest` |
| Feature 2 | Done (Tasfin) | `AssistanceCycleTest` |
| Feature 5 | Done (Raihan) | `StockLedgerTest`, `routes/features/warehouse.php` |
| Feature 12 | Done (Tuba) | `ShelterRepairTest`, `routes/features/shelter.php` |
| Feature 14 | Done (Lamisa) | `PreparednessTest`, `routes/features/preparedness.php` |
| Tests & docs | Done | `php artisan test`: 86 passed at the end of Sprint 1; `README.md`, `docs/`, `CONTRIBUTING.md` |

Blockers / lessons: PHP 8.5 resolves some Symfony packages to versions requiring PHP 8.4+, so
`config.platform.php` is pinned to 8.3.0 in `composer.json` to keep the dependency set portable.
`php artisan serve` failed on one Windows machine (Herd/PHP 8.5 curl module), so the README also documents
`php -S 127.0.0.1:8000 -t public`.

## Sprint 2 — 22 Nov 2026 → 1 Dec 2026

### Goals (set at sprint start)

1. Feature 3 — Distribution session and queue management (Tasfin): open a session, scan tokens, verify the
   entitlement, record issuance and exceptions, and keep working offline with queued writes that replay
   without double-issuing.
2. Feature 7 — Last-mile dispatch and delivery confirmation (Raihan): plan a dispatch, assign a vehicle,
   manifest, en-route tracking, receipt with automatic discrepancy records.
3. Feature 16 — Cash and voucher assistance (Raihan): vouchers for entitled households, redemption at
   registered vendors by scan, vendor claims settled in reconciled batches with discrepancies reviewed.
4. Feature 11 — Grievance resolution and accountability loop (Tuba): assignment, timestamped actions,
   automatic escalation on deadline breach, closure only with a response delivered to the complainant.
5. Feature 15 — Risk scoring by block (Lamisa): flood and landslide tier from rainfall, terrain and incident
   history, with the drivers of every score, used to prioritise pre-positioning and repairs.
6. Tests and demo data for every feature; menu that scales to the full feature list.

### Attainment

| Goal | Status | Evidence |
|------|--------|----------|
| Feature 3 (Tasfin) | Done, pushed 30 Nov | `DistributionSessionTest` (12 tests), `public/js/distribution-counter.js`, `public/distribution-sw.js` |
| Feature 7 (Raihan) | Done, pushed 1 Dec | `DispatchTest` (11 tests) |
| Feature 16 (Raihan) | Done, pushed 1 Dec | `VoucherAssistanceTest` (9 tests) |
| Feature 11 (Tuba) | Done, pushed 30 Nov | `GrievanceTest` (11 tests), `grievances:escalate` on the scheduler |
| Feature 15 (Lamisa) | Done, merged 1 Dec through pull request #1 (branch `lamisa-feature-15`) | `RiskScoringTest` (9 tests), `config/risk.php` |
| Tests, demo data, docs | Done | `php artisan test`: 138 passed; `docs/features/*.md` |

Not completed / limitations: the offline counter was tested in desktop browsers only, not on field tablets;
risk scoring uses manually entered rainfall and sample terrain data.

Blockers / lessons: no public rainfall or terrain dataset exists for the demo blocks, so the risk score is a
transparent rule-based formula that can later be calibrated or replaced by a model. Offline replay needed an
idempotency key per write (UUID) plus row locking, otherwise two devices could issue to the same household.
The top menu was changed to wrap onto a second line because ten feature menus no longer fit on a laptop screen.

## Sprint 3 — 6 Dec 2026 → 15 Dec 2026

### Goals (set at sprint start)

1. Feature 4 — Duplicate and anomaly detection (Tasfin): score every pair of households on phone, name
   similarity, shelter, block, age and size; flag implausible records; a reviewer confirms (deactivating
   the duplicate through Feature 1) or dismisses; a look-alike check at the registration desk.
2. Feature 6 — Demand forecasting per distribution point (Raihan): weekly handover history smoothed with
   Holt's method, the entitlements still to collect as a floor, hazard-alert uplift, compared with the
   usable stock of the point's warehouse to list what to pre-position.
3. Feature 8 — Partner service mapping (Tuba): partner organisations and their services with block
   coverage, capacity and referral requirement; a service directory and a coverage map with gaps.
4. Feature 9 — Referral management (Tuba): refer a person to a partner service with consent, a feedback
   deadline by urgency, the partner's reply, service delivery and outcome; overdue referrals flagged;
   protection referrals confidential; one-click referral from a grievance.
5. Feature 10 — Complaint triage (Lamisa): Bangla/English/romanised complaints classified by a transparent
   keyword model (category, urgency, restriction, block, repeats), confirmed or corrected by a reviewer and
   turned into Feature 11 grievances; suggestion accuracy measured.
6. One optional Python FastAPI service for the three AI features, with the PHP rules as fallback; tests and
   demo data for every feature; README, feature pages, MVC mapping and this record updated.

### Attainment

| Goal | Status | Evidence |
|------|--------|----------|
| Feature 4 (Tasfin) | Done | `DuplicateDetectionTest` (12 tests), `config/duplicates.php`, `households:scan-duplicates` on the scheduler |
| Feature 6 (Raihan) | Done | `DemandForecastTest` (10 tests), `config/forecast.php`, `forecast:generate` on the scheduler |
| Feature 8 (Tuba) | Done | `PartnerServiceTest` (8 tests), coverage map |
| Feature 9 (Tuba) | Done | `ReferralTest` (10 tests), *Refer to partner* on grievances |
| Feature 10 (Lamisa) | Done | `ComplaintTriageTest` (11 tests), `config/triage.php` with Bangla, English and romanised keyword lists |
| ML service, tests, docs | Done | `ml-service/` (FastAPI, `/duplicates`, `/forecast`, `/triage`), `config/ml.php`; `php artisan test`: 189 passed; `docs/features/{04,06,08,09,10}-*.md` |

Not completed / limitations: the three AI features ship as explainable rule/keyword models mirrored by the
FastAPI service, not as trained models – there is no labelled camp data to train on, and reviewers' corrections
are now being collected (the triage inbox reports the agreement rate) so a model can be fitted later. The
forecast's demo history was imported without stock movements. Feature 13 (damage severity from photos) was
moved to Sprint 4 because it needs an image model the team has not selected yet.

Blockers / lessons: features that need a scheduled job used to edit `routes/console.php`, which two kits
could not do at the same time; the scheduler now loads `routes/schedules/<feature>.php`, so every feature
owns its schedule file. Bangla keyword matching needed two fixes – vowel signs are combining marks, so the
text normaliser keeps `\p{M}`, and keywords match only at the start of a word so that ধন্যবাদ is not read as
বাদ (excluded). Eloquent collections override `only()` by primary key, which silently broke a seeder until
`whereIn('code', …)` was used instead.

### Planned for Sprint 4 (draft)

* Feature 13 — damage severity from shelter photos (ML service endpoint + review screen on Feature 12).
* Features 17–20 — clean fuel distribution, reforestation tracking, data-access review and the coordination /
  donor dashboards with export.
