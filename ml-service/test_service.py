"""
Tests of the ML service: run `pip install -r requirements-dev.txt && python -m pytest` inside ml-service/.
They exercise the four endpoints through FastAPI's test client with the trained models when present.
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
    assert up["model"] in ("statsmodels-holt", "rules")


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
    assert by_key[3]["category"] == "safety" and by_key[3]["urgency"] in ("high", "critical")
    assert by_key[4]["category"] is None and by_key[4]["confidence"] == 0
    assert all(r["model"] in ("sklearn-logreg", "rules") for r in body)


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


def test_checklist_score_mirrors_the_php_rules():
    assert main.checklist_score({"roof_damage_pct": 100, "wall_damage_pct": 100, "floor": "washed_out", "structure": "collapsing", "water": "flooded", "exposure": "both"}) == 100
    assert main.checklist_score({"roof_damage_pct": 50, "wall_damage_pct": 0}) == 15
    assert main.checklist_score({}) == 0


def test_without_model_files_the_rules_take_over(monkeypatch):
    monkeypatch.setitem(main.MODEL, "triage", None)
    monkeypatch.setitem(main.MODEL, "duplicates", None)
    monkeypatch.setitem(main.MODEL, "damage", None)
    monkeypatch.setattr(main, "Holt", None)
    triage = client.post("/triage", json={"texts": [{"key": 1, "text": "Volunteer asked 200 taka to give the card."}]}).json()["results"][0]
    assert triage["model"] == "rules" and triage["category"] == "staff_conduct"
    pair = client.post("/duplicates", json={"pairs": [{"a": profile(), "b": profile()}]}).json()["results"][0]
    assert pair["model"] == "rules" and pair["score"] == 100
    fc = client.post("/forecast", json={"horizon_weeks": 1, "series": [{"key": "up", "values": [100, 110, 120, 130, 140, 150]}]}).json()["results"][0]
    assert fc["model"] == "rules" and fc["forecast"] > 150
    dmg = client.post("/damage", json={"checklist": {"roof_damage_pct": 10, "structure": "stable", "water": "dry"}, "photos": [photo((120, 170, 240))]}).json()
    assert dmg["model"] == "rules" and dmg["adjustment"] > 0
