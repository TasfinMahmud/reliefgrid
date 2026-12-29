# Feature 17 — Clean fuel (LPG) distribution tracking

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Track every household in the LPG programme — its stove and cylinder, each refill, returns and
safety checks — so the programme can see who is overdue (and probably collecting firewood again), who refills
suspiciously early (possible resale), where coverage is thin, and so every cylinder handed over leaves the
Feature 5 stock ledger.

**Users.** Field Officers enrol households and run the refill point; Warehouse Officers hand over cylinders
too; Coordinator/Admin reactivate suspended enrolments and record exits; everyone can read the lists.

**Rules (configurable in `config/fuel.php`).**

| Rule | Value |
|------|-------|
| Cylinder | 12 kg; the catalogue item `LPG` is issued (quantity 1) from the chosen warehouse at every full-cylinder handover |
| Refill interval by household size | 1–3 members: 45 days · 4–6: 30 days · 7+: 21 days |
| Early refill | before 80 % of the interval — allowed, but a reason is required and the count is kept |
| Overdue | no full cylinder after 150 % of the interval |
| Due soon | next refill within 5 days |
| Review | households with more than 2 early refills |
| Safety check | stove, regulator and hose every 180 days; *issues* suspend refills until fixed |

**Workflow.**
1. *Enrol a household* (household code, cylinder and stove serials, warehouse): the starter kit (filled
   cylinder, two-burner stove, regulator and hose, safety leaflet) is recorded and one LPG unit is issued
   from the warehouse ledger when LPG stock exists there; the interval is set from the household size.
2. *Refill*: the full cylinder goes out, the empty one comes back, one unit leaves the ledger. The days since
   the last full cylinder are stored; an early refill needs a reason.
3. *Return / exchange*: a faulty cylinder is swapped without starting a new interval; a cylinder can simply be
   handed back.
4. *Safety check*: pass, or record issues — refills are suspended until management reactivates the enrolment
   after the repair. *Exit* records why a household left.
5. Monitoring lists overdue and due-soon households by block, households to review for early refills and
   stoves due for a check; the programme page shows coverage (active enrolments / active households) per
   block; the dashboard counts LPG households and overdue refills.

**Acceptance criteria.**
* The interval follows the size bands; the next refill date is the last full cylinder plus the interval.
* Only active households can be enrolled, once; choosing a warehouse with no LPG stock is refused.
* A refill before 80 % of the interval is refused without a reason and counted as early; on time it is not.
* Overdue and due-soon follow the ratios; suspended and exited enrolments are never listed as overdue and
  accept no handover; an exchange starts no new interval.
* Field and warehouse officers hand over; only management reactivates or exits; assessors can only read.

**Test scenarios** (`tests/Feature/CleanFuelTest.php`): interval bands; enrolment with ledger issue and
reference; enrolment validation (unknown, inactive, duplicate, empty stock); on-time and early refills;
overdue / due-soon / review lists, monitoring page and dashboard; safety check suspension and reactivation;
exchange, return and exit; coverage by block; permissions.

**Final review.** A refill cannot be dated before the previous handover; two refills sent at the same moment are handled one after the other (row lock), so the second is recognised as early. A household that left the programme can be enrolled again: the same enrolment is reopened, a new starter kit is recorded and the earlier exit is kept in the notes and the handover history.
