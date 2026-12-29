"""
Tests of the ML service: run `pip install -r requirements-dev.txt && python -m pytest` inside ml-service/.
They exercise the four endpoints through FastAPI's test client with the trained models when present.
How well the models do on held-out data is measured by evaluate.py (see MODEL_CARD.md), not here.
"""
from __future__ import annotations

import base64
import io
import random

import pytest
from fastapi.testclient import TestClient
from PIL import Image

import main

client = TestClient(main.app)


def profile(**overrides):
    base = {"head_name": "Fatema Begum", "phone": "01710009137", "block_id": 2, "shelter": "B-02-S02", "age": 41, "size": 5}
    return {**base, **overrides}


def photo(color, amp=25, size=(120, 90)):
    rng = random.Random(3)
    img = Image.new("RGB", size, color)
    px = img.load()
    for x in range(size[0]):
        for y in range(size[1]):
            d = rng.randint(-amp, amp)
            px[x, y] = tuple(max(0, min(255, c + d)) for c in color)
    buf = io.BytesIO()
    img.save(buf, "JPEG", quality=90)
    return {"name": "p.jpg", "content": base64.b64encode(buf.getvalue()).decode()}


def test_health_lists_the_models():
    body = client.get("/").json()
    assert body["status"] == "ok"
    assert set(body["models"]) == {"triage", "duplicates", "damage", "forecast"}


def test_the_same_person_registered_twice_scores_high_and_strangers_low():
    body = client.post("/duplicates", json={"pairs": [
        {"a": profile(), "b": profile(head_name="Fatema Begam", phone="+8801710009137")},
        {"a": profile(), "b": profile(head_name="Abdul Karim", phone="01899990000", shelter="B-02-S19", age=63, size=2)},
        {"a": profile(phone=None), "b": profile(phone=None, head_name="Mst. Fatema Begum", shelter=None)},
    ]}).json()["results"]
    assert body[0]["score"] >= main.RULES["duplicates"]["threshold"]
    assert body[1]["score"] < main.RULES["duplicates"]["threshold"]
    assert body[2]["score"] >= main.RULES["duplicates"]["threshold"], "a name variant without phones is still the same person"
    assert {s["signal"] for s in body[0]["signals"]} >= {"Same phone number", "Same block"}
    assert abs(sum(s["points"] for s in body[0]["signals"]) - body[0]["score"]) < 1.0, "the evidence adds up to the score"
    assert body[0]["model"] in ("sklearn-logreg", "rules")
    # the evidence is worded with the labels the application sends, when it sends them
    details = lambda r: {s["signal"]: s["detail"] for s in r["signals"]}  # noqa: E731
    assert details(body[0])["Same block"] == "same block" and details(body[0])["Same shelter number"] == "B-02-S02"
    labelled = client.post("/duplicates", json={"pairs": [{"a": profile(shelter="B02S02", shelter_label="B-02-S02", block_code="B-02"), "b": profile(shelter="B02S02")}]}).json()["results"][0]
    assert details(labelled)["Same block"] == "B-02" and details(labelled)["Same shelter number"] == "B-02-S02"


def test_relatives_sharing_a_phone_are_not_flagged_and_the_score_is_calibrated_to_the_threshold():
    threshold = main.RULES["duplicates"]["threshold"]
    cousin = profile(head_name="Abdul Karim", shelter="B-02-S19", age=63, size=2)             # same phone and block, another person
    body = client.post("/duplicates", json={"pairs": [{"a": profile(), "b": cousin}]}).json()["results"][0]
    assert body["score"] < threshold
    if main.MODEL["duplicates"]:
        cutoff = main.MODEL["duplicates"]["cutoff"]
        assert main.calibrated_score(cutoff, cutoff, threshold) == threshold
        assert main.calibrated_score(1.0, cutoff, threshold) == 100 and main.calibrated_score(0.0, cutoff, threshold) == 0


def test_forecast_follows_the_trend_and_handles_empty_series():
    body = client.post("/forecast", json={"horizon_weeks": 2, "series": [
        {"key": "up", "values": [100, 110, 120, 130, 140, 150]},
        {"key": "flat", "values": [80, 80, 80, 80, 80, 80]},
        {"key": "none", "values": [0, 0, 0]},
        {"key": "short", "values": [0, 50, 60]},
    ]}).json()["results"]
    up, flat, none, short = body
    assert up["trend"] > 5 and up["forecast"] > 2 * 150
    assert abs(flat["trend"]) < 1 and 150 < flat["forecast"] < 170
    assert none["forecast"] == 0 and none["model"] == "rules"
    assert short["model"] == "rules" and short["forecast"] > 0
    assert up["model"] in ("statsmodels-backtest", "rules")
    assert up["method"] and "note" in up


def test_forecast_recognises_a_two_week_cycle_where_the_fixed_rule_fails():
    series = [200, 20, 210, 25, 190, 22, 205, 18, 200, 21]          # a point that distributes every second week
    result = client.post("/forecast", json={"horizon_weeks": 2, "series": [{"key": "dp", "values": series}]}).json()["results"][0]
    assert 180 < result["forecast"] < 260, "about one big and one small week"
    assert result["backtest"]["mae"] < result["backtest"]["rule_mae"] / 5
    fixed = main.forecasting.holt_fixed(series, 2.0)["forecast"]
    assert abs(fixed - 222) > abs(result["forecast"] - 222), "the fixed rule reads the cycle as a trend"
    five = client.post("/forecast", json={"horizon_weeks": 2, "series": [{"key": "new", "values": [40, 44, 50, 53, 58]}]}).json()["results"][0]
    assert five["model"] == "statsmodels-holt" and five["forecast"] > 2 * 58, "five weeks: fitted Holt, no backtest"


def test_triage_classifies_bangla_english_and_romanised_complaints():
    body = client.post("/triage", json={"texts": [
        {"key": 1, "text": "Volunteer at the Market Road counter asked 200 taka to give the card."},
        {"key": 2, "text": "পানির কল তিন দিন ধরে নষ্ট, Lower Valley ব্লকে কেউ ঠিক করতে আসেনি।"},
        {"key": 3, "text": "Rat e B-01 e alo nai, meyera latrine e jete bhoy pay."},
        {"key": 4, "text": "hello test message please ignore"},
    ]}).json()["results"]
    by_key = {r["key"]: r for r in body}
    assert by_key[1]["category"] == "staff_conduct" and by_key[1]["sensitive"] is True and by_key[1]["language"] == "en"
    assert by_key[2]["category"] == "services" and by_key[2]["language"] == "bn"
    assert by_key[3]["category"] == "safety" and by_key[3]["urgency"] in ("high", "critical") and by_key[3]["language"] == "bn-latn"
    assert by_key[4]["category"] is None and by_key[4]["confidence"] == 0
    assert all(r["model"] in ("sklearn-logreg", "rules") for r in body)


def test_language_label_tells_romanised_bangla_from_english():
    rules = main.RULES["triage"]
    for text, language in (("Amader ghore pani nai, keu ashe na.", "bn-latn"), ("B-03 e pani nai 3 din", "bn-latn"), ("Need tarpaulin urgently", "en"),
                           ("Rat problem in the kitchen", "en"), ("আমার নাম তালিকায় নেই", "bn"), ("Roof ভেঙে গেছে please", "mixed"), ("12345", "unknown")):
        assert main.detect_language(text, rules) == language, text


def test_protection_cases_are_restricted_even_when_worded_without_keywords():
    body = client.post("/triage", json={"texts": [
        {"key": 1, "text": "A staff member promised my sister a better shelter if she meets him alone."},
        {"key": 2, "text": "রাতে কিছু লোক এসে আমাদের ভয় দেখায়, বাচ্চারা ঘুমাতে পারে না।"},
        {"key": 3, "text": "Thank you for the new water point."},
    ]}).json()["results"]
    assert body[0]["sensitive"] is True and body[1]["sensitive"] is True
    assert body[2]["sensitive"] is False and body[2]["category"] == "feedback" and body[2]["urgency"] == "low"
    assert body[1]["urgency"] in ("high", "critical")


def test_bangla_script_and_romanised_bangla_share_features():
    from features import roman_text
    assert roman_text("পানি নেই") == "pani nei"
    assert roman_text("আমাদের ঘরের চাল দিয়ে পানি পড়ে") == "amader ghorer chal diye pani pore"
    assert roman_text("নিবন্ধন হয়নি") == "nibondhon hoyni"
    same = client.post("/triage", json={"texts": [{"key": "bn", "text": "নলকূপ নষ্ট, পানি নেই"}, {"key": "ro", "text": "nolkup noshto, pani nei"}]}).json()["results"]
    assert same[0]["category"] == same[1]["category"] == "services"


def test_urgency_words_always_raise_the_urgency():
    body = client.post("/triage", json={"texts": [{"key": 1, "text": "Suggestion: a separate queue for elderly people. Someone collapsed today, emergency."}]}).json()["results"][0]
    assert body["urgency"] in ("high", "critical")
    assert body["urgency_hits"]


def test_damage_photos_move_the_score_within_bounds_and_unusable_photos_are_ignored():
    sky = client.post("/damage", json={"checklist": {"roof_damage_pct": 10, "water": "dry", "structure": "stable"}, "photos": [photo((120, 170, 240))]}).json()
    assert 0 < sky["adjustment"] <= main.PHOTO_LIMIT
    assert sky["usable_photos"] == 1 and sky["photos"][0]["sky_fraction"] > 0.9
    dark = client.post("/damage", json={"checklist": {"roof_damage_pct": 10}, "photos": [photo((5, 5, 5), amp=3), {"name": "x", "content": "bm9wZQ=="}]}).json()
    assert dark["adjustment"] == 0 and dark["usable_photos"] == 0
    assert "error" in dark["photos"][1]
    assert client.post("/damage", json={"checklist": {}, "photos": []}).json()["adjustment"] == 0


def test_the_photo_model_reads_the_same_scene_alike_at_any_size():
    """A phone photo is far larger than the training pictures; the reading must not depend on that."""
    if not main.MODEL["damage"]:
        pytest.skip("models not trained")
    rng = random.Random(4)
    scene = Image.new("RGB", (160, 120))
    scene.putdata([tuple(180 + rng.randint(-18, 18) for _ in range(3)) for _ in range(160 * 120)])
    scene.paste((130, 175, 235), (0, 0, 160, 54))                      # 45% open sky
    scene.paste((140, 100, 55), (0, 96, 160, 120))                     # 20% mud
    readings = []
    for size, resample, quality in (((160, 120), Image.NEAREST, 85), ((640, 480), Image.NEAREST, 85), ((960, 720), Image.BICUBIC, 65)):
        buf = io.BytesIO()
        scene.resize(size, resample).save(buf, "JPEG", quality=quality)
        body = {"checklist": {}, "photos": [{"name": "p.jpg", "content": base64.b64encode(buf.getvalue()).decode()}]}
        readings.append(client.post("/damage", json=body).json()["visible_damage"])
    assert 40 <= min(readings) and max(readings) <= 65                  # 0.55·0.45/0.6 + 0.25·0.2/0.5 ≈ 51
    assert max(readings) - min(readings) <= 6, readings


def test_checklist_score_mirrors_the_php_rules():
    assert main.checklist_score({"roof_damage_pct": 100, "wall_damage_pct": 100, "floor": "washed_out", "structure": "collapsing", "water": "flooded", "exposure": "both"}) == 100
    assert main.checklist_score({"roof_damage_pct": 50, "wall_damage_pct": 0}) == 15
    assert main.checklist_score({}) == 0


def test_without_model_files_the_rules_take_over(monkeypatch):
    monkeypatch.setitem(main.MODEL, "triage", None)
    monkeypatch.setitem(main.MODEL, "duplicates", None)
    monkeypatch.setitem(main.MODEL, "damage", None)
    monkeypatch.setattr(main.forecasting, "Holt", None)
    triage = client.post("/triage", json={"texts": [{"key": 1, "text": "Volunteer asked 200 taka to give the card."}]}).json()["results"][0]
    assert triage["model"] == "rules" and triage["category"] == "staff_conduct"
    pair = client.post("/duplicates", json={"pairs": [{"a": profile(), "b": profile()}]}).json()["results"][0]
    assert pair["model"] == "rules" and pair["score"] == 100
    fc = client.post("/forecast", json={"horizon_weeks": 1, "series": [{"key": "up", "values": [100, 110, 120, 130, 140, 150]}]}).json()["results"][0]
    assert fc["model"] == "rules" and fc["forecast"] > 150
    dmg = client.post("/damage", json={"checklist": {"roof_damage_pct": 10, "structure": "stable", "water": "dry"}, "photos": [photo((120, 170, 240))]}).json()
    assert dmg["model"] == "rules" and dmg["adjustment"] > 0


def test_a_model_file_from_another_scikit_learn_release_counts_as_untrained(tmp_path):
    import joblib

    from features import library_versions, read_model

    current = library_versions()
    joblib.dump({"model": "anything", "versions": current}, tmp_path / "fits.joblib")
    joblib.dump({"model": "anything", "versions": {**current, "scikit-learn": "0.24.2"}}, tmp_path / "older.joblib")
    joblib.dump({"model": "anything"}, tmp_path / "unstamped.joblib")
    (tmp_path / "broken.joblib").write_bytes(b"not a model")

    assert read_model(tmp_path / "fits.joblib") == ({"model": "anything", "versions": current}, "")
    assert read_model(tmp_path / "older.joblib")[0] is None and "0.24.2" in read_model(tmp_path / "older.joblib")[1]
    assert read_model(tmp_path / "unstamped.joblib")[0] is None
    assert read_model(tmp_path / "broken.joblib")[0] is None and "unreadable" in read_model(tmp_path / "broken.joblib")[1]
    assert read_model(tmp_path / "missing.joblib") == (None, "not trained yet")
    # the shipped models were written by the release that is installed here, so the service uses them
    assert client.get("/").json()["notes"] == {}


def test_the_launcher_sets_the_service_address_in_env_only_when_it_is_empty(tmp_path):
    from link_laravel import link

    env = tmp_path / ".env"
    assert "No .env file" in link(env, "http://127.0.0.1:8100")
    env.write_bytes(b"APP_NAME=ReliefGrid\r\nML_SERVICE_URL=\r\nML_SERVICE_TIMEOUT=5\r\n")
    assert link(env, "http://127.0.0.1:8100").startswith("Wrote")
    assert env.read_bytes() == b"APP_NAME=ReliefGrid\r\nML_SERVICE_URL=http://127.0.0.1:8100\r\nML_SERVICE_TIMEOUT=5\r\n"      # line endings kept
    assert "already has" in link(env, "http://127.0.0.1:8100")
    assert "left as it is" in link(env, "http://127.0.0.1:9000") and b":8100" in env.read_bytes()
    env.write_bytes(b"APP_NAME=ReliefGrid")
    link(env, "http://127.0.0.1:8100")
    assert env.read_bytes() == b"APP_NAME=ReliefGrid\nML_SERVICE_URL=http://127.0.0.1:8100\n"
