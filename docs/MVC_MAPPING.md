# MVC mapping

Laravel implements MVC as follows in ReliefGrid:

* **Model** — Eloquent models in `app/Models` (data, relationships, casts, scopes, small data helpers) plus
  domain **services** in `app/Services` that hold multi-model business rules, and **enums** in `app/Enums`
  that define statuses and legal transitions. Models never render output and never read the HTTP request.
* **View** — Blade templates in `resources/views`. They display data passed by controllers and collect input.
  The only logic they contain is presentation logic (`@can` to hide actions, formatting).
* **Controller** — classes in `app/Http/Controllers`. Each action: authorises (Policy), validates
  (a Form Request class in `Http/Requests/<Feature>`, which checks the policy before its rules), delegates to a service/model, and returns a view or redirect with a flash
  message. Middleware (`auth`, `active`, `role:`) runs before controllers. Routes are declared per feature in
  `routes/features/*.php` and loaded by `routes/web.php`.

## Shared infrastructure

| Concern | Model | View | Controller / HTTP |
|---------|-------|------|-------------------|
| Authentication | `User` | `auth/*`, `profile/*`, `layouts/guest` | `Auth/*Controller`, `ProfileController`, `LoginRequest`, `ProfileUpdateRequest` |
| Roles & access | `Enums\Role`, `User::hasRole()` | `layouts/navigation` (role-aware menu) | `Middleware\EnsureUserHasRole`, `Middleware\EnsureUserIsActive`, all `Policies\*` |
| User admin | `User` | `admin/users/*` | `Admin\UserController`, `UserPolicy` |
| Blocks | `Block` | `blocks/*` | `BlockController`, `BlockPolicy` |
| Items | `Item` | `items/*` | `ItemController`, `ItemPolicy` |
| Dashboard | `Dashboard\Widget`, `Dashboard\WidgetRegistry` (+ one `Dashboard\Widgets\*Widget` per feature) | `dashboard`, `dashboard/widgets/*` | `DashboardController` |
| Layout & components | — | `layouts/app` (shell), `layouts/navigation` (sidebar sections), `layouts/topbar`, `layouts/nav/*` (one sidebar entry per feature), `components/{flash,badge,input-error,confirm-form,modal-form}`, `components/side/{menu,link,divider}` | `View\Components\AppLayout`, `GuestLayout`, `Icon` (inline SVG icons) |
| Cross-feature support | `Models\Concerns\HasRecordCode` (record codes from the row id), `Support\Csv` (safe CSV downloads), `Support\EvidencePhotos` (private photo storage) | — | `Middleware\NormaliseQueryString` (malformed list filters are dropped), rate limiters `donor-report` and `account` in `AppServiceProvider` |
| ML service link (Features 4, 6, 10, 13) | `config/ml.php`, `Support\MlService` (address of the service, paused for a minute after a failed connection); each feature's service class calls the optional `ml-service/` (FastAPI, trained models) and falls back to its PHP rules; `ml-service/rules.json` is exported from `config/*.php` | the feature pages name the method that produced a result ("scored by the ML service", "Forecast model" driver, "ML service", "checklist + photo model") | `Console\Commands\ExportMlRules` (`ml:export-rules`, `--check`) |

## Feature 1 — Household registration and token issuance

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Household`, `Token` (table `household_tokens`), `HouseholdEvent`; `Enums\HouseholdStatus`, `Enums\TokenStatus`; **`Services\HouseholdService`** (register, update, deactivate, reactivate, issue/reissue/revoke token, event log) | `households/{index,create,edit,show,_form}`, `tokens/card` | `HouseholdController`, `TokenController`; `Household\StoreHouseholdRequest`, `Household\UpdateHouseholdRequest`; `HouseholdPolicy` |

## Feature 2 — Assistance cycle and entitlement planning

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `AssistanceCycle`, `EntitlementRule` (formula), `Entitlement`; `Enums\CycleStatus`; **`Services\EntitlementPlanner`** (compute, preview, overlap check, activate/lock, close) | `cycles/{index,form,show,_rule_fields,preview}` | `AssistanceCycleController`, `EntitlementRuleController`; `Assistance\CycleRequest`, `Assistance\EntitlementRuleRequest`; `AssistanceCyclePolicy` |

## Feature 3 — Distribution session and queue management

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `DistributionPoint`, `DistributionSession`, `DistributionIssuance` (+ `DistributionIssuanceLine`), `DistributionException`; `Enums\DistributionSessionStatus`, `Enums\DistributionExceptionType`; **`Services\DistributionService`** (open/close, verify, idempotent issue with FEFO ledger issues, offline sync, exceptions, manifest, summary) | `distribution/points/{index,form}`, `distribution/sessions/{index,create,show,counter}`; client side `public/js/distribution-counter.js` (IndexedDB queue) and `public/distribution-sw.js` (service worker) | `DistributionPointController`, `DistributionSessionController`, `DistributionCounterController` (JSON: manifest, verify, issue, sync, exception); `DistributionSessionPolicy`, `DistributionPointPolicy` |

## Feature 4 — Duplicate and anomaly detection

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `ReviewFlag` (duplicate pair or anomaly with signals, fingerprint, review decision); `Enums\ReviewFlagType`, `Enums\ReviewFlagStatus`; **`Services\DuplicateDetectionService`** (profiles, Jaro–Winkler name similarity, pair scoring, blocking, anomaly rules, scan/upsert/clear, confirm/dismiss, ML hook); weights in `config/duplicates.php` | `review/{index,show,check}`, `review/partials/household-panel` (on `households/show`) | `ReviewFlagController`; `ReviewFlagPolicy`; console command `ScanHouseholdDuplicates` (`households:scan-duplicates`, nightly via `routes/schedules/review.php`) |

## Feature 5 — Warehouse and stock management

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Warehouse`, `StockBatch`, `StockMovement` (append-only ledger), `StockTransfer`; `Enums\MovementType`, `Enums\TransferStatus`; **`Services\StockService`** (receive, issue, transfers, derived balances, reconciliation, expiry) | `warehouses/{index,form,show,reconcile}`, `stock/{receive,issue,ledger,batch,expiry}`, `stock/transfers/{index,create,show}` | `WarehouseController`, `StockController`, `StockTransferController`; `Stock\ReceiveStockRequest`, `Stock\IssueStockRequest`, `Stock\TransferRequest`; `WarehousePolicy`, `StockTransferPolicy` |

## Feature 6 — Demand forecasting per distribution point

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `DemandForecastRun`, `DemandForecastLine` (history, level, trend, planned, uplift, stock, shortfall, drivers); **`Services\DemandForecastService`** (weekly history, catchment, planned entitlements, alert uplift, Holt smoothing, stock comparison, ML hook); parameters in `config/forecast.php` | `forecasts/{index,point}` | `DemandForecastController`; `DemandForecastRunPolicy`; console command `GenerateDemandForecast` (`forecast:generate`, weekly via `routes/schedules/forecasts.php`) |

## Feature 7 — Last-mile dispatch and delivery confirmation

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Vehicle`, `Dispatch`, `DispatchLine`, `DispatchEvent`, `DispatchDiscrepancy`; `Enums\DispatchStatus`, `Enums\DiscrepancyStatus`; **`Services\DispatchService`** (plan, free-stock check, vehicle/capacity rules, departure through the stock ledger, tracking, receipt with automatic discrepancies) | `dispatches/{index,create,show,manifest,discrepancies}`, `dispatches/vehicles/{index,form}` | `DispatchController`, `VehicleController`, `DispatchDiscrepancyController`; `DispatchPolicy`, `VehiclePolicy`, `DispatchDiscrepancyPolicy` |

## Feature 8 — Partner service mapping

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Partner`, `PartnerService` (+ `block_partner_service` pivot); `Enums\ServiceCategory`, `Enums\ServiceStatus`; **`Services\PartnerDirectoryService`** (partner/service maintenance, active scope, coverage matrix, gaps, reachable services) | `partners/partners/{index,form,show}`, `partners/services/{index,map,show,form}` | `PartnerController`, `PartnerServiceController`; `PartnerPolicy`, `PartnerServicePolicy` |

## Feature 9 — Referral management

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Referral`, `ReferralEvent`; `Enums\ReferralStatus`, `Enums\ReferralUrgency`; **`Services\ReferralService`** (consent, feedback deadline, accept/decline/start/complete/close, capacity) | `referrals/{index,create,show}` (+ *Refer to partner* on `grievances/show`) | `ReferralController`; `ReferralPolicy` |

## Feature 10 — Complaint triage

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `ComplaintIntake` (raw text, suggestion, decision, grievance link); `Enums\IntakeStatus`; **`Services\ComplaintTriageService`** (language detection, keyword scoring, urgency, sensitivity, block and repeat detection, batch parsing, review/convert/dismiss, accuracy, ML hook); lexicon in `config/triage.php` | `triage/{index,create,show}` | `ComplaintIntakeController`; `ComplaintIntakePolicy` |

## Feature 11 — Grievance resolution and accountability loop

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Grievance`, `GrievanceAction` (append-only trail); `Enums\GrievanceStatus`, `Enums\GrievanceUrgency` (deadlines), `Enums\GrievanceCategory`; **`Services\GrievanceService`** (receive, assign, actions, response, close, reopen, automatic escalation) | `grievances/{index,create,show}` | `GrievanceController`; `GrievancePolicy`; console command `EscalateOverdueGrievances` (`grievances:escalate`, scheduled in `routes/console.php`) |

## Feature 12 — Shelter repair workflow

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `ShelterRepairRequest`, `ShelterRepairMaterial`, `ShelterVerificationPhoto`, `ShelterRepairEvent`; `Enums\RepairStatus` (transition table); **`Services\ShelterRepairService`** | `repairs/{index,create,show}` | `ShelterRepairController`; `Shelter\*Request` form requests; `ShelterRepairRequestPolicy` |

## Feature 13 — Damage severity grading from photos

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `DamageAssessment` (checklist, score, grade, drivers, method, photo adjustment), `DamagePhoto` (EXIF position, picture features); `Enums\DamageGrade`; **`Services\DamageGradingService`** (checklist scoring, photo features, optional ML `/damage` adjustment within bounds, create/update/add photos/regrade/finalise, Feature 12 severity hand-off, per-block overview); points and grades in `config/damage.php` | `damage/{index,create,show}`, `damage/partials/checklist`; links from `repairs/show` | `DamageAssessmentController`; `DamageAssessmentPolicy` |

## Feature 14 — Preparedness and incident response

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `HazardAlert`, `EvacuationSite`, `EvacuationOccupancyLog`, `Incident`, `IncidentUpdate`; `Enums\HazardType`, `Enums\AlertSeverity`, `Enums\AlertStatus`, `Enums\IncidentStatus`; **`Services\PreparednessService`** | `alerts/{index,create,show}`, `sites/{index,form,show}`, `incidents/{index,create,show}` | `HazardAlertController`, `EvacuationSiteController`, `IncidentController`; `HazardAlertPolicy`, `EvacuationSitePolicy`, `IncidentPolicy` |

## Feature 15 — Risk scoring by block

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `BlockRiskProfile` (terrain), `RainfallReading`, `BlockRiskScore` (history with drivers); `Enums\RiskTier`; **`Services\RiskScoringService`** (inputs, explainable score, tiers, pre-positioning order, repair queue); weights in `config/risk.php` | `risk/{index,show,rainfall,priorities}` | `RiskController`; `BlockRiskScorePolicy`; console command `RecomputeBlockRisk` (`risk:recompute`) |

## Feature 16 — Cash and voucher assistance

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `Vendor`, `VoucherProgramme`, `Voucher`, `VoucherRedemption`, `VendorClaim`; `Enums\VoucherProgrammeStatus`, `Enums\VoucherStatus`, `Enums\ClaimStatus`; **`Services\VoucherService`** (value rule, issuance, verification, partial redemption, claim batching and reconciliation, review, settlement) | `vouchers/{redeem,show}`, `vouchers/programmes/{index,create,show,print}`, `vouchers/claims/{index,create,show}`, `vouchers/vendors/{index,form}` | `VoucherProgrammeController`, `VoucherController`, `VendorClaimController`, `VendorController`; `VoucherProgrammePolicy`, `VoucherPolicy`, `VendorClaimPolicy`, `VendorPolicy` |

## Feature 17 — Clean fuel (LPG) distribution tracking

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `FuelEnrolment` (interval, refill rhythm, safety check, status), `FuelDistribution` (starter kit, refill, exchange, return); `Enums\FuelEnrolmentStatus`; **`Services\FuelService`** (interval bands, enrol with ledger issue, refill with early-refill rule, exchange/return, safety check, reactivate, exit, overdue/due-soon/review lists, coverage, stock by warehouse); rules in `config/fuel.php` | `fuel/{index,monitoring,create,show}` | `FuelEnrolmentController`; `FuelEnrolmentPolicy` |

## Feature 18 — Reforestation tracking

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `ReforestationPlot` (purpose, area, target, status, survival helpers), `PlantingRecord`, `SurvivalSurvey`; `Enums\PlotStatus`; **`Services\ReforestationService`** (create/update plot, planting, survey with survival rate, replant flag and establishment, close/reopen, needs-attention list, by-block summary with Feature 15 vegetation cover, totals, species); thresholds in `config/reforestation.php` | `reforestation/{index,create,show}` | `ReforestationController`; `ReforestationPlotPolicy` |

## Feature 19 — Data-access review (privacy audit)

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `DataAccessLog` (who opened which record, by code), `DataAccessFlag` (rule, window, records, decision); `Enums\AccessFlagStatus`; **`Services\AccessReviewService`** (request logging, bulk / off-hours / sensitive-volume / export rules, idempotent review, decisions, pruning, summaries); `Listeners\LogDataAccess` on `RequestHandled`; logged routes and thresholds in `config/access.php` | `access/{index,log,show,mine}` | `DataAccessController`; `DataAccessFlagPolicy`; console command `ReviewDataAccess` (`access:review --prune`), scheduled in `routes/schedules/access.php` |

## Feature 20 — Coordination and donor dashboards with export

| Model | View | Controller / HTTP |
|-------|------|-------------------|
| `ReportShare` (donor link token, period, block, expiry, views); **`Services\ReportingService`** (period presets, indicator sections read from every installed feature's tables, headline, by-block table, CSV rows, formatting); periods and defaults in `config/reporting.php` | `reports/{index,print}` (print doubles as the public donor page) | `ReportController` (dashboard, print, CSV export, donor links, public donor page and CSV without `auth`); `ReportSharePolicy` |

## Request flow example (Feature 2, "Activate cycle")

1. `POST /cycles/{cycle}/activate` → `routes/web.php` → middleware `auth`, `active`.
2. `AssistanceCycleController::activate()` calls `$this->authorize('activate', $cycle)` →
   `AssistanceCyclePolicy::activate()` checks the role (coordinator/admin) and that the cycle is a draft.
3. The controller validates the confirmation checkbox and calls `EntitlementPlanner::activate()`.
4. The service checks that rules exist and produce entitlements, inserts one `Entitlement` row per household
   and item, and marks the `AssistanceCycle` active (locking the rules) inside a database transaction.
5. The controller redirects to `cycles/show` with a flash message; the Blade view now renders the locked
   rules and the generated totals.
