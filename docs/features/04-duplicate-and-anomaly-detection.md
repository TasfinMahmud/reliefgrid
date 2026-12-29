# Feature 4 — Duplicate and anomaly detection

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Find households that look like the same family registered twice (a second QR card means double
rations) and registrations with implausible data, and put them in front of a reviewer. Nothing is deactivated
automatically: a person compares the two records and decides.

**Users.** Coordinator/Admin review the queue and confirm or dismiss flags; Field Officers use the
*Check before registering* screen at the desk; every household page shows its own look-alikes.

**Scoring (configurable in `config/duplicates.php`).** Each matching signal adds points; the sum (capped at 100)
is the duplicate score and every flag lists its signals:

| Signal | Points |
|--------|--------|
| Same phone number (digits compared, +880 ignored) | 40 |
| Head of household name — Jaro–Winkler similarity scaled from 0.80 (0 points) to identical (35); common spelling variants such as *Mohammad/Md*, *Begam/Begum*, *Hossen/Hossain* are collapsed first and the same words in another order count as identical | 0–35 |
| Same shelter number in the same block | 20 |
| Same block | 5 |
| Head of household age within 3 years | 5 |
| Same household size | 5 |

Pairs scoring **55 or more** are flagged (*likely*; **80+** is *very likely*). Comparison uses blocking (pairs
share a phone, a block or a name word), so a camp of thousands of households is scanned in seconds.

**Anomaly rules.** Household size ≥ 15; head of household younger than 16 or older than 95; a phone number
used by 3 or more active households; a shelter number used by 3 or more active households in one block.

**Workflow.**
1. The nightly scan (`households:scan-duplicates`, or *Scan now*) compares every active household. A finding
   has a fingerprint (`dup:<id>:<id>`, `anomaly:<id>:<rule>`), so a rescan refreshes an existing flag instead
   of raising it again, and clears pending flags whose data no longer matches.
2. The review queue shows pending flags by score; a flag page shows both records side by side with the
   matching fields highlighted and the reasons with their points.
3. *Confirm duplicate*: the reviewer chooses which household to keep; the other one is deactivated through
   Feature 1 (its token is revoked, the reason "Duplicate of HH-… (review flag #n)" goes into its history) and
   its other pending flags are cleared. *Dismiss* needs a note ("two brothers share one phone"). An anomaly
   is *recorded as checked* after the record has been corrected.
4. *Check before registering*: the desk types the name, phone, block and shelter and sees the active households
   that look like the family before a second card is issued.
5. When an ML service is configured (`config/ml.php`, `ML_SERVICE_URL`), pair scoring is sent to its
   `/duplicates` endpoint: a scikit-learn logistic regression trained on simulated registers in which some
   households are registered a second time (spelling variants, reordered names, reformatted or missing
   phones, changed shelters), with relatives sharing a phone and families sharing a shelter as look-alikes.
   Its probability is calibrated to the same threshold of 55 and shared over the matching signals (how
   much the model's evidence drops when one signal is removed), so the evidence still adds up. The flag
   page says "scored by the ML service" or "scored by the point rules". On simulated registers with names
   unseen in training the model finds 96% of the duplicates at 94% precision; the point rules find 74% at
   95% (`ml-service/MODEL_CARD.md`). The local rules are the fallback, so the screens and tests do not
   change.

**Acceptance criteria.**
* The score of a pair equals the sum of its listed signals; identical data scores 100, unrelated families in
  the same block score 5.
* A scan never creates two flags for the same pair or rule; corrected data clears the flag, and it comes back
  if the data matches again.
* Confirming deactivates exactly the household that is not kept, revokes its token and keeps the other active;
  the flag cannot be reviewed twice.
* Dismissal needs a note of at least 5 characters; field officers cannot review or scan but can run the check.
* A shared phone alone is an anomaly, not a duplicate.

**Test scenarios** (`tests/Feature/DuplicateDetectionTest.php`): signal arithmetic and normalisation (country
code, shelter spelling, name aliases, word order); partial name similarity; scan, rescan and fingerprints;
clearing and re-raising; shared phone anomaly; confirm deactivates and revokes; confirm validation and
already-reviewed flags; dismissal note and permissions; pre-registration check; household panel and pages;
ML service call and local fallback; artisan command.
