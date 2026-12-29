# ReliefGrid ML service (optional)

A small Python FastAPI service that the Laravel application calls for its four AI-assisted features.
It is **optional**: every feature has explainable rules in PHP and uses them when the service is not
configured or does not answer, so no screen and no PHP test depends on it.

| Endpoint | Used by | What answers | Fallback inside the service |
|----------|---------|--------------|-----------------------------|
| `POST /duplicates` | Feature 4 – Duplicate and anomaly detection | logistic regression on the comparison of two household profiles; the score is calibrated to the application's threshold of 55 and explained signal by signal | the PHP point table |
| `POST /forecast` | Feature 6 – Demand forecasting | six forecasting methods (statsmodels and simple averages) are tested on each series' own recent weeks and the two best are averaged | Holt with the fixed alpha / beta of `config/forecast.php` |
| `POST /triage` | Feature 10 – Complaint triage | TF-IDF + logistic regression for category and urgency across Bangla, English and Bangla typed in Latin letters; restricts likely protection cases | the keyword rules |
| `POST /damage` | Feature 13 – Damage severity grading | gradient-boosted regressor from picture statistics to the damage visible in the photos, compared with the checklist score (never more than ±15 points) | threshold rules on the same statistics |

Every response names what produced it (`"model": "sklearn-logreg"`, `"statsmodels-backtest"`,
`"sklearn-gradient-boosting"` or `"rules"`). The Laravel pages show it: "scored by the ML service" on a
duplicate flag, a "Forecast model" line in the forecast drivers, "ML service" with the probability per
category on a complaint, "checklist + photo model" on a damage grade.

**How good are the models?** [`MODEL_CARD.md`](MODEL_CARD.md) has the measured results and the limits.
In short, on data the models were not trained on:

| Task | Model | Rules it replaces |
|------|-------|-------------------|
| Complaint category (115 test complaints, scored after the model was frozen) | 78% correct | 44% |
| Protection cases marked restricted (same test set) | 83% found | 23% |
| Duplicate households found (8 simulated registers, names unseen in training) | 96%, at 94% precision | 74%, at 95% precision |
| Forecast error (240 generated series, last two weeks hidden) | 11.3% of actual demand | 16.6% |

There is no labelled data from a real settlement. The complaints were written by the team, the registers,
series and photos are generated, and the photo model in particular is a stand-in. Read the numbers as
"better than the fixed rules on this kind of data", not as accuracy in the field.

## Run it

**Windows:** double-click `START-ML-SERVICE.cmd`. The first run needs Python 3.10 or newer and an internet
connection; it creates `ml-service\.venv`, installs the packages and starts the service on port 8100.
Every run also

* retrains a model whose file does not fit the installed scikit-learn (about 15 seconds for all three), and
* writes `ML_SERVICE_URL=http://127.0.0.1:8100` into the Laravel `.env` if that line is empty.

Leave the window open while you use ReliefGrid. When it is closed, the application goes back to its own
rules by itself (after a failed connection it leaves the service alone for a minute), so the line in `.env`
can stay. The PHP tests never call the service, whatever `.env` says.

**macOS / Linux:** `./start-ml-service.sh` does the same.

By hand:

```powershell
cd ml-service
python -m venv .venv
.venv\Scripts\activate          # macOS/Linux: source .venv/bin/activate
pip install -r requirements.txt
python train.py --if-needed
uvicorn main:app --port 8100
```

and in the Laravel `.env`: `ML_SERVICE_URL=http://127.0.0.1:8100`.

<http://127.0.0.1:8100/> reports which models are loaded (and why one is not);
<http://127.0.0.1:8100/docs> is the interactive API documentation.

To see it in the application, seed with the service running (`php artisan migrate:fresh --seed`): the two
duplicate flags, the forecast, the ten complaints and the five damage grades of the demo are then produced by
the service. Without it the same pages show the results of the PHP rules.

## Files

| File | What it is |
|------|------------|
| `main.py` | the four endpoints; loads `models/*.joblib`, falls back to the rules per model |
| `features.py` | feature engineering shared by training and serving: text cleaning, Bangla to Latin transliteration, keyword counts, comparison of two profiles, picture statistics, language label |
| `forecasting.py` | the forecasting methods, the rolling backtest and the choice of the two best |
| `train.py` | trains the three stored models (deterministic) |
| `evaluate.py` | measures all four on held-out data and writes `MODEL_CARD.md` and `models/metrics.json` |
| `corpus.py` | aligned English / Bangla / romanised vocabulary that generates training sentences |
| `data/complaints.csv` | 362 labelled complaints for training (written by the team, plus the seeded demo complaints) |
| `data/complaints_dev.csv` | 115 complaints used while developing the model |
| `data/complaints_test.csv` | 115 complaints written after the model was frozen; do not tune on it |
| `rules.json` | the application's point tables and keyword lists, exported from `config/*.php` |
| `link_laravel.py` | sets `ML_SERVICE_URL` in `../.env` when it is empty |
| `test_service.py` | 16 tests of the endpoints and helpers |

## Training and evaluation

The trained models are committed in `models/`, stamped with the scikit-learn release that wrote them. A
model file is only used with that release (a pickle read by another release can fail in the middle of a
request), otherwise the endpoint answers with the rules and `GET /` says why. `python train.py --if-needed`
retrains exactly those; the launcher runs it on every start.

```powershell
python train.py          # all three models, about 15 seconds
python evaluate.py       # about two minutes; rewrites MODEL_CARD.md and models/metrics.json
```

What each model is trained on:

* **Triage** – the 362 labelled complaints, light variations of them and 500 sentences per category generated
  from the aligned vocabulary in `corpus.py`. Bangla script is transliterated, so a complaint in Bangla
  script and the same words typed in Latin letters share features. **To improve it, append reviewers'
  corrections** (text, category, urgency) to `data/complaints.csv` and retrain; the triage inbox keeps the
  corrected category of every reviewed complaint.
* **Duplicates** – simulated registers of 250 households in which 12% are registered a second time with the
  differences seen at registration desks (spelling, name order, a missing or reformatted phone, another
  shelter, age and size slightly off), with relatives sharing a phone and families sharing a shelter as
  look-alikes. The cutoff is tuned on separate registers and mapped to the score 55 the application uses.
* **Damage** – 900 drawn shelter photos (open sky, mud, debris, lighting, saved at different sizes and JPEG
  qualities) whose visible damage is known. A stand-in until graded field photos exist: replace
  `train.damage_dataset()` by a loader of real photos and retrain, nothing else changes.
* **Forecast** – nothing is stored; the methods are fitted to each series at request time.

How the evaluation avoids flattering itself: the English, Bangla and romanised versions of a complaint are
always held out together in cross-validation; the test set was written after the model was frozen; duplicate
registers for testing use names that never occur in training; forecast series are generated with a seed the
method choice never saw; photos are drawn with a different seed.

## Keeping the rules in step with the application

`rules.json` is an export of `config/duplicates.php`, `config/forecast.php`, `config/triage.php` and
`config/damage.php`. After changing one of them:

```powershell
php artisan ml:export-rules      # writes ml-service/rules.json
python train.py                  # the keyword lists are model features
```

`php artisan ml:export-rules --check` only reports whether the file is up to date, and the Laravel test
suite fails when it is not (`MlRulesExportTest`).

## Tests

```powershell
pip install -r requirements-dev.txt
python -m pytest
```

Sixteen tests call the endpoints through FastAPI's test client: duplicate pairs above and below the
threshold with evidence that adds up to the score, relatives sharing a phone, forecasts that follow a trend,
recognise a two-week cycle and handle empty series, complaints in the three ways of writing, protection cases
worded without keywords, the language label, urgency words, photos that move the score within bounds and
read alike at any size, the checklist score mirroring the PHP rules, the rule fallback without model files,
the scikit-learn release check on model files and the `.env` helper of the launcher.
