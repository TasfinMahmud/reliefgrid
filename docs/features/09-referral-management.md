# Feature 9 — Referral management

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Send a person to a partner service (Feature 8) and follow the referral until the partner has
answered and the service has been delivered — so nobody is "referred" and then forgotten, and so personal data
is only shared with the person's consent.

**Users.** Field Officers, Shelter Assessors and Coordinator/Admin make referrals; the referrer and management
follow them up; warehouse officers can only read the list. A referral to a **protection** service is
confidential: only management and the person who made it can open it.

**Workflow.**
1. *Refer someone*: choose a service that is accepting people today (the list shows its blocks, whether a
   referral is required and today's load against its daily capacity), optionally type the household code
   (the person's name, contact and block are prefilled), choose the urgency, write why, and tick the consent
   box — the referral cannot be sent without it. A referral can also be started from a Feature 11 grievance
   (*Refer to partner*), which links the two.
2. The urgency sets the **feedback deadline** for the partner's reply: emergency 1 day, urgent 3 days,
   routine 7 days. Referrals still *pending* or *accepted* after the deadline are **overdue** (red on the list,
   on the dashboard and on the referral page with the focal point's phone number).
3. Record the partner's reply (*accepted* with the appointment, or *declined* with the reason), then *service
   started* and finally *complete* with the outcome. A referral can be *closed without service* at any open
   stage with a reason (family moved, person refused). Notes can be added at any time.
4. Every step is written to the referral's trail with who did it and when; the service page lists its
   recent referrals.

**Capacity.** A service with a daily capacity shows "today 25/25" on the form and a warning on the referral
when it was full on the day of the referral. It is a warning, never a block — an emergency is still sent.

**Acceptance criteria.**
* Codes are sequential (`REF-00001`); a referral needs an active service, a person, a reason of at least 10
  characters and consent; an unknown household code is rejected.
* The feedback deadline equals referred time + urgency days; overdue = awaiting a reply past the deadline;
  a started or answered referral is never overdue.
* Only a pending referral can be answered; only an accepted/pending one can be started; only an accepted or
  ongoing one can be completed; a completed, declined or closed referral accepts no further action.
* Protection referrals are hidden from other field staff in the list, the page and the actions.
* Warehouse officers cannot create referrals.

**Test scenarios** (`tests/Feature/ReferralTest.php`): creation with household lookup, consent and deadline;
validation (consent, reason, unknown household, suspended service); accept → start → complete and the trail;
declined and closed referrals; overdue logic, list filter, page and dashboard; daily capacity warning;
confidentiality of protection referrals; warehouse officer permissions; referral from a grievance; the
service page.
