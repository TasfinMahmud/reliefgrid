"""
Feature engineering shared by the service (main.py) and the training script (train.py):
text normalisation and keyword matching for complaints, the comparison features of two household
profiles, and the picture statistics of a shelter photo.
"""
from __future__ import annotations

import io
import re
import unicodedata
from typing import Any

try:
    from PIL import Image
except ImportError:  # pragma: no cover - Pillow is listed in requirements.txt
    Image = None

BENGALI = re.compile(r"(?![০-৯])[ঀ-৿]")
LATIN = re.compile(r"[A-Za-z]")


# ---------------------------------------------------------------------------
# Names, phones, text
# ---------------------------------------------------------------------------

def normalise_name(name: str, aliases: dict[str, str]) -> list[str]:
    name = unicodedata.normalize("NFKC", name or "").lower()
    name = re.sub(r"[^\w\s]+", " ", name)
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


def normalise_text(text: str) -> str:
    text = unicodedata.normalize("NFC", text or "").lower()
    text = re.sub(r"[^\w\s'ঀ-৿]+", " ", text)  # keep Bangla vowel signs (combining marks are not \w)
    return " " + re.sub(r"\s+", " ", text.strip()) + " "


def clean_text(text: str) -> str:
    """Preprocessor of the triage vectorisers (a named function so the trained pipeline can be pickled)."""
    return normalise_text(text).strip()


def contains(haystack: str, keyword: str) -> bool:
    keyword = keyword.lower()
    if BENGALI.search(keyword):
        return re.search(r"(?<![\wঀ-৿])" + re.escape(keyword), haystack) is not None
    return re.search(r"(?<![\wঀ-৿])" + re.escape(keyword) + r"(?![\wঀ-৿])", haystack) is not None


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


# ---------------------------------------------------------------------------
# A pair of household profiles (Feature 4)
# ---------------------------------------------------------------------------

def name_similarity(a: str, b: str, aliases: dict[str, str]) -> tuple[float, float]:
    """(similarity in the given order, similarity with the tokens sorted) – 0..1."""
    ta, tb = normalise_name(a, aliases), normalise_name(b, aliases)
    if not ta or not tb:
        return 0.0, 0.0
    if sorted(ta) == sorted(tb):
        return 1.0, 1.0
    return jaro_winkler(" ".join(ta), " ".join(tb)), jaro_winkler(" ".join(sorted(ta)), " ".join(sorted(tb)))


def pair_features(a: dict[str, Any], b: dict[str, Any], rules: dict[str, Any]) -> dict[str, float]:
    """The comparison features the duplicate model is trained on. Profiles are plain dicts."""
    phone_a, phone_b = normalise_phone(a.get("phone")), normalise_phone(b.get("phone"))
    sim, sim_sorted = name_similarity(a.get("head_name") or "", b.get("head_name") or "", rules["name_aliases"])
    sa = re.sub(r"[\s\-_/]+", "", a.get("shelter") or "").upper()
    sb = re.sub(r"[\s\-_/]+", "", b.get("shelter") or "").upper()
    same_block = bool(a.get("block_id")) and a.get("block_id") == b.get("block_id")
    age_a, age_b = a.get("age"), b.get("age")
    age_diff = abs(age_a - age_b) if age_a is not None and age_b is not None else None
    return {
        "phone_match": 1.0 if phone_a and phone_a == phone_b else 0.0,
        "phone_both": 1.0 if phone_a and phone_b else 0.0,
        "name_sim": max(sim, sim_sorted),
        "name_exact": 1.0 if max(sim, sim_sorted) >= 0.999 else 0.0,
        "name_floor": 1.0 if max(sim, sim_sorted) >= rules["name_floor"] else 0.0,
        "shelter_match": 1.0 if sa and sa == sb and same_block else 0.0,
        "block_match": 1.0 if same_block else 0.0,
        "age_close": 1.0 if age_diff is not None and age_diff <= rules["age_tolerance"] else 0.0,
        "age_diff": min(1.0, age_diff / 20) if age_diff is not None else 0.5,
        "size_match": 1.0 if a.get("size") is not None and a.get("size") == b.get("size") else 0.0,
    }


pair_features.KEYS = ["phone_match", "phone_both", "name_sim", "name_exact", "name_floor", "shelter_match", "block_match", "age_close", "age_diff", "size_match"]


# ---------------------------------------------------------------------------
# A shelter photo (Feature 13)
# ---------------------------------------------------------------------------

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
    raw = thumb.tobytes()
    pixels = [(raw[i], raw[i + 1], raw[i + 2]) for i in range(0, len(raw), 3)]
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


photo_features.KEYS = ["brightness", "contrast", "sky_fraction", "mud_fraction", "dark_fraction", "edge_density"]
