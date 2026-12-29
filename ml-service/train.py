"""
Train the models used by the ReliefGrid ML service and write them to models/*.joblib.

    python train.py              # trains everything (under a minute on a laptop), deterministic
    python train.py --if-needed  # only the models that are missing or were written by another scikit-learn release
    python evaluate.py           # measures the models on data they were not trained on

What is trained and on what
---------------------------
* triage.joblib      – complaint category and urgency (Feature 10). TF-IDF of character n-grams of the text
                       and of its romanised form (so Bangla script and Bangla typed in Latin letters share
                       features), word n-grams and keyword counts from the reviewers' lexicon, into a
                       multinomial logistic regression. Trained on data/complaints.csv (complaints written by
                       the team in Bangla, English and romanised Bangla, the seeded demo complaints, and any
                       reviewer corrections appended later), on sentences generated from an aligned
                       three-language vocabulary (corpus.py) and on light variations of the written ones.
* duplicates.joblib  – logistic regression on the comparison features of two household profiles
                       (Feature 4), trained on simulated registers: households registered a second time with
                       the differences seen at registration desks (spelling, name order, a missing or
                       reformatted phone, another shelter, age and size slightly off) among the candidate
                       pairs the application's blocking produces, where real duplicates are about 1 in 300.
                       The decision threshold is tuned on separate registers and mapped to the score 55 the
                       application uses.
* damage.joblib      – gradient-boosted regressor from picture statistics to the damage visible in a
                       shelter photo (Feature 13), trained on procedurally drawn photos whose visible
                       damage is known. A stand-in until graded field photos exist.

The forecast endpoint (Feature 6) fits its models per series at request time (forecasting.py), so nothing
is stored for it.
"""
from __future__ import annotations

import csv
import inspect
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
import corpus  # noqa: E402
from features import (  # noqa: E402  (shared with main.py)
    LexiconCounts,
    clean_text,
    contains,
    library_versions,
    normalise_name,
    normalise_phone,
    normalise_text,
    pair_features,
    pair_vector,
    photo_features,
    read_model,
    roman_text,
)

URGENCY_RANK = {"low": 0, "normal": 1, "high": 2, "critical": 3}


def logistic(c: float, **options) -> LogisticRegression:
    """
    Logistic regression with inverse regularisation strength `c`. scikit-learn 1.10 renamed the
    parameter C to alpha = 1 / C (C goes away in 1.14), so the one the installed release knows is used.
    """
    if "alpha" in inspect.signature(LogisticRegression).parameters:
        return LogisticRegression(alpha=1 / c, **options)
    return LogisticRegression(C=c, **options)

# ---------------------------------------------------------------------------
# Feature 10 – complaint triage
# ---------------------------------------------------------------------------

GENERATED_PER_CATEGORY = 500
GENERATED_WEIGHT = 0.6        # a generated sentence counts less than a written one
AUGMENTED_WEIGHT = 0.5
SENSITIVE_THRESHOLD = 0.30    # restricted when P(staff conduct) + P(safety) reaches this, even if another category wins


def rule_urgency(text: str, category: str | None) -> str:
    """The PHP rule: the category's default urgency, raised by urgency words."""
    rules = RULES["triage"]
    urgency = rules["categories"][category]["default_urgency"] if category in rules["categories"] else "normal"
    hay = normalise_text(text)
    for level in ("critical", "high"):
        if URGENCY_RANK[level] > URGENCY_RANK[urgency] and any(contains(hay, k.lower()) for k in rules["urgency_keywords"][level]):
            urgency = level
    return urgency


def labelled_complaints() -> list[dict[str, str]]:
    """data/complaints.csv: text, category ('' = not a complaint), urgency, source, group."""
    with (HERE / "data" / "complaints.csv").open(encoding="utf-8") as f:
        return list(csv.DictReader(f))


def triage_training_set(rows: list[dict[str, str]], seed: int = 1) -> tuple[list[str], list[str], list[str], list[float]]:
    """Texts, categories, urgencies and sample weights: generated sentences + the given rows + their variations."""
    rng = random.Random(seed)
    texts, categories, urgencies, weights = [], [], [], []
    for text, category, urgency in corpus.generated(seed=0, per_category=GENERATED_PER_CATEGORY):
        texts.append(text)
        categories.append(category)
        urgencies.append(urgency or rule_urgency(text, category))
        weights.append(GENERATED_WEIGHT)
    for row in rows:
        category = row["category"] or "other"
        urgency = row["urgency"] or rule_urgency(row["text"], category)
        texts.append(row["text"])
        categories.append(category)
        urgencies.append(urgency)
        weights.append(1.0)
        for variant in corpus.augment(row["text"], rng):
            texts.append(variant)
            categories.append(category)
            urgencies.append(urgency)
            weights.append(AUGMENTED_WEIGHT)
    return texts, categories, urgencies, weights


def triage_pipeline() -> Pipeline:
    lexicon = LexiconCounts({c: d["keywords"] for c, d in RULES["triage"]["categories"].items()}, RULES["triage"]["urgency_keywords"])
    return Pipeline([
        ("features", FeatureUnion([
            ("roman", TfidfVectorizer(analyzer="char_wb", ngram_range=(2, 5), sublinear_tf=True, preprocessor=roman_text)),
            ("char", TfidfVectorizer(analyzer="char_wb", ngram_range=(2, 5), sublinear_tf=True, preprocessor=clean_text)),
            ("word", TfidfVectorizer(analyzer="word", token_pattern=r"[\w\u0980-\u09FF']+", ngram_range=(1, 2), sublinear_tf=True, preprocessor=clean_text)),
            ("lexicon", lexicon),
        ])),
        ("clf", logistic(8.0, max_iter=4000)),
    ])


def fit_triage(rows: list[dict[str, str]]) -> dict:
    texts, categories, urgencies, weights = triage_training_set(rows)
    category = triage_pipeline().fit(texts, categories, clf__sample_weight=weights)
    urgency = triage_pipeline().fit(texts, urgencies, clf__sample_weight=weights)
    return {"category": category, "urgency": urgency, "sensitive_threshold": SENSITIVE_THRESHOLD, "trained_on": len(texts), "labelled": len(rows)}


def train_triage() -> None:
    rows = labelled_complaints()
    model = fit_triage(rows)
    save("triage", model)
    print(f"triage.joblib written ({model['trained_on']} training sentences: {len(rows)} labelled, their variations and {GENERATED_PER_CATEGORY} generated per category)")


# ---------------------------------------------------------------------------
# Feature 4 – duplicate scoring
# ---------------------------------------------------------------------------

FIRST = ["Rahim", "Karim", "Fatema", "Ayesha", "Mohammad", "Abdul", "Jamila", "Rashida", "Nur", "Hasina", "Sumi", "Rafiq", "Zakir", "Laila", "Yunus", "Salim", "Nasima", "Shahida", "Amina", "Kamal", "Morium", "Rahima", "Hafiz", "Sakina", "Noor", "Rokeya", "Anwar", "Jahanara"]
LAST = ["Uddin", "Begum", "Khatun", "Hossain", "Islam", "Akter", "Mia", "Ahmed", "Ali", "Ullah", "Hassan", "Begam", "Bibi", "Karim", "Rahman"]
# Names the model never sees in training – evaluate.py builds its test registers from these.
FIRST_UNSEEN = ["Sultana", "Habib", "Nazma", "Shafiq", "Rehana", "Idris", "Kulsum", "Harun", "Parvin", "Babul", "Monowara", "Jalal", "Selina", "Siddique", "Momena", "Tariq", "Dilara", "Mostafa", "Halima", "Faruk", "Shirin", "Obaidul", "Rowshan", "Liton"]
LAST_UNSEEN = ["Chowdhury", "Sarkar", "Molla", "Sheikh", "Talukdar", "Banu", "Nesa", "Alam", "Haque", "Miah", "Sikder", "Bhuiyan", "Parveen", "Mondol"]
TITLES = ["Md.", "Mohammad", "Mohd", "Mst.", "Mosammat", ""]


def random_person(rng: random.Random, first: list[str] = FIRST, last: list[str] = LAST) -> dict:
    block = rng.randint(1, 6)
    title = rng.choice(TITLES)
    name = " ".join(x for x in [title, rng.choice(first), rng.choice(last)] if x)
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


def simulate_register(rng: random.Random, households: int = 250, duplicate_rate: float = 0.12, first: list[str] = FIRST, last: list[str] = LAST) -> list[dict]:
    """A register in which some households were entered twice. Records of the same household share 'uid'."""
    people = [random_person(rng, first, last) for _ in range(households)]
    for person in people:  # relatives in the same block who share a phone are different households
        if rng.random() < 0.06:
            other = rng.choice(people)
            if other is not person and other["phone"]:
                person["phone"], person["block_id"] = other["phone"], other["block_id"]
    for person in people:  # two families can live in one shelter
        if rng.random() < 0.04:
            other = rng.choice(people)
            if other is not person and other["shelter"]:
                person["shelter"], person["block_id"] = other["shelter"], other["block_id"]
    records = [dict(p, uid=i) for i, p in enumerate(people)]
    for i in rng.sample(range(households), int(households * duplicate_rate)):
        records.append(dict(re_registration(people[i], rng), uid=i))
    rng.shuffle(records)
    return records


def candidate_pairs(records: list[dict]) -> list[tuple[int, int]]:
    """The pairs the application compares: same phone, same block or a shared name word (its blocking rule)."""
    aliases = RULES["duplicates"]["name_aliases"]
    index: dict[tuple[str, object], list[int]] = {}
    for i, r in enumerate(records):
        keys: list[tuple[str, object]] = []
        phone = normalise_phone(r.get("phone"))
        if phone:
            keys.append(("phone", phone))
        if r.get("block_id"):
            keys.append(("block", r["block_id"]))
        keys += [("token", t) for t in set(normalise_name(r["head_name"], aliases)) if len(t) >= 3]
        for key in keys:
            index.setdefault(key, []).append(i)
    pairs = set()
    for members in index.values():
        for a in range(len(members)):
            for b in range(a + 1, len(members)):
                pairs.add((members[a], members[b]))
    return sorted(pairs)


def duplicate_dataset(seeds: list[int], first: list[str] = FIRST, last: list[str] = LAST, households: int = 250) -> tuple[np.ndarray, np.ndarray, list[dict]]:
    """Feature vectors, labels (1 = same household) and the raw comparison features of every candidate pair."""
    vectors, labels, raw = [], [], []
    for seed in seeds:
        rng = random.Random(seed)
        records = simulate_register(rng, households, first=first, last=last)
        for a, b in candidate_pairs(records):
            f = pair_features(records[a], records[b], RULES["duplicates"])
            vectors.append(pair_vector(f))
            labels.append(1 if records[a]["uid"] == records[b]["uid"] else 0)
            raw.append(f)
    return np.array(vectors), np.array(labels), raw


def rule_score(f: dict[str, float]) -> float:
    """The PHP point table applied to the comparison features of a pair."""
    rules = RULES["duplicates"]
    p = rules["points"]
    score = p["phone"] * f["phone_match"] + p["shelter"] * f["shelter_match"] + p["block"] * f["block_match"] + p["age"] * f["age_close"] + p["size"] * f["size_match"]
    if f["name_floor"]:
        score += round(p["name"] * (f["name_sim"] - rules["name_floor"]) / (1 - rules["name_floor"]), 1)
    return min(100.0, round(score, 1))


def best_cutoff(probabilities: np.ndarray, labels: np.ndarray) -> tuple[float, float]:
    """The probability cutoff with the best F1 on the given pairs, and that F1."""
    best = (0.5, -1.0)
    for cutoff in np.linspace(0.05, 0.95, 91):
        predicted = probabilities >= cutoff
        tp = int((predicted & (labels == 1)).sum())
        if tp == 0:
            continue
        precision, recall = tp / int(predicted.sum()), tp / int((labels == 1).sum())
        f1 = 2 * precision * recall / (precision + recall)
        if f1 > best[1]:
            best = (float(cutoff), f1)
    return best


def fit_duplicates(train_seeds: list[int] | None = None, tune_seeds: list[int] | None = None) -> dict:
    x, y, _ = duplicate_dataset(train_seeds or list(range(100, 112)))
    model = logistic(2.0, max_iter=4000, class_weight={0: 1.0, 1: 20.0}).fit(x, y)
    xt, yt, _ = duplicate_dataset(tune_seeds or list(range(200, 206)))
    cutoff, f1 = best_cutoff(model.predict_proba(xt)[:, 1], yt)
    return {"model": model, "keys": pair_vector.KEYS, "cutoff": round(cutoff, 3), "threshold": RULES["duplicates"]["threshold"],
            "trained_on": int(len(y)), "duplicates": int(y.sum()), "tuning_f1": round(f1, 3)}


def train_duplicates() -> None:
    model = fit_duplicates()
    save("duplicates", model)
    print(f"duplicates.joblib written ({model['trained_on']} candidate pairs, {model['duplicates']} of them duplicates; cutoff {model['cutoff']} → score {model['threshold']}, F1 {model['tuning_f1']} on the tuning registers)")


# ---------------------------------------------------------------------------
# Feature 13 – damage visible in photos
# ---------------------------------------------------------------------------

def synthetic_photo(rng: random.Random) -> tuple[bytes, float]:
    """
    A procedurally drawn shelter photo and the damage visible in it (0–100). The picture is saved at
    a random size, resampling and JPEG quality, so the model does not depend on the camera.
    """
    w, h = 160, 120
    sky = rng.random() * 0.6 if rng.random() < 0.7 else 0.0          # share of the frame that is open sky
    mud = rng.random() * 0.5 if rng.random() < 0.5 else 0.0          # mud / silt on the floor
    debris = rng.random() if rng.random() < 0.6 else 0.0              # rubble texture
    brightness = rng.uniform(0.55, 1.25)
    base = rng.choice([(190, 180, 160), (170, 165, 150), (200, 195, 175), (150, 140, 120), (120, 150, 130)])
    noise = np.random.default_rng(rng.getrandbits(32)).integers(-18, 19, size=(h, w, 1))
    img = Image.fromarray(np.clip((np.array(base) + noise) * brightness, 0, 255).astype("uint8"))      # height × width × 3 = RGB
    draw = ImageDraw.Draw(img)
    if sky:
        draw.rectangle([0, 0, w, int(h * sky)], fill=(rng.randint(110, 150), rng.randint(160, 190), rng.randint(220, 250)))
    if mud:
        draw.rectangle([0, int(h * (1 - mud)), w, h], fill=(rng.randint(120, 160), rng.randint(90, 115), rng.randint(40, 70)))
    for _ in range(int(debris * 120)):
        x1, y1 = rng.randint(0, w), rng.randint(int(h * sky), h)
        draw.line([x1, y1, x1 + rng.randint(-15, 15), y1 + rng.randint(-10, 10)], fill=(rng.randint(20, 70),) * 3, width=rng.randint(1, 3))
    scale = rng.choice([1, 1, 2, 4, 6])
    if scale > 1:
        img = img.resize((w * scale, h * scale), rng.choice([Image.NEAREST, Image.BILINEAR, Image.BICUBIC]))
    buf = io.BytesIO()
    img.save(buf, "JPEG", quality=rng.randint(60, 90))
    visible = min(100.0, 100 * (0.55 * sky / 0.6 + 0.25 * mud / 0.5 + 0.2 * debris) + rng.uniform(-4, 4))
    return buf.getvalue(), max(0.0, visible)


def damage_dataset(seed: int, photos: int) -> tuple[list[list[float]], list[float]]:
    rng = random.Random(seed)
    x, y = [], []
    for _ in range(photos):
        data, visible = synthetic_photo(rng)
        f = photo_features(data)
        x.append([f[k] for k in photo_features.KEYS])
        y.append(visible)
    return x, y


def fit_damage(seed: int = 2, photos: int = 900) -> dict:
    x, y = damage_dataset(seed, photos)
    model = GradientBoostingRegressor(n_estimators=150, max_depth=3, learning_rate=0.08, random_state=0).fit(x, y)
    return {"model": model, "keys": photo_features.KEYS, "trained_on": photos}


def train_damage() -> None:
    model = fit_damage()
    save("damage", model)
    print(f"damage.joblib written ({model['trained_on']} generated photos)")


def save(name: str, model: dict) -> None:
    """Write models/<name>.joblib, stamped with the library versions that can read it back."""
    MODELS.mkdir(exist_ok=True)
    joblib.dump({**model, "versions": library_versions()}, MODELS / f"{name}.joblib", compress=3)


TRAINERS = {"triage": train_triage, "duplicates": train_duplicates, "damage": train_damage}

if __name__ == "__main__":
    only_if_needed = "--if-needed" in sys.argv[1:]
    trained = 0
    for name, trainer in TRAINERS.items():
        why_not = read_model(MODELS / f"{name}.joblib")[1] if only_if_needed else "retraining"
        if why_not:
            if only_if_needed:
                print(f"{name}: {why_not} – training it now …", flush=True)
            trainer()
            trained += 1
    if trained:
        print("Done. Run `python evaluate.py` to measure the models on data they were not trained on.")
    else:
        print("The three models are trained and match the installed scikit-learn.")
