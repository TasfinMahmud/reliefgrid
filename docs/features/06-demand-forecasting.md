# Feature 6 — Demand forecasting per distribution point

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Tell the warehouse how much of each item every distribution point will need in the coming days,
and how much of it is missing from the warehouse that feeds the point, so stock is pre-positioned before a
distribution day instead of running out at the counter.

**Users.** Warehouse Officer and Coordinator/Admin generate forecasts; all staff read them. A run is also
generated automatically every Monday (`forecast:generate`).

**How a line is computed (configurable in `config/forecast.php`).** For every active point and item:

| Step | Source | Rule |
|------|--------|------|
| Handover history | Feature 3 issuance lines of sessions held at the point | weekly totals of the last 8 weeks |
| History-based demand | Holt's linear exponential smoothing (α 0.5, β 0.3), weeks before the first handover ignored | `(level + trend × (h+1)/2) × h` for a horizon of *h* weeks, never below zero |
| Planned demand | Feature 2 entitlements of active cycles for the point's *catchment* (households of its block plus anyone who collected there before) | entitled − already collected, per entitlement |
| Uplift | most severe Feature 14 alert currently active in the block | advisory +5 %, watch +10 %, warning +20 %, emergency +35 % |
| Recommended | | `max(history, planned) × (1 + uplift)` |
| Stock | Feature 5 batches of the point's warehouse (unexpired, positive balance) | shortfall = `max(0, recommended − stock)` |
| Confidence | weeks with handovers | high ≥ 6, medium ≥ 3, otherwise low |

Every line keeps its weekly history, the smoothed level and trend, and a list of drivers written in plain words
("96 kg/week on average over the last 4 weeks, trend +2/week → 192 kg for 14 days"). When an ML service is
configured (`config/ml.php`), the history-based step is delegated to its `/forecast` endpoint. For each
series it tries six methods (average of the last four weeks, exponential smoothing, Holt's linear trend and
Holt with damped trend from statsmodels, a two-week cycle average, and the fixed rule), tests each on the
series' own recent weeks and averages the forecasts of the two that did best; series shorter than six weeks
use fitted Holt, shorter than four the fixed rule. The line gets a "Forecast model" driver that names the
two methods and their test error next to the fixed rule's. On 240 generated series the service's error is
11.3% of actual demand against 16.6% for the fixed rule, mostly because it recognises points that distribute
every second week (`ml-service/MODEL_CARD.md`). The local method is the fallback and the run records which
one was used.

**Workflow.**
1. Choose a horizon (7, 14 or 30 days) and press *Generate forecast* (or wait for Monday's run).
2. The forecast page lists every point with its items, needed quantity, stock, coverage bar and shortfall;
   filter by point or *shortfalls only*, or open an earlier run.
3. The point page shows the weekly history as bars, the smoothed rate and trend, and the arithmetic of the
   recommendation with its drivers.
4. The dashboard card counts lines short of stock; the warehouse plans transfers (Feature 5) and dispatches
   (Feature 7) from the shortfall list.

**Acceptance criteria.**
* A constant history forecasts level × weeks; a rising history forecasts above the last level; leading empty
  weeks do not drag the forecast down; the forecast is never negative.
* History counts only handovers of that item at that point inside the window; planned demand counts only the
  catchment's uncollected entitlements of active cycles.
* An active alert in the block raises the recommendation by its configured percentage; an expired one does not.
* Expired batches are not counted as stock; the shortfall is the gap between recommended and usable stock.
* Only warehouse officers and management can generate; the horizon must be one of the configured choices.

**Test scenarios** (`tests/Feature/DemandForecastTest.php`): smoothing arithmetic and edge cases; weekly
bucketing per point/item; catchment and planned quantity; alert uplift and expiry; a full run (history vs
plan, expired stock, shortfall, confidence, drivers, summary); uplift applied; ML service call and local
fallback; permissions and validation; pages and dashboard; the artisan command.

**Known limitations.** A point that distributes every second week shows a sawtooth history, which the PHP
rule reads as a falling trend; the planned-entitlement floor keeps the recommendation safe in that case, and
the ML service handles the cycle. History
imported for the demo (October cycle) has no stock movements behind it.
