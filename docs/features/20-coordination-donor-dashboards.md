# Feature 20 — Coordination and donor dashboards with export

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Turn the records of all the other features into programme indicators for a period — how many
households are registered and reached, what was distributed, redeemed, repaired, planted, how grievances
and referrals were handled, where the risk is — in one page for coordination meetings and situation
reports, exportable as CSV or printed to PDF, and shareable with donors through an expiring public link
that shows aggregated figures only.

**Users.** Every staff member reads the coordination dashboard, prints it and exports it; Coordinator/Admin
create and revoke donor links; a donor needs no account — the link is the key.

**Rules (configurable in `config/reporting.php`).**

| Rule | Value |
|------|-------|
| Periods | this month (default), last month, last 90 days, last 12 months, since the start, custom dates |
| Scope | whole programme or one block; block scope hides the block table and the programme-wide data-protection section |
| Indicator kinds | *in the period* counts events between the two dates (registrations, handovers, redemptions, repairs completed, alerts, grievances received…); the others are the position when the report is generated (active households, open repairs, overdue refills, risk tiers…) |
| Sections | Registration (F1, F4), Assistance delivered (F2, F3), Vouchers and vendors (F16), Supply chain (F5, F7), Shelter (F12, F13), Preparedness and risk (F14, F15), Accountability (F10, F11), Referrals and partners (F8, F9), Clean fuel (F17), Reforestation (F18), Data protection (F19) — a section only appears when its feature's tables exist |
| Donor link | random 40-character token, default life 30 days (max 365), revocable, view counter; the stored period is fixed, the figures are recomputed live |
| Privacy | the donor page and CSV contain aggregates only: no household code, name, phone, case or staff name |
| Export | UTF-8 CSV with a BOM (opens correctly in Excel): one row per indicator, then the block table |

**Workflow.**
1. Open *Reports*, choose the period and, optionally, a block. The headline row shows the six key figures,
   the sections list every indicator with a one-line note, and the block table compares blocks.
2. *Print view* opens a clean page for printing or saving as PDF; *Export CSV* downloads the same figures.
3. Management *creates a donor link* with a label, period, optional block and validity. The link opens the
   donor report (same layout, no navigation, no personal data) and its CSV without logging in; views are
   counted; the link stops working when it expires or is revoked.
4. The dashboard shows this month at a glance and the number of donor links in circulation.

**Acceptance criteria.**
* Period presets resolve to the right dates; reversed custom dates are swapped; unknown presets fall back
  to this month.
* Indicators count only events inside the period and, with a block chosen, only that block's; sections of
  features that are not installed are absent rather than zero.
* The CSV has the indicator rows and one row per block; the print view and dashboard open for every role.
* Only management creates and revokes donor links; a donor link and its CSV work without a login until they
  expire or are revoked (then 404); the donor page never shows a name, phone, code or staff member.
* Every staff page under `/reports` still requires a login.

**Test scenarios** (`tests/Feature/ReportingTest.php`): period presets; value formatting; period and block
filtering; sections present only for installed features and the headline; block table and CSV export;
dashboard, custom period, print view and widget; donor link permissions, public access, views, revocation
and expiry; donor page privacy; seeder idempotence.

**Final review.** The block table is computed with one grouped query per column and each section once per request, so the report costs about 80 queries whatever the number of blocks and plots. Donor pages are rate-limited per visitor (30 a minute), leave out the internal "Data protection" section and show counts from 1 to 4 for complaints, protection cases and referrals as "fewer than 5" (`config/reporting.php`, key `donor`).
