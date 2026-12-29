"""
ReliefGrid ML service (Sprints 3 and 4) – optional companion to the Laravel application.

Four endpoints serve the AI-assisted features. Each has a trained or fitted model (scikit-learn /
statsmodels, see train.py, forecasting.py and MODEL_CARD.md) and the same explainable rules the PHP code
uses as a fallback, so the application behaves sensibly with or without this service, and with or without
the model files:

  POST /duplicates  – score pairs of household profiles (Feature 4)
                      logistic regression on the pair's comparison features, explained signal by signal;
                      the PHP point table as fallback
  POST /forecast    – weekly handover series → level, trend, forecast (Feature 6)
                      several methods fitted per series (statsmodels), the best one chosen by backtest;
                      Holt with fixed smoothing as fallback
  POST /triage      – language, category, urgency and restriction of a complaint (Feature 10)
                      TF-IDF + logistic regression across Bangla, English and romanised Bangla;
                      keyword rules as fallback
  POST /damage      – damage visible in shelter photos vs the assessor's checklist (Feature 13)
                      gradient boosting on picture statistics; threshold rules as fallback

Run:  pip install -r requirements.txt && uvicorn main:app --port 8100      (Windows: START-ML-SERVICE.cmd)
Then set ML_SERVICE_URL=http://127.0.0.1:8100 in the Laravel .env.

Every response says which model produced it ("model": "sklearn-logreg" / "rules" …), and the
Laravel side records "ml-service" as the method next to the result.
"""
from __future__ import annotations

import base64
import json
import math
from pathlib import Path
from typing import Any

from fastapi import FastAPI
from pydantic import BaseModel, Field

import forecasting
from features import (
    SIGNAL_NEUTRAL,
    contains,
    detect_language,
    normalise_phone,
    normalise_text,
    pair_features,
    pair_vector,
    photo_features,
    read_model,
)

HERE = Path(__file__).parent
RULES = json.loads((HERE / "rules.json").read_text(encoding="utf-8"))

app = FastAPI(title="ReliefGrid ML service", version="0.5.0")


MODEL_NOTES: dict[str, str] = {}


def load_model(name: str) -> dict[str, Any] | None:
    """A trained model from models/<name>.joblib, or None (= use the rules) with the reason in MODEL_NOTES."""
    model, why_not = read_model(HERE / "models" / f"{name}.joblib")
    MODEL_NOTES.pop(name, None)
    if model is None:
        MODEL_NOTES[name] = f"{why_not} – run `python train.py`"
    return model


MODEL = {"triage": load_model("triage"), "duplicates": load_model("duplicates"), "damage": load_model("damage")}

# ---------------------------------------------------------------------------
# Feature 4 – duplicate scoring
# ---------------------------------------------------------------------------

class Profile(BaseModel):
    id: int | None = None
    code: str | None = None
    head_name: str = ""
    phone: str | None = None
    block_id: int | None = None
    shelter: str | None = None
    age: int | None = None
    size: int | None = None
    shelter_label: str | None = None        # the two labels are only used to word the evidence
    block_code: str | None = None


class Pair(BaseModel):
    a: Profile
    b: Profile


class DuplicatesRequest(BaseModel):
    pairs: list[Pair]


SIGNAL_KEYS = {"Same phone number": "phone", "Same head of household name": "name", "Similar head of household name": "name",
               "Same shelter number": "shelter", "Same block": "block", "Head of household age matches": "age", "Same household size": "size"}


def rule_signals(a: Profile, b: Profile, f: dict[str, float]) -> list[dict[str, Any]]:
    """The PHP rules' point table, used as the fallback score and as the plain-language evidence."""
    rules = RULES["duplicates"]
    p = rules["points"]
    signals: list[dict[str, Any]] = []
    if f["phone_match"]:
        signals.append({"signal": "Same phone number", "detail": normalise_phone(a.phone), "points": p["phone"]})
    if f["name_floor"]:
        floor = rules["name_floor"]
        pts = round(p["name"] * (f["name_sim"] - floor) / (1 - floor), 1)
        signals.append({"signal": "Same head of household name" if f["name_exact"] else "Similar head of household name",
                        "detail": f'"{a.head_name}" vs "{b.head_name}" ({round(f["name_sim"] * 100)}% similar)', "points": pts})
    if f["shelter_match"]:
        signals.append({"signal": "Same shelter number", "detail": a.shelter_label or a.shelter, "points": p["shelter"]})
    if f["block_match"]:
        signals.append({"signal": "Same block", "detail": a.block_code or b.block_code or "same block", "points": p["block"]})
    if f["age_close"]:
        signals.append({"signal": "Head of household age matches", "detail": f"{a.age} vs {b.age}", "points": p["age"]})
    if f["size_match"]:
        signals.append({"signal": "Same household size", "detail": str(a.size), "points": p["size"]})
    return signals


def calibrated_score(probability: float, cutoff: float, threshold: float) -> float:
    """Map the model's probability to the 0–100 score so that its decision cutoff lands on the application's threshold."""
    if probability < cutoff:
        return round(threshold * probability / cutoff, 1)
    return round(threshold + (100 - threshold) * (probability - cutoff) / (1 - cutoff), 1)


def explain(model: dict[str, Any], f: dict[str, float], signals: list[dict[str, Any]], score: float, logit: float) -> list[dict[str, Any]]:
    """
    The score shared over the signals: how much the model's evidence drops when one signal is taken
    away, scaled so that the points still add up to the score.
    """
    if not signals:
        return signals
    without = [pair_vector({**f, **SIGNAL_NEUTRAL[SIGNAL_KEYS[s["signal"]]]}) for s in signals]
    drops = [max(0.0, logit - float(v)) for v in model["model"].decision_function(without)]
    total = sum(drops)
    return [dict(s, points=round(score * d / total, 1) if total else round(score / len(signals), 1)) for s, d in zip(signals, drops)]


def score_pairs(pairs: list[Pair]) -> list[dict[str, Any]]:
    features = [pair_features(pair.a.model_dump(), pair.b.model_dump(), RULES["duplicates"]) for pair in pairs]
    signals = [rule_signals(pair.a, pair.b, f) for pair, f in zip(pairs, features)]
    rule_scores = [min(100, round(sum(s["points"] for s in sig), 1)) for sig in signals]
    model = MODEL["duplicates"]
    if not model or "cutoff" not in model or not pairs:
        return [{"score": score, "signals": sig, "model": "rules"} for score, sig in zip(rule_scores, signals)]

    logits = model["model"].decision_function([pair_vector(f) for f in features])    # every pair in one call
    results = []
    for f, sig, rule, logit in zip(features, signals, rule_scores, logits):
        probability = 1 / (1 + math.exp(-float(logit)))
        score = calibrated_score(probability, model["cutoff"], model["threshold"])
        # only pairs near or above the threshold are ever shown to a reviewer, so only those are explained
        explained = explain(model, f, sig, score, float(logit)) if score >= model["threshold"] / 2 else sig
        results.append({"score": score, "signals": explained, "model": "sklearn-logreg", "probability": round(probability, 4), "rule_score": rule})
    return results


def score_pair(a: Profile, b: Profile) -> dict[str, Any]:
    return score_pairs([Pair(a=a, b=b)])[0]


@app.post("/duplicates")
def duplicates(req: DuplicatesRequest) -> dict[str, Any]:
    return {"results": score_pairs(req.pairs)}


# ---------------------------------------------------------------------------
# Feature 6 – demand forecasting
# ---------------------------------------------------------------------------

class Series(BaseModel):
    key: str
    values: list[float]


class ForecastRequest(BaseModel):
    horizon_weeks: float = Field(gt=0)
    series: list[Series]
    alpha: float = 0.5
    beta: float = 0.3


@app.post("/forecast")
def forecast(req: ForecastRequest) -> dict[str, Any]:
    origins = 5 if len(req.series) <= 20 else (3 if len(req.series) <= 40 else 1)   # keep large runs inside the caller's timeout
    return {"results": [{"key": s.key, **forecasting.forecast_series(s.values, req.horizon_weeks, req.alpha, req.beta, origins)} for s in req.series]}


# ---------------------------------------------------------------------------
# Feature 10 – complaint triage
# ---------------------------------------------------------------------------

class Text(BaseModel):
    key: str | int
    text: str


class TriageRequest(BaseModel):
    texts: list[Text]


URGENCY_RANK = {"low": 0, "normal": 1, "high": 2, "critical": 3}
MIN_CONFIDENCE = 0.35


def keyword_evidence(text: str) -> tuple[dict[str, int], dict[str, list[str]], list[str], str | None]:
    """Keyword hits per category and the urgency words found – the rules, also shown as evidence."""
    rules = RULES["triage"]
    hay = normalise_text(text)
    scores: dict[str, int] = {}
    keywords: dict[str, list[str]] = {}
    for category, definition in rules["categories"].items():
        hits = [k for k in dict.fromkeys(k.lower() for k in definition["keywords"]) if contains(hay, k)]
        scores[category] = len(hits)
        if hits:
            keywords[category] = hits
    urgency_hits = [k for level in ("critical", "high") for k in dict.fromkeys(k.lower() for k in rules["urgency_keywords"][level]) if contains(hay, k)]
    total = sum(scores.values())
    return scores, keywords, urgency_hits, (max(scores, key=scores.get) if total else None)


def rule_urgency(category: str | None, urgency_hits: list[str]) -> str:
    rules = RULES["triage"]
    urgency = rules["categories"][category]["default_urgency"] if category else "normal"
    for level in ("critical", "high"):
        if any(h in [k.lower() for k in rules["urgency_keywords"][level]] for h in urgency_hits) and URGENCY_RANK[level] > URGENCY_RANK[urgency]:
            urgency = level
    return urgency


def triage(text: str) -> dict[str, Any]:
    rules = RULES["triage"]
    scores, keywords, urgency_hits, rule_category = keyword_evidence(text)
    model = MODEL["triage"]
    if not model or "sensitive_threshold" not in model or not text.strip():
        total = sum(scores.values())
        category = rule_category
        return {
            "language": detect_language(text, RULES["triage"]), "category": category, "urgency": rule_urgency(category, urgency_hits),
            "sensitive": category in rules["sensitive"] if category else False,
            "confidence": round(scores[category] / total, 2) if total else 0.0,
            "scores": {k: v for k, v in scores.items() if v}, "keywords": keywords, "urgency_hits": urgency_hits, "model": "rules",
        }

    probabilities = dict(zip(model["category"].classes_, (float(p) for p in model["category"].predict_proba([text])[0])))
    ranked = sorted(probabilities.items(), key=lambda kv: -kv[1])
    category, confidence = ranked[0]
    if category == "other":
        category, confidence = None, 0.0            # not a complaint: the reviewer chooses
    elif confidence < MIN_CONFIDENCE and rule_category:
        category, confidence = rule_category, probabilities.get(rule_category, 0.0)   # unsure: trust a keyword hit
    # Restricted when the case is probably about staff conduct or safety – also when another category wins:
    # showing a protection case to too few people costs little, showing it to everyone can do harm.
    sensitive_probability = sum(probabilities.get(c, 0.0) for c in rules["sensitive"])
    sensitive = (category in rules["sensitive"]) if category else False
    sensitive = sensitive or (category is not None and sensitive_probability >= model["sensitive_threshold"])
    urgency = str(model["urgency"].predict([text])[0])
    floor = rule_urgency(category, urgency_hits)     # the category's default and explicit urgency words always count
    if URGENCY_RANK.get(floor, 1) > URGENCY_RANK.get(urgency, 1):
        urgency = floor
    return {
        "language": detect_language(text, RULES["triage"]),
        "category": category,
        "urgency": urgency,
        "sensitive": sensitive,
        "confidence": round(float(confidence), 2),
        "scores": {c: round(p * 100) for c, p in ranked if c != "other" and p >= 0.05},
        "keywords": keywords,
        "urgency_hits": urgency_hits,
        "model": "sklearn-logreg",
        "rule_category": rule_category,
        "sensitive_probability": round(sensitive_probability, 2),
    }


@app.post("/triage")
def triage_endpoint(req: TriageRequest) -> dict[str, Any]:
    return {"results": [{"key": t.key, **triage(t.text)} for t in req.texts]}


# ---------------------------------------------------------------------------
# Feature 13 – damage photos
# ---------------------------------------------------------------------------

# The checklist (what the assessor ticked) stays the base of the grade; the photos may only move it
# within PHOTO_LIMIT points, and every move is explained.
PHOTO_LIMIT = 15.0
PHOTO_WEIGHT = 0.3              # points of adjustment per point of difference between what is visible and the checklist
SKY_FRACTION_ROOF_OPEN = 0.25   # rule fallback: share of sky-coloured pixels that suggests the roof is open
EDGE_DENSITY_DEBRIS = 0.25      # rule fallback: mean gradient that suggests rubble / collapsed sheeting
MUD_FRACTION_FLOOD = 0.30       # rule fallback: share of mud-coloured pixels that suggests flooding / silt
UNCLEAR_BRIGHTNESS = 0.18       # darker than this (or flatter than UNCLEAR_CONTRAST) = unusable photo
UNCLEAR_CONTRAST = 0.03


class Photo(BaseModel):
    name: str = ""
    content: str  # base64-encoded JPEG/PNG bytes


class DamageRequest(BaseModel):
    checklist: dict[str, Any] = Field(default_factory=dict)
    photos: list[Photo] = Field(default_factory=list)


def checklist_score(checklist: dict[str, Any]) -> float:
    """The PHP checklist score (config/damage.php mirrored in rules.json)."""
    d = RULES["damage"]
    p = d["points"]
    roof = min(100.0, max(0.0, float(checklist.get("roof_damage_pct") or 0)))
    wall = min(100.0, max(0.0, float(checklist.get("wall_damage_pct") or 0)))
    score = roof / 100 * p["roof_damage_pct"] + wall / 100 * p["wall_damage_pct"]
    score += p["floor"].get(str(checklist.get("floor") or "intact"), 0)
    score += p["structure"].get(str(checklist.get("structure") or "stable"), 0)
    score += p["water"].get(str(checklist.get("water") or "dry"), 0)
    score += d["exposure"].get(str(checklist.get("exposure") or "none"), 0)
    return round(min(100.0, max(0.0, score)), 1)


def usable_photos(features: list[dict[str, Any]]) -> list[dict[str, Any]]:
    return [f for f in features if "error" not in f and f["brightness"] >= UNCLEAR_BRIGHTNESS and f["contrast"] >= UNCLEAR_CONTRAST]


def photo_adjustment_rules(checklist: dict[str, Any], usable: list[dict[str, Any]]) -> dict[str, Any]:
    """Threshold rules: compare what the photos show with what the checklist says."""
    avg = {k: sum(f[k] for f in usable) / len(usable) for k in ("sky_fraction", "mud_fraction", "edge_density", "brightness")}
    roof = float(checklist.get("roof_damage_pct") or 0)
    water = str(checklist.get("water") or "dry")
    structure = str(checklist.get("structure") or "stable")
    points = 0.0
    reasons: list[dict[str, Any]] = []
    if avg["sky_fraction"] > SKY_FRACTION_ROOF_OPEN and roof < 50:
        p = min(10.0, round((avg["sky_fraction"] - SKY_FRACTION_ROOF_OPEN) * 40, 1))
        points += p
        reasons.append({"factor": "Open sky in the photos", "note": f"{avg['sky_fraction']:.0%} sky-coloured while roof damage is {roof:.0f}%", "points": p})
    if avg["edge_density"] > EDGE_DENSITY_DEBRIS and structure == "stable":
        p = min(5.0, round((avg["edge_density"] - EDGE_DENSITY_DEBRIS) * 50, 1))
        points += p
        reasons.append({"factor": "Debris texture", "note": f"edge density {avg['edge_density']:.2f} with structure marked stable", "points": p})
    if avg["mud_fraction"] > MUD_FRACTION_FLOOD and water == "dry":
        points += 5.0
        reasons.append({"factor": "Mud / silt colours", "note": f"{avg['mud_fraction']:.0%} mud-coloured while water is marked dry", "points": 5.0})
    if roof >= 90 and structure == "collapsing" and avg["sky_fraction"] < 0.05 and avg["edge_density"] < 0.08:
        points -= 5.0
        reasons.append({"factor": "Photos show less than the checklist", "note": "no open sky and little debris texture for a collapsing, roofless shelter", "points": -5.0})
    if not reasons:
        reasons.append({"factor": "Photos", "note": "consistent with the checklist", "points": 0})
    return {"adjustment": max(-PHOTO_LIMIT, min(PHOTO_LIMIT, round(points, 1))), "reasons": reasons, "model": "rules"}


def photo_adjustment_model(checklist: dict[str, Any], usable: list[dict[str, Any]], model: dict[str, Any]) -> dict[str, Any]:
    """Gradient boosting: the damage visible in the pictures, compared with the checklist score."""
    predictions = [float(model["model"].predict([[f[k] for k in model["keys"]]])[0]) for f in usable]
    visible = round(max(0.0, min(100.0, sum(predictions) / len(predictions))), 1)
    base = checklist_score(checklist)
    adjustment = max(-PHOTO_LIMIT, min(PHOTO_LIMIT, round(PHOTO_WEIGHT * (visible - base), 1)))
    avg = {k: sum(f[k] for f in usable) / len(usable) for k in ("sky_fraction", "mud_fraction", "edge_density")}
    evidence = ", ".join(x for x in [
        f"{avg['sky_fraction']:.0%} open sky" if avg["sky_fraction"] >= 0.05 else "",
        f"{avg['mud_fraction']:.0%} mud or silt" if avg["mud_fraction"] >= 0.05 else "",
        "heavy debris texture" if avg["edge_density"] >= EDGE_DENSITY_DEBRIS else "",
    ] if x) or "little damage visible"
    if abs(adjustment) < 0.5:
        reasons = [{"factor": "Photos", "note": f"consistent with the checklist (visible damage {visible:.0f}, checklist {base:.0f}; {evidence})", "points": 0}]
        adjustment = 0.0
    else:
        reasons = [{"factor": "Photo model", "note": f"visible damage {visible:.0f} vs checklist {base:.0f}: {evidence}", "points": adjustment}]
    return {"adjustment": adjustment, "reasons": reasons, "model": "sklearn-gradient-boosting", "visible_damage": visible, "checklist_score": base}


@app.post("/damage")
def damage(req: DamageRequest) -> dict[str, Any]:
    features = []
    for photo in req.photos:
        try:
            features.append(photo_features(base64.b64decode(photo.content)))
        except Exception as exc:  # noqa: BLE001
            features.append({"error": f"undecodable content: {exc.__class__.__name__}"})
    usable = usable_photos(features)
    if not usable:
        result = {"adjustment": 0.0, "reasons": [{"factor": "Photos", "note": "no usable photo (too dark or flat)", "points": 0}], "model": "rules"}
    elif MODEL["damage"]:
        result = photo_adjustment_model(req.checklist, usable, MODEL["damage"])
    else:
        result = photo_adjustment_rules(req.checklist, usable)
    return {**result, "usable_photos": len(usable), "photos": features}


@app.get("/")
def health() -> dict[str, Any]:
    return {
        "service": "reliefgrid-ml", "status": "ok", "version": app.version,
        "models": {k: ("trained" if v else "rules") for k, v in MODEL.items()} | {"forecast": "statsmodels" if forecasting.Holt else "rules"},
        "notes": {k: v for k, v in MODEL_NOTES.items() if not MODEL[k]},
    }
