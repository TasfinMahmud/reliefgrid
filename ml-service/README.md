# ReliefGrid ML service (optional)

A small Python FastAPI service that the Laravel application can call for its four AI-assisted
features. It is **optional**: every feature has the same explainable rules implemented in PHP and uses
them when the service is not configured or does not answer, so no screen or test depends on it.

| Endpoint | Used by | Trained model (scikit-learn / statsmodels) | Fallback inside the service |
|----------|---------|---------------------------------------------|-----------------------------|
| `POST /duplicates` | Feature 4 – Duplicate and anomaly detection | logistic regression on the comparison features of two household profiles (phone, Jaro–Winkler name similarity with spelling variants collapsed, shelter, block, age, size); its score is explained by sharing it over the matching signals | the PHP point table |
| `POST /forecast` | Feature 6 – Demand forecasting | statsmodels Holt (linear trend) with the smoothing parameters fitted to each weekly series; returns level, trend and the forecast for the horizon | Holt with the fixed alpha / beta of `config/forecast.php` (series shorter than 4 weeks) |
| `POST /triage` | Feature 10 – Complaint triage | TF-IDF of character and word n-grams (works across Bangla, English and romanised Bangla) + logistic regression for the category and for the urgency; keyword hits are returned as the evidence | the keyword rules |
| `POST /damage` | Feature 13 – Damage severity grading | gradient-boosted regressor from picture statistics (open sky, mud, debris texture, brightness, contrast) to the damage visible in the photos, compared with the assessor's checklist score; adjustment bounded to ±15 points | threshold rules on the same statistics |

Every response names the model that produced it (`"model": "sklearn-logreg"`, `"statsmodels-holt"`,
`"sklearn-gradient-boosting"` or `"rules"`); the Laravel pages show "ML service" or the local rules as
the method. `GET /` reports which models are loaded.

## Run it

```powershell
cd ml-service
python -m venv .venv
.venv\Scripts\activate          # macOS/Linux: source .venv/bin/activate
pip install -r requirements.txt
uvicorn main:app --port 8100
```

Then in the Laravel `.env`:

```
ML_SERVICE_URL=http://127.0.0.1:8100
```

Open <http://127.0.0.1:8100/docs> for the interactive API documentation.

## Training

The trained models are committed in `models/` so the service works out of the box. To retrain
(deterministic, about half a minute):

```powershell
python train.py --eval
```

What they are trained on, and how well they do (`train.py --eval` prints the numbers):

* **Triage** – 2,400 sentences generated from the keyword lexicon of `config/triage.php` (exported to
  `rules.json`) in Bangla, English and romanised Bangla, plus the labelled complaints in
  `data/complaints.csv` (the seeded complaints and grievances with the reviewers' final category).
  Trained on the generated sentences alone, the model classifies 17 of the 18 real complaints like the
  reviewers did; the shipped model is then fitted on everything. **To improve it, append the reviewers'
  corrections** (text, category, urgency) to `data/complaints.csv` and retrain — the triage inbox keeps
  the corrected category of every reviewed complaint.
* **Duplicates** – 8,000 synthetic pairs: the same person registered twice with the differences seen at
  registration desks (spelling variants and aliases, token order, a missing or reformatted phone, a
  different shelter, age ±3, size ±1) against pairs of different people, 60 % of them hard negatives
  (same block, shared family name or phone, same size). Training accuracy 97 %.
* **Damage** – 900 procedurally generated shelter photos (open sky, mud, debris, lighting) whose true
  visible damage is known; R² 0.99 on them. This is a stand-in until field photos are labelled: point
  `train_damage()` at a folder of real photos with their grades and retrain, nothing else changes.

`rules.json` is an export of the Laravel `config/duplicates.php`, `config/forecast.php`, `config/triage.php`
and `config/damage.php` files, so both sides agree. Regenerate it after changing a config file:

```powershell
php artisan tinker --execute="file_put_contents(base_path('ml-service/rules.json'), json_encode(['duplicates' => ['points' => config('duplicates.points'), 'name_floor' => config('duplicates.name_floor'), 'age_tolerance' => config('duplicates.age_tolerance'), 'threshold' => config('duplicates.threshold'), 'name_aliases' => config('duplicates.name_aliases')], 'forecast' => ['alpha' => config('forecast.alpha'), 'beta' => config('forecast.beta')], 'triage' => ['categories' => collect(config('triage.categories'))->map(fn ($c) => ['default_urgency' => $c['default_urgency'], 'keywords' => array_values(array_unique($c['keywords']))])->all(), 'urgency_keywords' => collect(config('triage.urgency_keywords'))->map(fn ($k) => array_values(array_unique($k)))->all(), 'sensitive' => config('triage.sensitive')], 'damage' => ['points' => config('damage.points'), 'exposure' => config('damage.exposure'), 'grades' => config('damage.grades')]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));"
```

## Tests

```powershell
pip install -r requirements-dev.txt
python -m pytest
```

Eight tests call the four endpoints through FastAPI's test client: duplicate pairs above and below
the threshold with evidence that adds up to the score, forecasts that follow the trend and handle empty
or short series, Bangla / English / romanised complaints, urgency words, photos that move the score
within bounds and unusable photos, the checklist score mirroring the PHP rules, and the rule fallback
when no model file is present.

## Replacing a model

Each endpoint is a plain function (`score_pair`, `holt_fitted`, `triage`, `photo_adjustment_model`)
with a stable request/response shape and a rule fallback. A better model (a transformer for the
complaints, a convolutional network for the photos) replaces the function body or the `train.py`
step; the Laravel side does not change.
