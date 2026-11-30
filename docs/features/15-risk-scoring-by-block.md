# Feature 15 — Risk scoring by block

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Compute a landslide and flood risk tier for each block from rainfall, terrain and incident history,
show the drivers behind every score, and use the tier to prioritise pre-positioning and repairs.

**Users.** Field Officer and Coordinator/Admin record daily rainfall and terrain surveys; Coordinator/Admin
recompute all blocks; all staff see scores, drivers and priorities.

**Scoring (configurable in `config/risk.php`).** Each factor adds points up to a maximum, so every score is the
sum of its drivers (0–100):

| Landslide | Points | Flood | Points |
|-----------|--------|-------|--------|
| Rainfall of the last 3 days (150 mm = full) | 0–35 | Rainfall of the last 3 days | 0–35 |
| Slope, linear from 5° to 35° | 0–30 | Height above the stream (< 2 m 20, < 5 m 12, < 10 m 5) | 0–20 |
| Vegetation cover (sparse 15, moderate 7, dense 0) | 0–15 | Distance to the stream (< 100 m 15, < 300 m 8) | 0–15 |
| Landslide incidents in the block, last 24 months (7 each) | 0–20 | Drainage (poor 10, fair 5, good 0) | 0–10 |
| | | Flood incidents, last 24 months (7 each) | 0–20 |

Tier from the higher of the two scores: severe ≥ 70, high ≥ 50, moderate ≥ 30, otherwise low. Incident
history comes from Feature 14.

**Workflow.**
1. Survey each block's terrain (slope, height above and distance to the stream, drainage, vegetation).
2. Record the daily rainfall of all blocks on one screen; re-entering a day corrects it.
3. Every save rescores the affected blocks; scores are kept as history with their inputs and drivers.
4. The block page shows both scores as driver bars ("Slope 28° → 23 / 30"), the terrain, rainfall and history.
5. *Priorities*: blocks in pre-positioning order with households, free evacuation places (Feature 14) and
   suggested materials for high/severe blocks; and the open shelter repair queue (Feature 12) ordered by block
   tier, then severity.

**Acceptance criteria.**
* Every score equals the sum of its listed drivers; the drivers screen explains each one.
* Heavy rain on a steep block raises its landslide tier; terrain changes rescore immediately.
* Only rainfall inside the window and incidents inside the history period count.
* Readings cannot be negative, above 1000 mm or in the future; warehouse officers cannot enter them.

**Test scenarios** (`tests/Feature/RiskScoringTest.php`): driver arithmetic; tier thresholds; rain raises the
tier and history is kept; incident history and terrain for floods; rainfall window; validation, permissions
and corrections; terrain update rescoring; repair queue order; pages and the `risk:recompute` command.

**Why rule-based.** The score has to be explainable to field staff and correct without training data. A
statistical model can replace `RiskScoringService::score()` later without changing the screens.
