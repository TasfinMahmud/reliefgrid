# Feature 7 — Last-mile dispatch and delivery confirmation

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Plan a dispatch from a warehouse to a distribution point, assign a vehicle, generate a manifest,
track en-route status and confirm the receipt, with an automatic discrepancy record when quantities differ.

**Users.** Warehouse Officer (vehicles, planning, loading, departure); Field Officer (tracking updates and
receipt at the destination); Coordinator/Admin (planning, resolving discrepancies); all staff can view.

**Workflow.**
1. Register vehicles (registration, type, capacity in kg, driver and phone).
2. Plan a dispatch: from warehouse, destination block and point (suggestions come from Feature 3 points when
   installed), date, optional vehicle. Status *planned*.
3. Add lines from the warehouse's batches (FEFO order). The planned quantity can never exceed what is free:
   balance − pending transfers − quantities on other planned dispatches.
4. Print the **manifest** (QR with the dispatch code, lines, signature boxes).
5. *Dispatch now*: needs lines and an active vehicle that is not already on the road and not overloaded
   (estimated kg load ≤ capacity). Every line is issued from the Feature 5 ledger; the load is locked.
6. Tracking: *in transit* updates with location and note (checkpoints, delays) and *arrived*; every change
   is a timestamped event.
7. Confirm the receipt line by line (name of the person who signed, quantities in good condition, condition
   notes). Any difference creates a **discrepancy** (shortage or excess) automatically.
8. A coordinator resolves each discrepancy with a note (e.g. written off, driver liable, counting error).

**Acceptance criteria.**
* Stock leaves the ledger only on departure; cancelling a planned dispatch never touches stock.
* A vehicle cannot be on two dispatches at the same time or carry more than its capacity.
* The receipt is confirmed by someone other than the dispatcher, with a quantity for every line.
* Differences between dispatched and received quantities always produce a discrepancy record that stays open
  until resolved by management.

**Test scenarios** (`tests/Feature/DispatchTest.php`): planning and first events; roles; free-stock limit across
planned dispatches; departure rules (no lines, overload, busy vehicle); ledger entries on departure and locked
load; en-route tracking; matching receipt; shortage creates a discrepancy and its resolution; receipt
completeness and segregation of duties; cancellation; pages render.
