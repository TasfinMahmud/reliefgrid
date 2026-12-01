# Feature 16 — Cash and voucher assistance

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Issue value vouchers to entitled households, verify redemption at registered vendors by scan, and
settle vendor claims in reconciled batches with discrepancies raised for review.

**Users.** Coordinator/Admin (vendors, voucher programmes, claim review and payment); Field Officer (redeem
vouchers at the shop, submit vendor claims); all staff can view programmes, vouchers and claims.

**Workflow.**
1. Register vendors (shop, owner, phone, block); a suspended vendor cannot accept vouchers.
2. Create a voucher programme for an **active** assistance cycle (Feature 2): value = base + per member ×
   household size, capped at a maximum, valid between two dates. The draft shows exactly who gets what.
3. *Issue vouchers*: one voucher per active entitled household, with an opaque code printed as a QR card.
4. Redeem at the shop: choose the vendor, scan the voucher, see the household and the balance, enter the
   amount spent (part of the value can be spent now and the rest later). Optionally scan the household card:
   it must belong to the same household.
5. Vendor claim: the vendor's invoice amount for a period → the claim takes every redemption at that vendor not
   yet claimed and adds them up. Equal → *reconciled*; different → *discrepancy* raised for review.
6. Review: approve the verified amount (with a note) or reject (redemptions released for a corrected claim).
7. Settle with a payment reference. Only the verified amount is ever paid, and never by the person who
   submitted the claim (unless an administrator).

**Acceptance criteria.**
* Only households entitled in the cycle receive a voucher, once per programme.
* No redemption above the balance, outside the validity window, of a cancelled voucher or at a suspended vendor.
* A redemption belongs to at most one claim; a rejected claim releases its redemptions.
* Settled amount = sum of the redemptions in the batch, re-checked at payment time.

**Test scenarios** (`tests/Feature/VoucherAssistanceTest.php`): entitled households only, value rule and cap;
programme rules and roles; partial redemptions to zero; unknown/expired/cancelled vouchers and suspended vendors;
household card check; reconciled claim settled by another person; discrepancy review pays the verified amount;
rejection releases redemptions; pages render.
