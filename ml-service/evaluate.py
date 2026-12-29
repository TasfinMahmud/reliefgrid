"""
Measure the ML service's models on data they were not trained on, next to the rules they replace.

    python evaluate.py            # prints the report, writes models/metrics.json and MODEL_CARD.md

What is measured
----------------
* Triage (Feature 10)
    - grouped 5-fold cross-validation on data/complaints.csv: the model is retrained five times, each time
      without one fifth of the complaints; a complaint and its versions in the other two writing systems
      are always held out together, so the score is for wording the model has never seen in any language;
    - data/complaints_dev.csv: complaints used while the model was developed (looked at many times);
    - data/complaints_test.csv: complaints written after the model was frozen and scored once.
* Duplicates (Feature 4): simulated registers built from names that never occur in training, scored on
  every candidate pair the application would compare (real duplicates about 1 in 380 pairs).
* Forecast (Feature 6): weekly series of several shapes; the last two weeks are hidden, forecast and
  compared with what "happened".
* Damage (Feature 13): generated photos the model has not seen, and the adjustment it would propose.
"""
from __future__ import annotations

import base64
import csv
import json
import random
import sys
from collections import defaultdict
from datetime import date
from pathlib import Path

import numpy as np
from sklearn.metrics import average_precision_score, f1_score, mean_absolute_error, r2_score
from sklearn.model_selection import GroupKFold

HERE = Path(__file__).parent
sys.path.insert(0, str(HERE))
import forecasting  # noqa: E402
import main  # noqa: E402
import train  # noqa: E402

RANK = {"low": 0, "normal": 1, "high": 2, "critical": 3}
SENSITIVE = set(main.RULES["triage"]["sensitive"])


# ---------------------------------------------------------------------------
# Triage
# ---------------------------------------------------------------------------

def read_complaints(name: str) -> list[dict[str, str]]:
    path = HERE / "data" / name
    if not path.exists():
        return []
    with path.open(encoding="utf-8") as f:
        return list(csv.DictReader(f))


def language_of(row: dict[str, str]) -> str:
    return row.get("language") or {0: "en", 1: "bn", 2: "ro"}[train.corpus.language_index(row["text"])]


def predict_complaints(rows: list[dict[str, str]], model: dict | None) -> list[dict]:
    """main.triage() with the given model (None = the keyword rules)."""
    saved = main.MODEL["triage"]
    main.MODEL["triage"] = model
    try:
        return [main.triage(r["text"]) for r in rows]
    finally:
        main.MODEL["triage"] = saved


def triage_metrics(rows: list[dict[str, str]], predictions: list[dict]) -> dict:
    truth = [r["category"] or "none" for r in rows]
    predicted = [p["category"] or "none" for p in predictions]
    by_language: dict[str, list[bool]] = defaultdict(list)
    for r, t, p in zip(rows, truth, predicted):
        by_language[language_of(r)].append(t == p)
    sensitive_truth = [t in SENSITIVE for t in truth]
    sensitive_predicted = [bool(p["sensitive"]) for p in predictions]
    tp = sum(a and b for a, b in zip(sensitive_truth, sensitive_predicted))
    urgency = [(RANK[p["urgency"]], RANK[r["urgency"] or "normal"]) for p, r in zip(predictions, rows)]
    critical = [(p, t) for p, t in urgency if t == RANK["critical"]]
    return {
        "complaints": len(rows),
        "accuracy": round(float(np.mean([t == p for t, p in zip(truth, predicted)])), 3),
        "macro_f1": round(float(f1_score(truth, predicted, average="macro")), 3),
        "accuracy_by_language": {k: round(sum(v) / len(v), 3) for k, v in sorted(by_language.items())},
        "sensitive_recall": round(tp / max(1, sum(sensitive_truth)), 3),
        "sensitive_precision": round(tp / max(1, sum(sensitive_predicted)), 3),
        "urgency_exact": round(float(np.mean([p == t for p, t in urgency])), 3),
        "urgency_under_triaged": round(float(np.mean([p < t for p, t in urgency])), 3),
        "critical_recall": round(float(np.mean([p == t for p, t in critical])), 3) if critical else None,
    }


def evaluate_triage() -> dict:
    labelled = train.labelled_complaints()
    out: dict = {"labelled": len(labelled)}

    # grouped cross-validation: retrain without each fold
    predictions: list[dict | None] = [None] * len(labelled)
    for train_index, test_index in GroupKFold(5).split(labelled, groups=[r["group"] for r in labelled]):
        model = train.fit_triage([labelled[i] for i in train_index])
        for i, p in zip(test_index, predict_complaints([labelled[i] for i in test_index], model)):
            predictions[i] = p
    out["cross_validation"] = {"model": triage_metrics(labelled, predictions), "rules": triage_metrics(labelled, predict_complaints(labelled, None))}

    shipped = main.load_model("triage")
    for key, name in (("development", "complaints_dev.csv"), ("test", "complaints_test.csv")):
        rows = read_complaints(name)
        if rows:
            model_predictions = predict_complaints(rows, shipped)
            out[key] = {"model": triage_metrics(rows, model_predictions), "rules": triage_metrics(rows, predict_complaints(rows, None)),
                        "misses": [{"text": r["text"], "expected": r["category"] or "none", "predicted": p["category"] or "none"}
                                   for r, p in zip(rows, model_predictions) if (r["category"] or "none") != (p["category"] or "none")]}
            # the language label (a rule shared with the PHP side, no model)
            expected = {"en": "en", "bn": "bn", "ro": "bn-latn"}
            detected = [main.detect_language(r["text"], main.RULES["triage"]) for r in rows]
            out[key]["language"] = {"complaints": len(rows), "correct": sum(1 for r, d in zip(rows, detected) if d == expected[language_of(r)])}
    return out


# ---------------------------------------------------------------------------
# Duplicates
# ---------------------------------------------------------------------------

def precision_recall(flagged: np.ndarray, labels: np.ndarray) -> dict:
    tp = int((flagged & (labels == 1)).sum())
    precision = tp / max(1, int(flagged.sum()))
    recall = tp / max(1, int((labels == 1).sum()))
    return {"flagged": int(flagged.sum()), "true_duplicates_found": tp, "precision": round(precision, 3), "recall": round(recall, 3),
            "f1": round(2 * precision * recall / (precision + recall), 3) if precision + recall else 0.0}


def evaluate_duplicates() -> dict:
    model = main.load_model("duplicates")
    x, y, raw = train.duplicate_dataset(list(range(300, 308)), train.FIRST_UNSEEN, train.LAST_UNSEEN)
    threshold = main.RULES["duplicates"]["threshold"]
    rules = np.array([train.rule_score(f) for f in raw])
    probability = model["model"].predict_proba(x)[:, 1]
    scores = np.array([main.calibrated_score(float(p), model["cutoff"], model["threshold"]) for p in probability])
    return {
        "registers": 8, "households_per_register": 250, "candidate_pairs": int(len(y)), "duplicates": int(y.sum()), "threshold": threshold,
        "model": precision_recall(scores >= threshold, y) | {"pr_auc": round(float(average_precision_score(y, probability)), 3)},
        "rules": precision_recall(rules >= threshold, y) | {"pr_auc": round(float(average_precision_score(y, rules)), 3)},
    }


# ---------------------------------------------------------------------------
# Forecast
# ---------------------------------------------------------------------------

def series_families(seed: int = 2026, per_family: int = 40) -> dict[str, list[list[float]]]:
    rng = random.Random(seed)
    families: dict[str, list[list[float]]] = defaultdict(list)
    for _ in range(per_family):
        n = rng.randint(10, 20)
        base = rng.uniform(40, 400)
        noise = lambda scale=0.08: rng.gauss(0, base * scale)  # noqa: E731
        families["steady"].append([max(0.0, base + noise()) for _ in range(n)])
        slope = base * rng.uniform(0.03, 0.08)
        families["growing"].append([max(0.0, base + slope * i + noise()) for i in range(n)])
        families["shrinking"].append([max(0.0, base * 2 - slope * i + noise()) for i in range(n)])
        low = base * rng.uniform(0.05, 0.2)
        phase = rng.randint(0, 1)
        families["every second week"].append([max(0.0, (base if (i + phase) % 2 == 0 else low) + noise(0.05)) for i in range(n)])
        jump = rng.randint(n // 2, n - 4)
        families["new arrivals (step up)"].append([max(0.0, (base if i < jump else base * rng.uniform(1.5, 2.2)) + noise()) for i in range(n)])
        families["noisy"].append([max(0.0, base + noise(0.3)) for _ in range(n)])
    return families


def evaluate_forecast(horizon_weeks: float = 2.0) -> dict:
    alpha, beta = main.RULES["forecast"]["alpha"], main.RULES["forecast"]["beta"]
    out: dict = {"horizon_weeks": horizon_weeks, "families": {}}
    totals: dict[str, list[float]] = defaultdict(list)
    chosen: dict[str, int] = defaultdict(int)
    for family, series in series_families().items():
        errors: dict[str, list[float]] = defaultdict(list)
        for y in series:
            history, future = y[:-2], y[-2:]
            actual = sum(future)
            selected = forecasting.forecast_series(history, horizon_weeks, alpha, beta)
            for method in selected["method"].split("+"):
                chosen[method] += 1
            candidates = {
                "selected": selected["forecast"],
                "fixed rule": forecasting.holt_fixed(history, horizon_weeks, alpha, beta)["forecast"],
                "last four weeks": forecasting._mean4(history, horizon_weeks)["forecast"],
                "fitted Holt": (forecasting._statsmodels("holt")(history, horizon_weeks) or {"forecast": float("nan")})["forecast"],
            }
            for name, value in candidates.items():
                errors[name].append(abs(value - actual) / max(1.0, actual) * 100)   # % of what was actually handed over
                totals[name].append(errors[name][-1])
        out["families"][family] = {name: round(float(np.nanmean(v)), 1) for name, v in errors.items()}
    out["overall"] = {name: round(float(np.nanmean(v)), 1) for name, v in totals.items()}
    out["series"] = len(totals["selected"])
    out["methods_chosen"] = dict(sorted(chosen.items(), key=lambda kv: -kv[1]))
    return out


# ---------------------------------------------------------------------------
# Damage
# ---------------------------------------------------------------------------

def checklist_scoring(score: float) -> dict:
    """A checklist whose score is `score` (0–100), built from the application's own point table."""
    points = main.RULES["damage"]["points"]
    answers = {"floor": "intact", "structure": "stable", "water": "dry", "exposure": "none"}
    walls = points["roof_damage_pct"] + points["wall_damage_pct"]
    rest = score
    for field, option in (("structure", "collapsing"), ("floor", "washed_out"), ("water", "flooded")):
        if rest > walls:
            answers[field] = option
            rest -= points[field][option]
    pct = max(0.0, min(100.0, rest / walls * 100))
    return {"roof_damage_pct": pct, "wall_damage_pct": pct, **answers}


def evaluate_damage(photos: int = 400) -> dict:
    model = main.load_model("damage")
    x, y = train.damage_dataset(seed=99, photos=photos)
    predicted = model["model"].predict(x)
    # the adjustment for a checklist that scores 40 points under / the same as / 40 points over what the photo shows
    rng = random.Random(5)
    moves = {"checklist understates": [], "checklist matches": [], "checklist overstates": []}
    drawn = set_aside = 0
    for _ in range(150):
        data, visible = train.synthetic_photo(rng)
        photo = main.Photo(name="p.jpg", content=base64.b64encode(data).decode())
        drawn += 1
        if not main.damage(main.DamageRequest(checklist={}, photos=[photo]))["usable_photos"]:
            set_aside += 1          # the service does not judge a picture that is too dark or too flat
            continue
        for label, target in (("checklist understates", visible - 40), ("checklist matches", visible), ("checklist overstates", visible + 40)):
            if not 0 <= target <= 100:
                continue
            checklist = checklist_scoring(target)
            assert abs(main.checklist_score(checklist) - target) < 0.2, (target, checklist)
            moves[label].append(main.damage(main.DamageRequest(checklist=checklist, photos=[photo]))["adjustment"])
    return {
        "photos": photos, "r2": round(float(r2_score(y, predicted)), 3), "mean_abs_error": round(float(mean_absolute_error(y, predicted)), 1),
        "adjustment_limit": main.PHOTO_LIMIT,
        "mean_adjustment": {k: round(float(np.mean(v)), 1) for k, v in moves.items() if v},
        "adjustment_cases": {k: len(v) for k, v in moves.items()},
        "set_aside": {"photos": drawn, "too_dark_or_flat": set_aside},
    }


# ---------------------------------------------------------------------------
# Report
# ---------------------------------------------------------------------------

def pct(value: float | None) -> str:
    return "—" if value is None else f"{value * 100:.0f}%"


def triage_table(result: dict) -> str:
    rows = ["| Data | Complaints | | Category correct | Macro F1 | English | Bangla | Romanised | Restricted cases found | Under-triaged |",
            "|------|-----------:|---|-----------------:|---------:|--------:|-------:|----------:|-----------------------:|--------------:|"]
    labels = {"cross_validation": "Cross-validation (wording unseen in any language)", "development": "Development set", "test": "Test set (scored once)"}
    for key, label in labels.items():
        if key not in result:
            continue
        for who in ("model", "rules"):
            m = result[key][who]
            lang = m["accuracy_by_language"]
            rows.append(f"| {label if who == 'model' else ''} | {m['complaints'] if who == 'model' else ''} | {'model' if who == 'model' else 'keyword rules'} | {pct(m['accuracy'])} | {m['macro_f1']:.2f} | "
                        f"{pct(lang.get('en'))} | {pct(lang.get('bn'))} | {pct(lang.get('ro'))} | {pct(m['sensitive_recall'])} | {pct(m['urgency_under_triaged'])} |")
    return "\n".join(rows)


def model_card(metrics: dict) -> str:
    t, d, f, g = metrics["triage"], metrics["duplicates"], metrics["forecast"], metrics["damage"]
    families = "\n".join(f"| {name} | {v['selected']}% | {v['fixed rule']}% | {v['last four weeks']}% | {v['fitted Holt']}% |" for name, v in f["families"].items())
    chosen = ", ".join(f"{forecasting.LABELS[k]} {v}×" for k, v in f["methods_chosen"].items())
    test_note = ("" if "test" in t else "\n> The test set (`data/complaints_test.csv`) has not been written yet.\n")
    language_note = " and ".join(f"{t[k]['language']['correct']} of {t[k]['language']['complaints']} right on the {name}"
                                 for k, name in (("development", "development set"), ("test", "test set")) if k in t)
    return f"""# Model card – ReliefGrid ML service

Generated by `python evaluate.py` on {metrics['generated']}; the numbers below are measured, not typed in.
Rerun it after retraining (`python train.py`).

**Read this first.** No labelled data from a real settlement exists for any of these tasks. The models are
trained on text the team wrote, on generated examples and on simulations, as described for each model. They
show that the pipeline works end to end and how much better than the fixed rules a learned model can be on
that kind of data. They are **not validated on field data** and every result stays a suggestion that a person
confirms in the application.

## Complaint triage (Feature 10)

*Model:* TF-IDF of character n-grams of the text and of its romanised form (Bangla script is transliterated,
so a complaint in Bangla script and the same words typed in Latin letters share features), word n-grams and
keyword counts from the reviewers' lexicon → multinomial logistic regression for the category, a second one
for the urgency. A complaint is restricted when staff conduct or safety is the predicted category **or** their
joint probability reaches {metrics['triage_settings']['sensitive_threshold']:.0%}. The category default and explicit urgency words are a floor for the
urgency. Below {metrics['triage_settings']['min_confidence']:.0%} confidence the keyword rule decides; "not a complaint" leaves the category empty.

*Training data:* {t['labelled']} labelled complaints in `data/complaints.csv` (written by the team in Bangla,
English and romanised Bangla, plus the seeded demo complaints), light variations of them, and
{train.GENERATED_PER_CATEGORY} sentences per category generated from an aligned three-language vocabulary (`corpus.py`).

{triage_table(t)}
{test_note}
*Restricted cases found* = share of staff-conduct and safety complaints that were marked restricted.
*Under-triaged* = share of complaints given a lower urgency than the label.

*Language label:* Bangla, English or Bangla typed in Latin letters is decided by a word rule shared with the
PHP side, not by a model: {language_note}.

*Limits:* all complaints were written by the same small team, so real complaints will differ more than the
test set does; mixed-language messages, dialect (Chittagonian, Rohingya) and very short messages are weak
spots. Append reviewers' corrections to `data/complaints.csv` and retrain – that is the intended way to improve it.

## Duplicate households (Feature 4)

*Model:* logistic regression on the comparison of two profiles (phone, name similarity with spelling variants
collapsed, shelter, block, age, size, and the name similarity combined with each of them). The decision cutoff
is tuned on separate registers and mapped to the application's score threshold of {d['threshold']}. The score is explained
signal by signal: how much the model's evidence drops when that signal is removed.

*Training data:* simulated registers of 250 households in which 12% are registered a second time with the
differences seen at registration desks; relatives sharing a phone and families sharing a shelter are
included as look-alikes that are not duplicates.

*Test:* {d['registers']} registers built from names that never occur in training – {d['candidate_pairs']:,} candidate pairs,
{d['duplicates']} of them real duplicates.

| | Pairs flagged | Duplicates found | Precision | Recall | F1 |
|---|---:|---:|---:|---:|---:|
| model | {d['model']['flagged']} | {d['model']['true_duplicates_found']} of {d['duplicates']} | {pct(d['model']['precision'])} | {pct(d['model']['recall'])} | {d['model']['f1']:.2f} |
| point rules | {d['rules']['flagged']} | {d['rules']['true_duplicates_found']} of {d['duplicates']} | {pct(d['rules']['precision'])} | {pct(d['rules']['recall'])} | {d['rules']['f1']:.2f} |

*Limits:* the simulation encodes our assumptions about how re-registrations differ; a real register will
have other patterns (shared names are far more common, ages are often estimates). A reviewer confirms every flag.

## Demand forecast (Feature 6)

*Model:* for every weekly series several methods are fitted (average of the last four weeks, exponential
smoothing, Holt's linear trend, Holt with damped trend – statsmodels – a two-week cycle average, and the
fixed-parameter Holt of the PHP rule). Each is tested on the series' own recent weeks (rolling-origin
backtest, up to five origins) and the forecasts of the two that did best are averaged. Series shorter than
six weeks use fitted Holt, shorter than four the fixed rule.

*Test:* {f['series']} generated weekly series of six shapes; the last two weeks are hidden and forecast.
Average error as a share of what was actually handed over (lower is better):

| Shape of the series | Service (best two, averaged) | Fixed rule (PHP) | Last four weeks | Fitted Holt only |
|---|---:|---:|---:|---:|
{families}
| **all series** | **{f['overall']['selected']}%** | {f['overall']['fixed rule']}% | {f['overall']['last four weeks']}% | {f['overall']['fitted Holt']}% |

Methods used (two per series): {chosen}.

*Limits:* generated series; real handover history has holidays, stock-outs and cycle changes that none of
these methods know about. The planned entitlements remain the floor of every recommendation in the application.

## Shelter damage in photos (Feature 13)

*Model:* gradient-boosted regression from picture statistics (share of open sky, of mud colours, debris
texture, brightness, contrast) to the damage visible in a photo (0–100). The checklist score stays the base
of the grade; the photos move it by {metrics['damage_settings']['weight']} point per point of difference, never by more than ±{g['adjustment_limit']:.0f}.

*Training data:* 900 procedurally drawn photos whose visible damage is known. **This is a stand-in**: there
is no set of graded shelter photos, and drawn pictures are far simpler than real ones.

*Test:* {g['photos']} drawn photos the model has not seen: R² {g['r2']}, mean error {g['mean_abs_error']} points.
Mean adjustment when the checklist scores 40 points under what the photo shows {g['mean_adjustment'].get('checklist understates', 0):+.1f}, the same
{g['mean_adjustment'].get('checklist matches', 0):+.1f}, 40 points over {g['mean_adjustment'].get('checklist overstates', 0):+.1f} (the full correction would be ±{main.PHOTO_WEIGHT * 40:.0f}).
Of the {g['set_aside']['photos']} photos drawn for this comparison, {g['set_aside']['too_dark_or_flat']} were set aside as too dark or too flat to judge; those leave the checklist score alone.

*Limits:* do not read the R² as accuracy on real photos. With graded field photos, replace
`train.damage_dataset()` by a loader of those photos and retrain; nothing else changes.
"""


def run() -> dict:
    metrics = {
        "generated": date.today().isoformat(),
        "triage_settings": {"sensitive_threshold": train.SENSITIVE_THRESHOLD, "min_confidence": main.MIN_CONFIDENCE},
        "damage_settings": {"weight": main.PHOTO_WEIGHT},
    }
    print("evaluating triage (retrains five times) …", flush=True)
    metrics["triage"] = evaluate_triage()
    print("evaluating duplicates …", flush=True)
    metrics["duplicates"] = evaluate_duplicates()
    print("evaluating forecast …", flush=True)
    metrics["forecast"] = evaluate_forecast()
    print("evaluating damage …", flush=True)
    metrics["damage"] = evaluate_damage()
    return metrics


if __name__ == "__main__":
    result = run()
    (HERE / "models" / "metrics.json").write_text(json.dumps(result, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    card = model_card(result)
    (HERE / "MODEL_CARD.md").write_text(card, encoding="utf-8")
    print()
    print(card)
