"""
Point the Laravel application at this service: writes ML_SERVICE_URL into the .env file one folder up,
unless it already has a value. Called by START-ML-SERVICE.cmd / start-ml-service.sh; safe to run again.

    python link_laravel.py [http://127.0.0.1:8100]
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

KEY = "ML_SERVICE_URL"


def link(env: Path, url: str) -> str:
    """Returns the sentence to show; the file is only changed when the key is missing or empty."""
    if not env.exists():
        return f"No .env file next to the ml-service folder yet. After `copy .env.example .env`, put {KEY}={url} in it."
    with env.open(encoding="utf-8", newline="") as handle:      # newline="" keeps the file's own line endings
        text = handle.read()
    line = re.search(rf"(?m)^{KEY}[ \t]*=[ \t]*(.*?)[ \t]*\r?$", text)
    current = line.group(1).strip("\"'") if line else ""
    if current == url:
        return f".env already has {KEY}={url}"
    if current:
        return f".env has {KEY}={current} – left as it is (this service listens on {url})."
    eol = "\r\n" if "\r\n" in text else "\n"
    if line:
        text = text[:line.start()] + f"{KEY}={url}" + ("\r" if line.group(0).endswith("\r") else "") + text[line.end():]
    else:
        text = text + ("" if text.endswith(("\n", "\r")) or not text else eol) + f"{KEY}={url}{eol}"
    with env.open("w", encoding="utf-8", newline="") as handle:
        handle.write(text)
    return f"Wrote {KEY}={url} into .env – ReliefGrid now asks this service first and uses its own rules whenever it is not running."


if __name__ == "__main__":
    address = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8100"
    print("  " + link(Path(__file__).resolve().parent.parent / ".env", address))
