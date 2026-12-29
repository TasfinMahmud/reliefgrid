"""
ReliefGrid ML service (Sprints 3 and 4) – optional companion to the Laravel application.

Four endpoints mirror the explainable models that live in the PHP code, so the
application behaves the same with or without this service:

  POST /duplicates  – score pairs of household profiles (Feature 4)
  POST /forecast    – Holt's linear smoothing of weekly handover series (Feature 6)
  POST /triage      – language, category and urgency of a complaint text (Feature 10)
  POST /damage      – picture statistics of shelter photos and a bounded score
                      adjustment for the checklist grade (Feature 13)

Run:  pip install -r requirements.txt && uvicorn main:app --port 8100
Then set ML_SERVICE_URL=http://127.0.0.1:8100 in the Laravel .env.

Each model is a plain function (score_pair, holt, triage, photo_adjustment) so a
trained model can replace it without changing the request/response contract.
"""
from __future__ import annotations

import base64
import io
import json
import re
import unicodedata
from pathlib import Path
from typing import Any

from fastapi import FastAPI
from pydantic import BaseModel, Field

try:  # Pillow is only needed by /damage; the other endpoints work without it.
    from PIL import Image
except ImportError:  # pragma: no cover
    Image = None

app = FastAPI(title="ReliefGrid ML service", version="0.2.0")

RULES = json.loads((Path(__file__).parent / "rules.json").read_text(encoding="utf-8"))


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


class Pair(BaseModel):
    a: Profile
    b: Profile


class DuplicatesRequest(BaseModel):
    pairs: list[Pair]


def normalise_name(name: str) -> list[str]:
    name = unicodedata.normalize("NFKC", name).lower()
    name = re.sub(r"[^\w\s]+", " ", name)
    aliases = RULES["duplicates"]["name_aliases"]
    return [aliases.get(t, t) for t in name.split() if t]


def normalise_phone(phone: str | None) -> str | None:
    digits = re.sub(r"\D", "", phone or "")
    if len(digits) >= 13 and digits.startswith("880"):
        digits = digits[2:]  # +880 1XXXXXXXXX -> 01XXXXXXXXX
    return digits if len(digits) >= 6 else None


def jaro_winkler(s1: str, s2: str) -> float:
    if not s1 or not s2:
        return 0.0
    if s1 == s2:
        return 1.0
    rng = max(0, max(len(s1), len(s2)) // 2 - 1)
    m1 = [False] * len(s1)
    m2 = [False] * len(s2)
    matches = 0
    for i, c in enumerate(s1):
        for j in range(max(0, i - rng), min(len(s2), i + rng + 1)):
            if not m2[j] and s2[j] == c:
                m1[i] = m2[j] = True
                matches += 1
                break
    if matches == 0:
        return 0.0
    t = 0
    k = 0
    for i, c in enumerate(s1):
        if not m1[i]:
            continue
        while not m2[k]:
            k += 1
        if c != s2[k]:
            t += 1
        k += 1
    jaro = (matches / len(s1) + matches / len(s2) + (matches - t / 2) / matches) / 3
    prefix = 0
    for a, b in zip(s1[:4], s2[:4]):
        if a != b:
            break
        prefix += 1
    return round(jaro + prefix * 0.1 * (1 - jaro), 4)


def score_pair(a: Profile, b: Profile) -> dict[str, Any]:
    p = RULES["duplicates"]["points"]
    signals: list[dict[str, Any]] = []
    phone_a = normalise_phone(a.phone)
    phone_b = normalise_phone(b.phone)
    if phone_a and phone_a == phone_b:
        signals.append({"signal": "Same phone number", "detail": phone_a, "points": p["phone"]})
    ta, tb = normalise_name(a.head_name), normalise_name(b.head_name)
    sim = 1.0 if ta and sorted(ta) == sorted(tb) else max(jaro_winkler(" ".join(ta), " ".join(tb)), jaro_winkler(" ".join(sorted(ta)), " ".join(sorted(tb))))
    floor = RULES["duplicates"]["name_floor"]
    if ta and tb and sim >= floor:
        pts = round(p["name"] * (sim - floor) / (1 - floor), 1)
        signals.append({"signal": "Same head of household name" if sim >= 0.999 else "Similar head of household name",
                        "detail": f'"{a.head_name}" vs "{b.head_name}" ({round(sim * 100)}% similar)', "points": pts})
    sa = re.sub(r"[\s\-_/]+", "", (a.shelter or "")).upper()
    sb = re.sub(r"[\s\-_/]+", "", (b.shelter or "")).upper()
    if sa and sa == sb and a.block_id == b.block_id:
        signals.append({"signal": "Same shelter number", "detail": a.shelter, "points": p["shelter"]})
    if a.block_id and a.block_id == b.block_id:
        signals.append({"signal": "Same block", "detail": "same block", "points": p["block"]})
    if a.age is not None and b.age is not None and abs(a.age - b.age) <= RULES["duplicates"]["age_tolerance"]:
        signals.append({"signal": "Head of household age matches", "detail": f"{a.age} vs {b.age}", "points": p["age"]})
    if a.size is not None and a.size == b.size:
        signals.append({"signal": "Same household size", "detail": str(a.size), "points": p["size"]})
    return {"score": min(100, round(sum(s["points"] for s in signals), 1)), "signals": signals}


@app.post("/duplicates")
def duplicates(req: DuplicatesRequest) -> dict[str, Any]:
    return {"results": [score_pair(pair.a, pair.b) for pair in req.pairs]}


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


def holt(values: list[float], horizon_weeks: float, alpha: float, beta: float) -> dict[str, float]:
    first = next((i for i, v in enumerate(values) if v > 0), None)
    if first is None:
        return {"level": 0.0, "trend": 0.0, "forecast": 0.0}
    y = values[first:]
    level = float(y[0])
    trend = float(y[1] - y[0]) if len(y) > 1 else 0.0
    for t in range(1, len(y)):
        previous = level
        level = alpha * y[t] + (1 - alpha) * (level + trend)
        trend = beta * (level - previous) + (1 - beta) * trend
    forecast = max(0.0, level + trend * (horizon_weeks + 1) / 2) * horizon_weeks
    return {"level": round(max(0.0, level), 2), "trend": round(trend, 2), "forecast": round(forecast, 2)}


@app.post("/forecast")
def forecast(req: ForecastRequest) -> dict[str, Any]:
    return {"results": [{"key": s.key, **holt(s.values, req.horizon_weeks, req.alpha, req.beta)} for s in req.series]}


# ---------------------------------------------------------------------------
# Feature 10 – complaint triage
# ---------------------------------------------------------------------------

class Text(BaseModel):
    key: str | int
    text: str


class TriageRequest(BaseModel):
    texts: list[Text]


BENGALI = re.compile(r"(?![০-৯])[ঀ-৿]")
LATIN = re.compile(r"[A-Za-z]")
URGENCY_RANK = {"low": 0, "normal": 1, "high": 2, "critical": 3}


def detect_language(text: str) -> str:
    bn = len(BENGALI.findall(text))
    en = len(LATIN.findall(text))
    if bn + en == 0:
        return "unknown"
    if bn / (bn + en) >= 0.6:
        return "bn"
    if en / (bn + en) >= 0.6:
        return "en"
    return "mixed"


def normalise_text(text: str) -> str:
    text = unicodedata.normalize("NFC", text).lower()
    text = re.sub(r"[^\w\s'\u0980-\u09FF]+", " ", text)  # keep Bangla vowel signs (combining marks are not \w)
    return " " + re.sub(r"\s+", " ", text.strip()) + " "


def contains(haystack: str, keyword: str) -> bool:
    keyword = keyword.lower()
    if BENGALI.search(keyword):
        return re.search(r"(?<![\w\u0980-\u09FF])" + re.escape(keyword), haystack) is not None
    return re.search(r"(?<![\w\u0980-\u09FF])" + re.escape(keyword) + r"(?![\w\u0980-\u09FF])", haystack) is not None


def triage(text: str) -> dict[str, Any]:
    rules = RULES["triage"]
    hay = normalise_text(text)
    scores: dict[str, int] = {}
    keywords: dict[str, list[str]] = {}
    for category, definition in rules["categories"].items():
        hits = [k for k in dict.fromkeys(k.lower() for k in definition["keywords"]) if contains(hay, k)]
        scores[category] = len(hits)
        if hits:
            keywords[category] = hits
    total = sum(scores.values())
    category = max(scores, key=scores.get) if total else None
    confidence = round(scores[category] / total, 2) if total else 0.0
    urgency = rules["categories"][category]["default_urgency"] if category else "normal"
    urgency_hits: list[str] = []
    for level in ("critical", "high"):
        for k in dict.fromkeys(k.lower() for k in rules["urgency_keywords"][level]):
            if contains(hay, k):
                urgency_hits.append(k)
                if URGENCY_RANK[level] > URGENCY_RANK[urgency]:
                    urgency = level
    return {
        "language": detect_language(text),
        "category": category,
        "urgency": urgency,
        "sensitive": category in rules["sensitive"] if category else False,
        "confidence": confidence,
        "scores": {k: v for k, v in scores.items() if v},
        "keywords": keywords,
        "urgency_hits": urgency_hits,
    }


@app.post("/triage")
def triage_endpoint(req: TriageRequest) -> dict[str, Any]:
    return {"results": [{"key": t.key, **triage(t.text)} for t in req.texts]}


# ---------------------------------------------------------------------------
# Feature 13 – damage photos
# ---------------------------------------------------------------------------

# What the pictures are checked for. The checklist (what the assessor ticked) stays the base of the
# grade; the photos may only move it within PHOTO_LIMIT points, and every move is explained.
PHOTO_LIMIT = 15.0
SKY_FRACTION_ROOF_OPEN = 0.25     # share of sky-coloured pixels that suggests the roof is open
EDGE_DENSITY_DEBRIS = 0.25        # mean gradient that suggests rubble / collapsed sheeting
MUD_FRACTION_FLOOD = 0.30         # share of mud-coloured pixels that suggests flooding / silt
UNCLEAR_BRIGHTNESS = 0.18         # darker than this (or flatter than UNCLEAR_CONTRAST) = unusable photo
UNCLEAR_CONTRAST = 0.03


class Photo(BaseModel):
    name: str = ""
    content: str  # base64-encoded JPEG/PNG bytes


class DamageRequest(BaseModel):
    checklist: dict[str, Any] = Field(default_factory=dict)
    photos: list[Photo] = Field(default_factory=list)


def photo_features(data: bytes) -> dict[str, Any]:
    """Colour and texture statistics of one photo, on a 96-pixel-wide thumbnail."""
    if Image is None:
        return {"error": "Pillow not installed"}
    try:
        img = Image.open(io.BytesIO(data)).convert("RGB")
    except Exception as exc:  # noqa: BLE001 - any unreadable file is reported, not raised
        return {"error": f"unreadable image: {exc.__class__.__name__}"}
    width, height = img.size
    thumb = img.resize((96, max(1, round(96 * height / max(1, width)))))
    pixels = list(thumb.getdata())
    n = len(pixels)
    lum = [(0.299 * r + 0.587 * g + 0.114 * b) / 255 for r, g, b in pixels]
    mean = sum(lum) / n
    contrast = (sum((v - mean) ** 2 for v in lum) / n) ** 0.5
    sky = sum(1 for r, g, b in pixels if b > r + 25 and b > g + 5 and b > 120) / n
    mud = sum(1 for r, g, b in pixels if r > g > b and r - b > 40 and r < 200) / n
    dark = sum(1 for v in lum if v < 0.25) / n
    w = thumb.size[0]
    edges = [abs(lum[i] - lum[i + 1]) for i in range(n - 1) if (i + 1) % w != 0]
    edge_density = sum(edges) / max(1, len(edges)) * 4
    return {
        "width": width,
        "height": height,
        "brightness": round(mean, 3),
        "contrast": round(contrast, 3),
        "sky_fraction": round(sky, 3),
        "mud_fraction": round(mud, 3),
        "dark_fraction": round(dark, 3),
        "edge_density": round(min(1.0, edge_density), 3),
    }


def photo_adjustment(checklist: dict[str, Any], features: list[dict[str, Any]]) -> dict[str, Any]:
    """Compare what the photos show with what the checklist says and return a bounded adjustment."""
    usable = [f for f in features if "error" not in f and f["brightness"] >= UNCLEAR_BRIGHTNESS and f["contrast"] >= UNCLEAR_CONTRAST]
    reasons: list[dict[str, Any]] = []
    if not usable:
        return {"adjustment": 0.0, "reasons": [{"factor": "Photos", "note": "no usable photo (too dark or flat)", "points": 0}], "usable_photos": 0}
    avg = {k: sum(f[k] for f in usable) / len(usable) for k in ("sky_fraction", "mud_fraction", "edge_density", "brightness")}
    roof = float(checklist.get("roof_damage_pct") or 0)
    water = str(checklist.get("water") or "dry")
    structure = str(checklist.get("structure") or "stable")
    points = 0.0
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
    adjustment = max(-PHOTO_LIMIT, min(PHOTO_LIMIT, round(points, 1)))
    if not reasons:
        reasons.append({"factor": "Photos", "note": "consistent with the checklist", "points": 0})
    return {"adjustment": adjustment, "reasons": reasons, "usable_photos": len(usable)}


@app.post("/damage")
def damage(req: DamageRequest) -> dict[str, Any]:
    features = []
    for photo in req.photos:
        try:
            features.append(photo_features(base64.b64decode(photo.content)))
        except Exception as exc:  # noqa: BLE001
            features.append({"error": f"undecodable content: {exc.__class__.__name__}"})
    result = photo_adjustment(req.checklist, features)
    return {"adjustment": result["adjustment"], "reasons": result["reasons"], "usable_photos": result["usable_photos"], "photos": features}


@app.get("/")
def health() -> dict[str, str]:
    return {"service": "reliefgrid-ml", "status": "ok"}
