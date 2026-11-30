# Feature 3 — Distribution session and queue management

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Open a distribution session, scan household tokens, verify the entitlement, record every handover
and exception, and keep working fully offline with queued writes that replay without double-issuing.

**Users.** Field Officer and Warehouse Officer (open sessions, operate the counter, record exceptions);
Coordinator/Admin (all of that, plus managing distribution points and closing any session); all staff can view
sessions and their summaries.

**Workflow.**
1. *Distribution points* (`DP-1 Market Road`, …) are set up by management, each with a default warehouse.
2. Open a session: point, date, an **active** assistance cycle (Feature 2) and the warehouse the stock comes
   from (Feature 5). Only one open session per point and cycle.
3. The counter screen downloads the **offline list** (manifest): every active token of an entitled household
   with its remaining quantities, plus the stock available.
4. Scan (QR scanner, camera with the browser's BarcodeDetector, or typing) → the server verifies the token
   (unknown, lost/replaced, inactive household, not entitled, already collected) and shows entitled, already
   issued, remaining and in-stock quantities per item.
5. Confirm the handover (full or partial, optionally collected by a named proxy) → each item is issued
   first-expiry-first-out from the session's warehouse, writing `issue` entries to the Feature 5 ledger.
6. **Offline:** verification uses the downloaded list, the handover is stored in an IndexedDB queue with a
   device-generated UUID and the local list is reduced so the same card shows "already collected". The page
   itself reopens without a connection (service worker scoped to `/distribution/`). When the connection
   returns, the queue is uploaded to `/sync` automatically (or with *Sync now*).
7. Exceptions are recorded automatically (unknown card, over-entitlement, stock shortage, duplicate collection,
   session closed) or by hand (damaged card, identity mismatch, proxy refused, other).
8. Close the session with notes. The summary shows households served, cycle coverage, items handed over,
   offline handovers and exceptions by type.

**Acceptance criteria.**
* A household can never receive more than its entitlement for the cycle, across sessions and devices
  (entitlement rows are locked during a handover).
* Replaying the same write (same UUID) returns the original result and never issues again; a second device
  serving the same household is flagged as *already collected*.
* Writes made offline while the session was open are accepted after it closes; new handovers are not.
* Every handover writes ledger entries that reconcile in Feature 5; expired batches are never used.
* Shelter assessors cannot open or operate sessions.

**Test scenarios** (`tests/Feature/DistributionSessionTest.php`): opening rules (active cycle, one open session
per point, no past dates); role check; verification (remaining and stock); unknown/lost/inactive cards; FEFO
ledger entries and reconciliation; over-entitlement and duplicate collection; idempotent replay; offline queue
from two devices; stock shortage; closed-session rules; manifest contents; pages render.

**Technical notes.** `DistributionService` holds all rules; `DistributionCounterController` is the JSON API
used by `public/js/distribution-counter.js`; `public/distribution-sw.js` is the service worker. Browsers only
allow service workers on HTTPS or `localhost`/`127.0.0.1`.
