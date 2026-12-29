# Feature 19 — Data-access review (privacy audit)

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** The register holds names, phones, shelter numbers, protection cases and complaints. This
feature records every time a staff member opens one of those records, lets managers review unusual
patterns (bulk browsing, night-time access, many sensitive cases, exports) and shows every user their own
trail, so access to personal data is accountable without slowing anybody down.

**Users.** Every user sees *My data access*; Coordinator/Admin see the review queue and the log, run the
review, export the log and decide on flags (never on a flag about themselves).

**Rules (configurable in `config/access.php`).**

| Rule | Value |
|------|-------|
| Logged pages | household view / edit / update, QR card print and lookup, voucher view / print, repair request, damage assessment, LPG enrolment, duplicate review, grievance case, complaint intake, referral, and the access-log export itself |
| What is stored | user, action, record type and **code** (never a name), sensitive flag, IP, time; a logging failure never breaks the page |
| Sensitive | grievance cases, complaint intakes, referrals |
| Bulk browsing | more than 25 different household records within one clock hour |
| Off-hours | any logged page between 22:00 and 06:00; one flag per user per night |
| Sensitive volume | more than 5 different sensitive records in one day |
| Export | every export of the access log |
| Review | `access:review` runs daily at 06:10 over the last 2 days; flags are idempotent (one per user, rule and window); `--prune` deletes log rows older than 180 days |

**Workflow.**
1. Pages are logged automatically by a request listener (`App\Listeners\LogDataAccess`, discovered by
   Laravel) when the route is in the configured list and the response succeeded.
2. The daily command, or *Run review now*, applies the rules and creates flags `AF-0001…` with the records
   involved, a sample of codes and the actions taken.
3. A manager opens a flag, sees every access in the window and marks it *justified* (note required),
   *escalated* (note required, passed to the data-protection focal point) or *dismissed*. Decisions are
   final; a manager cannot decide on a flag about their own access.
4. The access log page filters by user, record type, code, dates and sensitivity; the CSV export is logged
   as an export and raises its own flag.
5. *My data access* shows each user their last 30 days of logged views, any flags about them with the
   outcome, and the list of what is logged. The dashboard shows managers the open flags and everyone else
   their own recent views.

**Acceptance criteria.**
* Opening a listed page writes exactly one row with the record's code; other pages and failed requests
  write nothing; names never appear in the log.
* Bulk, off-hours, sensitive-volume and export rules flag only above their thresholds; a second run
  creates no duplicate and keeps earlier decisions; the same record opened twice counts once.
* Only management reads the queue and the log or exports it; justified and escalated need a note; a
  decided flag cannot be changed; nobody reviews their own flag.
* `access:review --prune` removes rows older than the retention period and keeps the rest.
* Every user can see their own trail and only their own.

**Test scenarios** (`tests/Feature/DataAccessReviewTest.php`): page logging and exclusions; bulk rule,
idempotence and kept decisions; night-time rule; sensitive-volume rule with repeated records; export
permission, logging and flag; decisions, permissions, own trail and run-now; command with pruning;
dashboard widget per role; seeder idempotence and one flag per rule.

**Final review.** The log is an audit record: a user with a trail cannot be deleted (foreign key `restrict`), and "Close account" on the profile page switches the account off instead of removing it. A failure to write a log row is reported to the application log instead of being swallowed. The CSV export neutralises spreadsheet formulas (a user name starting with `=` is exported as text). The log filters are validated (`AccessLogFiltersRequest`).
