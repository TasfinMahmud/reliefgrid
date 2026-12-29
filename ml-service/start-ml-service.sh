#!/usr/bin/env sh
# macOS / Linux twin of START-ML-SERVICE.cmd: environment, packages, models, .env, then the service.
set -e
cd "$(dirname "$0")"
PORT="${PORT:-8100}"
PY="${PYTHON:-python3}"

"$PY" -c "import sys; raise SystemExit(0 if sys.version_info >= (3, 10) else 1)" || { echo "Python 3.10 or newer is needed."; exit 1; }
[ -x .venv/bin/python ] || { echo "First run: creating ml-service/.venv ..."; "$PY" -m venv .venv; }
.venv/bin/python -c "import fastapi, uvicorn, sklearn, statsmodels, PIL, joblib, numpy" 2>/dev/null || {
    echo "Installing the Python packages, one time only ..."
    .venv/bin/python -m pip install --disable-pip-version-check -r requirements.txt
}
.venv/bin/python train.py --if-needed
.venv/bin/python link_laravel.py "http://127.0.0.1:$PORT"
echo
echo "Running on http://127.0.0.1:$PORT (try it: http://127.0.0.1:$PORT/docs). Ctrl+C stops it;"
echo "the application then goes back to its own rules by itself."
exec .venv/bin/python -m uvicorn main:app --host 127.0.0.1 --port "$PORT"
