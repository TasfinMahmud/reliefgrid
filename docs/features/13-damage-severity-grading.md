# Feature 13 — Damage severity grading from photos

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Grade every damaged shelter the same way, from photographs taken on site and a short checklist
of what they show, so that the repair queue (Feature 12), the material kits and relocation decisions rest on
a consistent, explainable severity instead of a free-text impression.

**Users.** Shelter Assessors grade and finalise; Field Officers can record an assessment with photos when no
assessor is on site (an assessor or management finalises it); everyone can read assessments.

**Grading (configurable in `config/damage.php`).** Each checklist answer adds points; the sum (0–100) is the
score and every assessment lists its drivers:

| Factor | Points |
|--------|--------|
| Roof damaged (% of the roof) | 0–30, proportional |
| Walls damaged (% of walls and frame) | 0–30, proportional |
| Floor: intact / cracked / washed out | 0 / 5 / 10 |
| Structure: stable / leaning / collapsing | 0 / 10 / 20 |
| Water: dry / entering / flooded | 0 / 5 / 10 |
| Hazard exposure: none / slope / stream / both | 0 / 5 / 5 / 10 |

Grade: **destroyed** ≥ 75, **major** ≥ 50, **moderate** ≥ 25, otherwise **minor**. Each grade carries a
recommended response and material kit (from a small repair kit to relocation and a full shelter kit); a
destroyed shelter that is still occupied is highlighted for same-day relocation.

**Photos.** One to six photos per assessment, stored as evidence with the GPS position read from the picture's
EXIF data when present, plus simple picture statistics (brightness, contrast). When an ML service is
configured (`config/ml.php`) the photos and checklist are sent to its `/damage` endpoint, where a
gradient-boosted regressor estimates the damage visible in the pictures (open sky, mud, debris texture) and
compares it with the checklist score. It moves the score by 0.3 point per point of difference, never by more
than ±15, and the result appears as its own driver ("Photo model: visible damage 58 vs checklist 38: 47% open
sky"), also when the photos agree with the checklist, so the grade stays explainable; the assessment records
which method produced it. Photos that are too dark or too flat to judge leave the score alone. The model is a
**stand-in trained on drawn photos**, because no set of graded shelter photos exists; the demo photos are
drawn the same way by the seeder. With graded field photos only the training data changes.

**Workflow.**
1. From the shelter menu, or with *Grade damage from photos* on a Feature 12 repair request, record the
   shelter (household code or block and shelter number), the cause and date, the photos and the checklist.
   The assessment is saved as a draft with its score, grade and recommendation.
2. A draft can be re-graded (checklist changed) and photos can be added.
3. *Finalise* locks the assessment. If it is linked to a repair request that is still open, the request's
   severity is set from the grade (minor → minor, moderate → moderate, major → major, destroyed → critical)
   and a *damage graded* event is written to the request's history; completed or rejected requests are left
   as they are.
4. The assessments page shows counts per grade and per block (worst grade first); the dashboard counts
   shelters graded major or destroyed and those destroyed but still occupied.

**Acceptance criteria.**
* The score equals the sum of the listed drivers, is capped at 100, and the grade follows the thresholds.
* An assessment needs at least one photo, a block (from the household or the request when not given) and
  valid percentages; finalising needs a photo.
* A final assessment cannot be edited, receive photos or be finalised again; only assessors and management
  finalise; warehouse officers cannot create assessments; everyone can read them.
* The photo model's adjustment is bounded and shown; without the service the checklist alone grades.

**Test scenarios** (`tests/Feature/DamageGradingTest.php`): driver arithmetic and grade thresholds; recording
with photos and household lookup; validation (photo, block, household, percentages); EXIF GPS; re-grading,
finalising and the repair request severity/event; finalise guards and closed requests; photo limit and
permissions; per-block overview, filters and dashboard; ML adjustment and local fallback.

**Final review.** Damage photos are stored on the private disk and served by `damage.photos.show` after the policy check (the original file, with its GPS data, never leaves the signed-in area). Input goes through `StoreDamageAssessmentRequest` / `UpdateDamageAssessmentRequest`, which share the checklist rules.
