# Feature 10 — Complaint triage

Part of the ReliefGrid feature documentation — see [`../FEATURES.md`](../FEATURES.md) for the full list.

**Purpose.** Complaints arrive as SMS, hotline notes and help-desk slips, in Bangla, English or romanised
Bangla, dozens a day. Triage reads each one as it is logged and suggests the category, the urgency, whether
the case is restricted and which block it is about, flags repeats, and lets a reviewer open a Feature 11
grievance with one click — with the suggestion confirmed or corrected by a person every time.

**Users.** Anyone on the help desk logs complaints (one at a time or a pasted batch); Field Officers and
Coordinator/Admin triage them. Complaints suggested as *staff conduct* or *safety* are restricted to
management and the person who logged them, as in Feature 11.

**The model (configurable in `config/triage.php`).** A transparent keyword model, chosen because it works
without training data and every suggestion can be explained to the reviewer:

| Step | Rule |
|------|------|
| Language | share of Bengali vs Latin letters: ≥ 60 % Bengali → Bangla, ≥ 60 % Latin → English or Bangla in Latin letters (more Bangla words than English function words, `language_words`), otherwise mixed |
| Category | each keyword found adds one point to its category (English, Bangla script and romanised Bangla lists); the best category wins; confidence = its share of all points. English words match whole words, Bangla words match at the start of a word so inflections (তালিকা**য়**) still count |
| Urgency | the category's default (safety critical, exclusion/staff conduct high, feedback low, otherwise normal) raised by urgency words such as *attack*, মারধর, *fire*, আগুন (critical) or *no food*, তিন দিন, অসুস্থ (high) |
| Restricted | category is staff conduct or safety |
| Block | a code like `B-03` or a block name in the text |
| Repeat | an earlier complaint of the last 14 days from the same sender on the same category, or with ≥ 50 % of the same words |

When an ML service is configured (`config/ml.php`) the analysis is sent to its `/triage` endpoint: a
scikit-learn classifier (TF-IDF of character and word n-grams and keyword counts into logistic regression).
Bangla script is transliterated, so Bangla, English and Bangla typed in Latin letters share one model. It is
trained on 362 complaints the team wrote in the three ways of writing and on sentences generated from an
aligned vocabulary. The complaint page shows the model's probability per category with the keywords found
beside it; urgency words are always respected, and a complaint is restricted when staff conduct or safety is
likely even if another category wins. On 115 test complaints written after the model was frozen it puts 78%
in the right category (keyword rules: 44%) and restricts 83% of the protection cases (23%); the limits are in
`ml-service/MODEL_CARD.md`. The keyword model is the fallback; each complaint records which method produced
its suggestion. Reviewers' corrections can be added to `ml-service/data/complaints.csv` to retrain it
(`python train.py`).

**Workflow.**
1. *Log complaint(s)*: one complaint with its channel, sender and time, or a batch pasted one per line
   (`01711000001: text` records the sender). Every line is analysed on save.
2. The inbox lists open complaints, critical first, with the suggestion, its confidence, the keyword
   evidence, the language and the block; cards show what is waiting, restricted, repeated and how often
   reviewers agreed with the suggestion.
3. On a complaint: *Open grievance* (confirm or change category and urgency, add a subject, household or
   block) creates the Feature 11 case with the original text, channel, sender and receipt time, so its
   response deadline starts when the complaint arrived; *Confirm / correct triage* records the decision
   without opening a case yet; *Dismiss* needs a reason (test message, not a complaint).
4. Corrections are kept next to the suggestions, so the agreement rate on the inbox shows how well the
   lists fit the complaints actually received — and which keywords to add.

**Acceptance criteria.**
* The same text always gives the same suggestion; keywords found are listed with the category they scored.
* Bangla keywords match inflected forms but not words that merely contain them (ধন্যবাদ is not বাদ).
* Safety words make a complaint critical and restricted whatever the script.
* A complaint can be triaged once; converting opens exactly one grievance, linked both ways, with the
  confirmed category and urgency; dismissal needs a reason.
* Restricted complaints are hidden from other field staff; warehouse officers can log but not triage.

**Test scenarios** (`tests/Feature/ComplaintTriageTest.php`): English and Bangla classification with evidence;
word-start matching; safety → critical and restricted, romanised Bangla, language detection; block detection
and stored analysis; repeat detection (sender and wording); batch paste and validation; review, correction
and accuracy; conversion to a grievance with deadlines and links; dismissal, restriction and permissions; ML
service call and fallback.
