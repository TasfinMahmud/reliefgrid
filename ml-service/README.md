# ReliefGrid ML service (optional)

A small Python FastAPI service that the Laravel application can call for its four AI-assisted
features. It is **optional**: every feature has the same model implemented in PHP and uses it when
the service is not configured or does not answer.

| Endpoint | Used by | What it does |
|----------|---------|--------------|
| `POST /duplicates` | Feature 4 – Duplicate and anomaly detection | scores pairs of household profiles (phone, Jaro–Winkler name similarity with spelling variants collapsed, shelter, block, age, size) and returns the score with its signals |
| `POST /forecast` | Feature 6 – Demand forecasting | Holt's linear exponential smoothing of weekly handover series; returns level, trend and the forecast for the horizon |
| `POST /triage` | Feature 10 – Complaint triage | language (Bangla / English / mixed), category with keyword evidence and confidence, urgency, restriction flag for a complaint text |
| `POST /damage` | Feature 13 – Damage severity grading | colour and texture statistics of each shelter photo (sky, mud, debris texture, brightness) compared with the assessor's checklist; returns a score adjustment bounded to ±15 points with its reasons, which the Laravel side shows as a driver |

The rules (weights, thresholds, keyword lists) are read from `rules.json`, which is an export of the
Laravel `config/duplicates.php`, `config/forecast.php` and `config/triage.php` files, so both sides agree.
Regenerate it after changing a config file:

```powershell
php artisan tinker --execute="file_put_contents(base_path('ml-service/rules.json'), json_encode(['duplicates' => ['points' => config('duplicates.points'), 'name_floor' => config('duplicates.name_floor'), 'age_tolerance' => config('duplicates.age_tolerance'), 'threshold' => config('duplicates.threshold'), 'name_aliases' => config('duplicates.name_aliases')], 'forecast' => ['alpha' => config('forecast.alpha'), 'beta' => config('forecast.beta')], 'triage' => ['categories' => collect(config('triage.categories'))->map(fn ($c) => ['default_urgency' => $c['default_urgency'], 'keywords' => array_values(array_unique($c['keywords']))])->all(), 'urgency_keywords' => collect(config('triage.urgency_keywords'))->map(fn ($k) => array_values(array_unique($k)))->all(), 'sensitive' => config('triage.sensitive')]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));"
```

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

Open <http://127.0.0.1:8100/docs> for the interactive API documentation. The forecast page, the review queue
the triage inbox and the damage assessment show which method produced a result ("ML service" or the local rules).

The `/damage` thresholds (sky, debris and mud fractions, unusable-photo limits) are constants at the top of
the endpoint in `main.py`; `pillow` is needed only for this endpoint.

## Replacing a model

Each endpoint is a plain function (`score_pair`, `holt`, `triage`, `photo_adjustment`) with a stable request/response shape.
A trained model (for example a classifier fitted on the reviewers' corrections exported from
`complaint_intakes`) replaces the function body; the Laravel side does not change.
