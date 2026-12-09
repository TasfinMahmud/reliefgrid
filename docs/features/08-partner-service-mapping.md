# Feature 8 — Partner service mapping

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Keep one directory of the partner organisations working in the settlement and the services they
run — what, where, when, for which blocks, with what capacity and whether a referral is needed — and show at a
glance which blocks cannot reach a core service (coverage gaps).

**Users.** Coordinator/Admin maintain partners and services; every staff member searches the directory and
reads the coverage map. Feature 9 (referrals) sends people to the services listed here.

**Data.** A *partner* (NGO, UN agency, government, community organisation, private provider) has a focal point
and an active flag. A *service* belongs to a partner and has a category (health, nutrition, protection, legal
aid, education, WASH, livelihoods, psychosocial support, disability, shelter, other), a location, opening
hours, an optional daily capacity, a *referral required* flag, a status (active, suspended, closed), optional
validity dates and the blocks it covers. A service is **reachable** when its status is active, today is inside
its validity dates and its partner is active.

**Workflow.**
1. Add a partner with its focal point, then add each service it runs and tick the blocks it covers.
2. The *service directory* answers "where can a family from B-05 get legal aid?" — filter by block, category or
   text; inactive services are hidden unless asked for.
3. The *coverage map* is a block × category grid of reachable services. Core categories (health, nutrition,
   protection, WASH, psychosocial) missing from a block are shown as gaps, also on the dashboard.
4. Suspend or close a service when it stops (it disappears from the directory, the map and referrals at once);
   reactivate it when it resumes. Validity dates do the same automatically for time-bound programmes.

**Acceptance criteria.**
* Codes are sequential (`PRT-001`, `SVC-00001`); a service needs a name, a category and at least one block;
  validity end cannot precede its start.
* Only management can add or change partners and services; everyone can read them.
* The active scope excludes suspended/closed services, services outside their validity dates and services of
  inactive partners — consistently in the directory, the map and `reachable()`.
* Coverage counts only reachable services; a block's gaps are exactly the core categories with zero of them.

**Test scenarios** (`tests/Feature/PartnerServiceTest.php`): partner and service creation with block coverage;
validation of name, category, blocks and dates; read-only access for field officers; the active scope (status,
validity, partner state); coverage counts and gaps, map and dashboard; directory filters and `reachable()`;
updating resyncs blocks and suspension hides the service; partner pages and inactive partner propagation.
