# Feature 18 — Reforestation tracking

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Keep a record of every plot being replanted in the settlement — slopes above shelters, fuelwood
woodlots, shade belts and home-garden clusters — what was planted there, and how many seedlings survive, so
that plots with poor survival are replanted and the programme can report hectares, seedlings and survival
by block (and relate them to the vegetation cover used by the Feature 15 risk score).

**Users.** Field Officers register plots and record plantings and survival surveys; Coordinator/Admin do the
same and can also close or reopen a plot; Warehouse Officers and Shelter Assessors read the pages.

**Rules (configurable in `config/reforestation.php`).**

| Rule | Value |
|------|-------|
| Survival rate | seedlings alive ÷ seedlings sampled in the latest survey of the plot |
| Replanting threshold | survival below 60 % flags the plot and sets the survey action to *replant* |
| Established | 75 % survival or more, surveyed at least 180 days after the first planting, moves the plot from *planted* to *established*; a later survey below 60 % moves it back |
| Survey interval | a planted plot without a survey for 90 days is *survey overdue* |
| Planting density | about 1,100 seedlings per hectare, shown as the expected number when no target is set |
| Purposes | slope stabilisation, fuelwood woodlot, agroforestry / home garden, shade and shelter belt, nursery |
| Issues seen | grazing, drought, landslide, cutting for fuel, pests, flooding |

**Workflow.**
1. *Register a plot* (name, block, purpose, area, optional coordinates, target seedlings, who manages it and
   the Feature 8 partner when one is involved): the plot gets a code `RP-001` and status *planned*.
2. *Record a planting* on each planting day: species, seedlings, nursery and number of people who planted.
   The first planting moves the plot to *planted*; the seedlings add up towards the target.
3. *Record a survival survey* a few months later: a sample is counted, the share alive is the survival
   rate; issues seen and the action needed are kept. A rate below the threshold flags the plot for
   replanting; a good rate long enough after planting marks it established.
4. The programme page shows totals (plots, hectares, seedlings planted and estimated alive, weighted
   survival, plots to replant), a block table with the risk profile's vegetation cover beside it, species
   planted, and the plots needing a visit; the dashboard shows seedlings alive and the plots to visit.
5. Management *closes* a plot whose land is reclaimed or built on (records are kept, totals exclude it) and
   can *reopen* it.

**Acceptance criteria.**
* A planting moves a planned plot to planted; seedlings planted is the sum of all plantings; before any
  survey every seedling counts as alive, afterwards alive = planted × latest survival rate.
* Survival is alive ÷ sampled (alive can never exceed sampled); below 60 % the action defaults to replant
  and the plot is listed for attention; 75 % or more at least 180 days after the first planting establishes
  the plot.
* A survey cannot be recorded before a planting; a planted plot with no survey for 90 days is overdue.
* The block summary weights survival by seedlings planted and shows the Feature 15 vegetation cover when
  that feature is installed (it is never required).
* Field officers and management record; warehouse officers only read; only management closes or reopens;
  a closed plot accepts no planting.

**Test scenarios** (`tests/Feature/ReforestationTest.php`): planting status change and seedling sums;
survival rate, replant flag and unknown-issue filtering; establishment timing and loss of status; survey
without planting and survey-overdue rule; weighted block summary with vegetation cover; registration,
planting and survey through the pages with validation; permissions, close and reopen; dashboard widget;
seeder idempotence and demo states.

**Final review.** Lists load planted totals and the latest survey with the plots (`ReforestationPlot::withFigures()`), so the page costs the same number of queries for 7 or 700 plots. A survey cannot be dated before the first planting, a closed plot takes no survey, and rule violations come back as ordinary validation messages.
