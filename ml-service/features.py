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
# Model files
# ---------------------------------------------------------------------------

def library_versions() -> dict[str, str]:
    import numpy
    import sklearn

    return {"scikit-learn": sklearn.__version__, "numpy": numpy.__version__}


def read_model(path: Any) -> tuple[dict[str, Any] | None, str]:
    """
    (model, "") or (None, why not). A model file is only used with the scikit-learn release that wrote
    it: a pickle read by another release can fail in the middle of a request, so it counts as untrained.
    """
    import warnings

    import joblib

    if not path.exists():
        return None, "not trained yet"
    try:
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            model = joblib.load(path)
    except Exception as exc:  # noqa: BLE001 - whatever went wrong, the answer is "train again"
        return None, f"unreadable ({exc.__class__.__name__})"
    written = (model.get("versions") or {}).get("scikit-learn") if isinstance(model, dict) else None
    installed = library_versions()["scikit-learn"]
    if not written or written.split(".")[:2] != installed.split(".")[:2]:
        return None, f"written by scikit-learn {written or '?'}, this computer has {installed}"
    return model, ""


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


# Bangla script → Latin letters, close to how people type Bangla on a phone ("পানি নেই" → "pani nei").
# It lets a complaint in Bangla script and the same complaint typed in Latin letters share features.
_BN_CONSONANTS = {
    "ক": "k", "খ": "kh", "গ": "g", "ঘ": "gh", "ঙ": "ng", "চ": "ch", "ছ": "chh", "জ": "j", "ঝ": "jh", "ঞ": "n", "ট": "t", "ঠ": "th",
    "ড": "d", "ঢ": "dh", "ণ": "n", "ত": "t", "থ": "th", "দ": "d", "ধ": "dh", "ন": "n", "প": "p", "ফ": "f", "ব": "b", "ভ": "bh",
    "ম": "m", "য": "j", "র": "r", "ল": "l", "শ": "sh", "ষ": "sh", "স": "sh", "হ": "h", "ড়": "r", "ঢ়": "rh", "য়": "y", "ৎ": "t",
}
_BN_VOWELS = {"অ": "o", "আ": "a", "ই": "i", "ঈ": "i", "উ": "u", "ঊ": "u", "ঋ": "ri", "এ": "e", "ঐ": "oi", "ও": "o", "ঔ": "ou"}
_BN_SIGNS = {"া": "a", "ি": "i", "ী": "i", "ু": "u", "ূ": "u", "ৃ": "ri", "ে": "e", "ৈ": "oi", "ো": "o", "ৌ": "ou"}
_BN_OTHER = {"ং": "ng", "ঃ": "h", "ঁ": "", "।": "."}
_BN_DIGITS = {chr(0x09E6 + i): str(i) for i in range(10)}
_NUKTA = {"ড": "r", "ঢ": "rh", "য": "y"}


def romanise(text: str) -> str:
    """Transliterate Bangla script to lower-case Latin letters; other characters pass through."""
    text = unicodedata.normalize("NFC", text or "").lower()
    out: list[str] = []
    n = len(text)
    i = 0
    while i < n:
        ch = text[i]
        nxt = text[i + 1] if i + 1 < n else ""
        if ch in _BN_CONSONANTS:
            latin = _BN_CONSONANTS[ch]
            if nxt == "়":  # nukta written separately (ড় ঢ় য় decompose under NFC)
                latin = _NUKTA.get(ch, latin)
                i += 1
                nxt = text[i + 1] if i + 1 < n else ""
            if ch == "স" and nxt == "্":
                latin = "s"  # স্কুল, স্টেশন …
            if ch == "ক" and text[i + 1:i + 3] == "্ষ":
                latin, i = "kkh", i + 2  # ক্ষ is pronounced kkh (শিক্ষক → shikkhok)
                nxt = text[i + 1] if i + 1 < n else ""
            out.append(latin)
            if text[i + 1:i + 3] == "্য" and text[i + 3:i + 4] != "়":
                word_start = i == 0 or not ("\u0980" <= text[i - 1] <= "\u09ff")
                i += 2
                nxt = text[i + 1] if i + 1 < n else ""
                if word_start:  # ব্যবহার → bebohar, ব্যাগ → bag
                    out.append("a" if nxt == "া" else "e")
                    i += 1 if nxt == "া" else 0
                else:  # inside a word ya-phala doubles the consonant (জন্য → jonno, অন্য → onno)
                    out.append(latin[-1])
                    if nxt in _BN_SIGNS:
                        out.append(_BN_SIGNS[nxt])
                        i += 1
                    else:
                        out.append("o")
            elif nxt == "্":
                i += 1  # hasanta: no vowel, the next consonant joins
            elif latin == "y" and ch != "য়":
                pass  # য় closes a syllable (হয়নি → hoyni)
            elif nxt in _BN_SIGNS:
                out.append(_BN_SIGNS[nxt])
                i += 1
            elif nxt and ("\u0980" <= nxt <= "\u09ff") and nxt not in _BN_OTHER:
                out.append("o")  # inherent vowel inside a word, none at its end
        elif ch in _BN_VOWELS:
            out.append(_BN_VOWELS[ch])
        elif ch in _BN_SIGNS:
            out.append(_BN_SIGNS[ch])
        elif ch in _BN_OTHER:
            out.append(_BN_OTHER[ch])
        elif ch in _BN_DIGITS:
            out.append(_BN_DIGITS[ch])
        else:
            out.append(ch)
        i += 1
    return "".join(out)


def roman_text(text: str) -> str:
    """Preprocessor of the cross-script vectoriser: romanised, punctuation removed, single spaces."""
    return re.sub(r"\s+", " ", re.sub(r"[^\w\s']+", " ", romanise(text))).strip()


class LexiconCounts:
    """
    scikit-learn transformer: how many keywords of each category (and of each urgency level) a text
    contains. It lets the classifier use the reviewers' keyword lexicon next to the n-grams. The lexicon is
    stored in the object, so a saved model keeps the lexicon it was trained with.
    """

    def __init__(self, categories: dict[str, list[str]], urgency: dict[str, list[str]]):
        self.categories = {c: list(dict.fromkeys(k.lower() for k in kws)) for c, kws in categories.items()}
        self.urgency = {u: list(dict.fromkeys(k.lower() for k in kws)) for u, kws in urgency.items()}

    def fit(self, texts, y=None):
        return self

    def _patterns(self):
        # compiled once per object (and rebuilt after unpickling); Bangla keywords match at word start,
        # Latin ones as whole words – the same rule as contains()
        if not hasattr(self, "_compiled"):
            def one(k):
                tail = "" if BENGALI.search(k) else r"(?![\w\u0980-\u09FF])"
                return re.compile(r"(?<![\w\u0980-\u09FF])" + re.escape(k) + tail)
            self._compiled = [[one(k) for k in kws] for kws in list(self.categories.values()) + list(self.urgency.values())]
        return self._compiled

    def transform(self, texts):
        import math

        groups = self._patterns()
        rows = []
        for text in texts:
            hay = normalise_text(text)
            rows.append([math.log1p(sum(1 for p in group if p.search(hay))) for group in groups])
        return rows

    def __getstate__(self):
        return {"categories": self.categories, "urgency": self.urgency}

    def fit_transform(self, texts, y=None):
        return self.transform(texts)

    def get_params(self, deep=True):
        return {"categories": self.categories, "urgency": self.urgency}

    def set_params(self, **params):
        for k, v in params.items():
            setattr(self, k, v)
        return self


def detect_language(text: str, rules: dict[str, Any] | None = None) -> str:
    """
    bn / en / mixed / unknown from the share of Bengali and Latin letters. With the triage rules, a text
    in Latin letters is bn-latn (Bangla typed in Latin letters) when Bangla words outnumber English
    function words – the same rule as ComplaintTriageService::detectLanguage().
    """
    bn = len(BENGALI.findall(text))
    en = len(LATIN.findall(text))
    if bn + en == 0:
        return "unknown"
    if bn / (bn + en) >= 0.6:
        return "bn"
    if en / (bn + en) < 0.6:
        return "mixed"
    words = (rules or {}).get("language_words")
    if not words:
        return "en"
    bangla, english = set(words["bn-latn"]), set(words["en"])
    endings = tuple(rules.get("language_suffixes") or ())
    tokens = re.findall(r"[a-z']+", text.lower())
    romanised = sum(1 for t in tokens if t in bangla or (endings and t.endswith(endings)))
    return "bn-latn" if romanised > sum(1 for t in tokens if t in english) else "en"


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


def pair_vector(f: dict[str, float]) -> list[float]:
    """The model's input: the comparison features and how the name similarity combines with the others."""
    n = f["name_sim"]
    return [f[k] for k in pair_features.KEYS] + [
        n * n, n * f["phone_match"], n * f["shelter_match"], n * f["block_match"], n * f["age_close"], n * f["size_match"], f["phone_match"] * f["block_match"],
    ]


pair_vector.KEYS = pair_features.KEYS + ["name_sim_sq", "name_x_phone", "name_x_shelter", "name_x_block", "name_x_age", "name_x_size", "phone_x_block"]

# What "this signal was not there" means for each signal shown to the reviewer (used to explain a score):
# 0.5 is the similarity two unrelated names typically have, and the age difference of an unknown age.
SIGNAL_NEUTRAL = {
    "phone": {"phone_match": 0.0},
    "name": {"name_sim": 0.5, "name_exact": 0.0, "name_floor": 0.0},
    "shelter": {"shelter_match": 0.0},
    "block": {"block_match": 0.0},
    "age": {"age_close": 0.0, "age_diff": 0.5},
    "size": {"size_match": 0.0},
}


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
