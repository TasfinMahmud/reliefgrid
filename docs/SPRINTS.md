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

### Planned for Sprint 3 (draft)

* Python FastAPI ML service and the AI features: Feature 4 (duplicate detection), Feature 10 (complaint
  triage – feeds the Feature 11 grievance queue), Feature 13 (damage severity from photos), Feature 6
  (demand forecasting per distribution point, using Feature 3 history).
