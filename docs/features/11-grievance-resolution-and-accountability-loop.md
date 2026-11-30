# Feature 11 — Grievance resolution and accountability loop

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Assign every complaint to an officer, record timestamped actions, escalate automatically when the
response deadline is missed, and close a case only once a response has been delivered back to the complainant.

**Users.** Any staff member can register a grievance (help desk, hotline, complaint box, community meeting,
field visit, SMS). Coordinator/Admin assign, reassign, reopen and run the escalation check. The assigned officer
records actions, the response and the closure.

**Workflow.**
1. Register: channel, language (Bangla, Rohingya, English), category, urgency, subject, what was said, and the
   complainant (household code, name, contact) — or *anonymous*, in which case no identity is stored.
2. The response deadline comes from the urgency: critical 24 h, high 72 h, normal 7 days, low 14 days.
3. Assign to an officer; every action or note is appended to the **accountability trail** with who and when.
4. Escalation: `php artisan grievances:escalate` runs every 15 minutes from the scheduler
   (`routes/console.php`; locally `php artisan schedule:work`) and can be run from the grievance list.
   A case still waiting for a response after its deadline goes to level 1 (the coordinator with the fewest
   open cases), then level 2 (an administrator), each with a new 24-hour deadline, logged as a system action.
5. Record the response: what the complainant was told, how (in person, phone, SMS, community meeting, notice
   board for anonymous cases) and when.
6. Close (only possible after step 5). Management can reopen a case with a reason and a fresh deadline.
7. Staff-conduct and safety cases are visible only to management, the receiver and the assigned officer.

**Acceptance criteria.**
* Every case has a deadline derived from its urgency, shown with a countdown and an overdue marker.
* Actions are append-only and timestamped; escalations appear as automatic actions.
* Overdue cases escalate without anyone pressing a button; answered cases never escalate.
* No case can be closed without a recorded response with delivery time and channel.

**Test scenarios** (`tests/Feature/GrievanceTest.php`): deadline per urgency; validation and anonymous
complaints; assignment and actions; closing blocked without a response; response rules; two-level automatic
escalation through the artisan command; answered cases never escalate; the scheduler entry; restricted
visibility of sensitive cases; reopen; pages render.

**Preparation for Feature 10.** The language and channel are stored so the complaint-triage model (Sprint 3)
can classify category and urgency automatically and route the case.
