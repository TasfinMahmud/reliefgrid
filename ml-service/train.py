"""
Train the models used by the ReliefGrid ML service and write them to models/*.joblib.

    python train.py            # trains everything (about a minute on a laptop)
    python train.py --eval     # also prints how the triage model does on data/complaints.csv
                               # when trained on the synthetic corpus alone

What is trained and on what
---------------------------
* triage.joblib      – TF-IDF (character and word n-grams, so Bangla, English and romanised Bangla all
                       work) + multinomial logistic regression for the complaint category, and a second
                       classifier for the urgency. Trained on sentences generated from the keyword lexicon
                       in rules.json (the same lexicon the PHP rules use) plus the labelled complaints in
                       data/complaints.csv (seeded complaints and grievances, with the reviewers' final
                       category). Add the reviewers' corrections to that CSV and retrain to improve it.
* duplicates.joblib  – logistic regression on the comparison features of a pair of household profiles
                       (phone match, name similarity, shelter, block, age, size), trained on synthetic
                       re-registrations: the same person entered twice with the spelling, phone and
                       shelter differences seen at registration desks, against pairs of different people
                       including hard negatives (same block, same size, shared family name or phone).
* damage.joblib      – gradient-boosted regressor from photo statistics (sky, mud, debris texture,
                       brightness, contrast) to the damage visible in the picture (0–100), trained on
                       procedurally generated shelter photos whose true damage is known. It is a
                       stand-in until field photos are labelled: replace data generation with a folder
                       of real photos and their grades and retrain.

The forecast endpoint fits statsmodels' Holt model per series at request time, so nothing is trained here.
Everything is deterministic (fixed random seeds) so retraining reproduces the shipped files.
"""
from __future__ import annotations

import argparse
import csv
import io
import json
import random
import sys
from pathlib import Path

import joblib
import numpy as np
from PIL import Image, ImageDraw
from sklearn.ensemble import GradientBoostingRegressor
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import FeatureUnion, Pipeline

HERE = Path(__file__).parent
MODELS = HERE / "models"
RULES = json.loads((HERE / "rules.json").read_text(encoding="utf-8"))

sys.path.insert(0, str(HERE))
from features import (  # noqa: E402  (shared with main.py)
    BENGALI,
    clean_text,
    contains,
    jaro_winkler,
    normalise_name,
    normalise_phone,
    normalise_text,
    pair_features,
    photo_features,
)

# ---------------------------------------------------------------------------
# Feature 10 – complaint triage
# ---------------------------------------------------------------------------

TEMPLATES = {
    "bn": ["আমাদের ব্লকে {k}।", "{k}, দয়া করে সাহায্য করুন।", "{k} গত সপ্তাহ থেকে।", "{k} এবং {k2}।", "{b} ব্লকে {k}, কেউ আসেনি।", "আবার বলছি, {k}।"],
    "en": ["{k} in our block.", "Please help, {k}.", "{k} since last week in {b}.", "{k} and {k2}.", "Complaint from {b}: {k}.", "Nobody came, {k}."],
    "ro": ["amader block e {k}.", "{k}, please help.", "{k} gato shoptaho theke.", "{k} ar {k2}.", "{b} e {k}, keu ashe nai.", "abar bolchi {k}."],
}
FILLERS = {
    "bn": ["আজ সকালে", "আমার পরিবার", "তিন দিন ধরে", "শিশুদের নিয়ে", "আমরা", "অনেক কষ্ট"],
    "en": ["this morning", "my family", "for three days", "with the children", "we", "it is hard"],
    "ro": ["aj shokale", "amar poribar", "tin din dhore", "bachchader niye", "amra", "onek koshto"],
}
BLOCKS = ["B-01", "B-02", "B-03", "B-04", "B-05", "B-06", "Hillside North", "Riverside", "Market Road", "Upper Ridge", "Lower Valley", "Camp 4"]
NEUTRAL = {
    "bn": ["হ্যালো, পরীক্ষা।", "আমি কাল আসব।", "ধন্যবাদ সবাইকে।", "{b} ব্লক থেকে বলছি।", "আমার নাম রহিম।"],
    "en": ["hello test message please ignore", "I will come tomorrow.", "Thank you all.", "Calling from {b}.", "My name is Rahim.", "ok", "What time does the office open?"],
    "ro": ["hello, test.", "ami kal ashbo.", "dhonnobad sobaike.", "{b} theke bolchi.", "amar nam Rahim."],
}
URGENCY_RANK = {"low": 0, "normal": 1, "high": 2, "critical": 3}


def script_of(keyword: str) -> str:
    if BENGALI.search(keyword):
        return "bn"
    return "ro" if any(w in keyword for w in ("nai", "nei", "bhoy", "taka", "bhalo", "amar", "pani", "khabar")) else "en"


def rule_urgency(text: str, category: str | None) -> str:
    rules = RULES["triage"]
    urgency = rules["categories"][category]["default_urgency"] if category else "normal"
    hay = normalise_text(text)
    for level in ("critical", "high"):
        if any(contains(hay, k.lower()) for k in rules["urgency_keywords"][level]) and URGENCY_RANK[level] > URGENCY_RANK[urgency]:
            urgency = level
    return urgency


def synthetic_complaints(seed: int = 0, per_category: int = 320) -> list[tuple[str, str, str]]:
    rng = random.Random(seed)
    rows: list[tuple[str, str, str]] = []
    categories = RULES["triage"]["categories"]
    for category, definition in categories.items():
        keywords = list(dict.fromkeys(definition["keywords"]))
        for _ in range(per_category):
            k = rng.choice(keywords)
            lang = script_of(k)
            same = [x for x in keywords if script_of(x) == lang and x != k] or keywords
            k2 = rng.choice(same)
            template = rng.choice(TEMPLATES[lang])
            text = template.format(k=k, k2=k2, b=rng.choice(BLOCKS))
            if rng.random() < 0.5:
                text = rng.choice(FILLERS[lang]) + " " + text
            if rng.random() < 0.25:  # sometimes an urgency word is added so the urgency model sees them
                level = rng.choice(["critical", "high"])
                text += " " + rng.choice(RULES["triage"]["urgency_keywords"][level])
            rows.append((text, category, rule_urgency(text, category)))
    for lang, sentences in NEUTRAL.items():
        for s in sentences:
            for _ in range(12):
                rows.append((s.format(b=rng.choice(BLOCKS)), "other", "normal"))
    rng.shuffle(rows)
    return rows


def labelled_complaints() -> list[tuple[str, str, str]]:
    path = HERE / "data" / "complaints.csv"
    if not path.exists():
        return []
    with path.open(encoding="utf-8") as f:
        return [(r["text"], r["category"] or "other", r["urgency"] or "normal") for r in csv.DictReader(f)]


def text_pipeline() -> Pipeline:
    return Pipeline([
        ("features", FeatureUnion([
            ("char", TfidfVectorizer(analyzer="char_wb", ngram_range=(2, 4), sublinear_tf=True, min_df=1, preprocessor=clean_text)),
            ("word", TfidfVectorizer(analyzer="word", token_pattern=r"[\wঀ-৿']+", ngram_range=(1, 2), sublinear_tf=True, preprocessor=clean_text)),
        ])),
        ("clf", LogisticRegression(C=4.0, max_iter=3000)),
    ])


def train_triage(evaluate: bool) -> None:
    synthetic = synthetic_complaints()
    real = labelled_complaints()
    if evaluate and real:
        model = text_pipeline().fit([t for t, _, _ in synthetic], [c for _, c, _ in synthetic])
        predicted = model.predict([t for t, _, _ in real])
        hits = sum(p == c for p, (_, c, _) in zip(predicted, real))
        print(f"triage: trained on {len(synthetic)} synthetic sentences, {hits}/{len(real)} seeded complaints classified like the reviewers")
        for p, (t, c, _) in zip(predicted, real):
            if p != c:
                print(f"   miss: predicted {p}, reviewer said {c}: {t[:70]}")
    rows = synthetic + real * 4  # the few real sentences count more than one synthetic one
    category = text_pipeline().fit([t for t, _, _ in rows], [c for _, c, _ in rows])
    urgency = text_pipeline().fit([t for t, _, _ in rows], [u for _, _, u in rows])
    joblib.dump({"category": category, "urgency": urgency, "classes": sorted({c for _, c, _ in rows}), "trained_on": len(rows)}, MODELS / "triage.joblib", compress=3)
    print(f"triage.joblib written ({len(rows)} sentences, {len(real)} of them real)")


# ---------------------------------------------------------------------------
# Feature 4 – duplicate scoring
# ---------------------------------------------------------------------------

FIRST = ["Rahim", "Karim", "Fatema", "Ayesha", "Mohammad", "Abdul", "Jamila", "Rashida", "Nur", "Hasina", "Sumi", "Rafiq", "Zakir", "Laila", "Yunus", "Salim", "Nasima", "Shahida", "Amina", "Kamal", "Morium", "Rahima", "Hafiz", "Sakina", "Noor", "Rokeya", "Anwar", "Jahanara"]
LAST = ["Uddin", "Begum", "Khatun", "Hossain", "Islam", "Akter", "Mia", "Ahmed", "Ali", "Ullah", "Hassan", "Begam", "Bibi", "Karim", "Rahman"]
TITLES = ["Md.", "Mohammad", "Mohd", "Mst.", "Mosammat", ""]


def random_person(rng: random.Random) -> dict:
    block = rng.randint(1, 6)
    title = rng.choice(TITLES)
    name = " ".join(x for x in [title, rng.choice(FIRST), rng.choice(LAST)] if x)
    return {
        "head_name": name,
        "phone": f"01{rng.randint(3, 9)}{rng.randint(10_000_000, 99_999_999)}" if rng.random() < 0.8 else None,
        "block_id": block,
        "shelter": f"B-0{block}-S{rng.randint(1, 40):02d}" if rng.random() < 0.85 else None,
        "age": rng.randint(18, 80),
        "size": rng.randint(1, 12),
    }


def typo(word: str, rng: random.Random) -> str:
    if len(word) < 4:
        return word
    i = rng.randint(1, len(word) - 2)
    choice = rng.random()
    if choice < 0.4:
        return word[:i] + word[i + 1] + word[i] + word[i + 2:]
    if choice < 0.7:
        return word[:i] + word[i + 1:]
    return word[:i] + rng.choice("aeiou") + word[i:]


def re_registration(person: dict, rng: random.Random) -> dict:
    """The same person entered again: what changes between two registration desks."""
    tokens = person["head_name"].split()
    r = rng.random()
    if r < 0.25:
        tokens = [typo(t, rng) if rng.random() < 0.6 else t for t in tokens]
    elif r < 0.45:
        aliases = {v: k for k, v in RULES["duplicates"]["name_aliases"].items()}
        tokens = [aliases.get(t.lower(), t) if rng.random() < 0.7 else t for t in tokens]
    elif r < 0.6 and len(tokens) > 2:
        tokens = tokens[1:]
    elif r < 0.75:
        tokens = list(reversed(tokens))
    copy = dict(person, head_name=" ".join(tokens))
    r = rng.random()
    if r < 0.2:
        copy["phone"] = None
    elif r < 0.3:
        copy["phone"] = f"01{rng.randint(3, 9)}{rng.randint(10_000_000, 99_999_999)}"
    elif copy["phone"] and rng.random() < 0.3:
        copy["phone"] = "+88" + copy["phone"]
    if rng.random() < 0.15:
        copy["block_id"] = rng.randint(1, 6)
    r = rng.random()
    if r < 0.3:
        copy["shelter"] = None
    elif r < 0.45:
        copy["shelter"] = f"B-0{copy['block_id']}-S{rng.randint(1, 40):02d}"
    copy["age"] = max(18, person["age"] + rng.choice([0, 0, 0, 1, -1, 2, -2, 3, -3]))
    if rng.random() < 0.3:
        copy["size"] = max(1, person["size"] + rng.choice([-1, 1]))
    return copy


def hard_negative(person: dict, rng: random.Random) -> dict:
    """A different person who looks a bit like this one (same block, family name, size or shared phone)."""
    other = random_person(rng)
    other["block_id"] = person["block_id"]
    r = rng.random()
    if r < 0.4:
        other["head_name"] = other["head_name"].rsplit(" ", 1)[0] + " " + person["head_name"].rsplit(" ", 1)[-1]
    if rng.random() < 0.5:
        other["size"] = person["size"]
    if rng.random() < 0.3:
        other["age"] = person["age"] + rng.choice([0, 1, -1])
    if rng.random() < 0.15:
        other["phone"] = person["phone"]  # a shared family phone is not a duplicate household
    return other


def train_duplicates() -> None:
    rng = random.Random(1)
    rows, labels = [], []
    for _ in range(4000):
        person = random_person(rng)
        rows.append(pair_features(person, re_registration(person, rng), RULES["duplicates"]))
        labels.append(1)
        rows.append(pair_features(person, hard_negative(person, rng) if rng.random() < 0.6 else random_person(rng), RULES["duplicates"]))
        labels.append(0)
    x = np.array([[f[k] for k in pair_features.KEYS] for f in rows])
    model = LogisticRegression(C=1.0, max_iter=2000, class_weight="balanced").fit(x, labels)
    accuracy = model.score(x, labels)
    joblib.dump({"model": model, "keys": pair_features.KEYS, "accuracy": round(accuracy, 4)}, MODELS / "duplicates.joblib")
    print(f"duplicates.joblib written ({len(rows)} pairs, training accuracy {accuracy:.3f})")


# ---------------------------------------------------------------------------
# Feature 13 – damage visible in photos
# ---------------------------------------------------------------------------

def synthetic_photo(rng: random.Random) -> tuple[bytes, float]:
    """A procedurally drawn shelter photo and the damage visible in it (0–100)."""
    w, h = 160, 120
    sky = rng.random() * 0.6 if rng.random() < 0.7 else 0.0          # share of the frame that is open sky
    mud = rng.random() * 0.5 if rng.random() < 0.5 else 0.0          # mud / silt on the floor
    debris = rng.random() if rng.random() < 0.6 else 0.0              # rubble texture
    brightness = rng.uniform(0.55, 1.25)
    base = rng.choice([(190, 180, 160), (170, 165, 150), (200, 195, 175), (150, 140, 120), (120, 150, 130)])
    img = Image.new("RGB", (w, h), base)
    px = img.load()
    for x in range(w):
        for y in range(h):
            d = rng.randint(-18, 18)
            px[x, y] = tuple(max(0, min(255, int((c + d) * brightness))) for c in base)
    draw = ImageDraw.Draw(img)
    if sky:
        draw.rectangle([0, 0, w, int(h * sky)], fill=(rng.randint(110, 150), rng.randint(160, 190), rng.randint(220, 250)))
    if mud:
        draw.rectangle([0, int(h * (1 - mud)), w, h], fill=(rng.randint(120, 160), rng.randint(90, 115), rng.randint(40, 70)))
    for _ in range(int(debris * 120)):
        x1, y1 = rng.randint(0, w), rng.randint(int(h * sky), h)
        draw.line([x1, y1, x1 + rng.randint(-15, 15), y1 + rng.randint(-10, 10)], fill=(rng.randint(20, 70),) * 3, width=rng.randint(1, 3))
    buf = io.BytesIO()
    img.save(buf, "JPEG", quality=85)
    visible = min(100.0, 100 * (0.55 * sky / 0.6 + 0.25 * mud / 0.5 + 0.2 * debris) + rng.uniform(-4, 4))
    return buf.getvalue(), max(0.0, visible)


def train_damage() -> None:
    rng = random.Random(2)
    x, y = [], []
    for _ in range(900):
        data, visible = synthetic_photo(rng)
        f = photo_features(data)
        x.append([f[k] for k in photo_features.KEYS])
        y.append(visible)
    model = GradientBoostingRegressor(n_estimators=150, max_depth=3, learning_rate=0.08, random_state=0).fit(x, y)
    score = model.score(x, y)
    joblib.dump({"model": model, "keys": photo_features.KEYS, "r2": round(score, 4)}, MODELS / "damage.joblib", compress=3)
    print(f"damage.joblib written ({len(x)} synthetic photos, training R² {score:.3f})")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--eval", action="store_true", help="report the triage model's accuracy on data/complaints.csv before the final fit")
    args = parser.parse_args()
    MODELS.mkdir(exist_ok=True)
    train_triage(args.eval)
    train_duplicates()
    train_damage()
