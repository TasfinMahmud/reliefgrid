@echo off
rem  Double-click to run the ReliefGrid ML service on this computer.
rem  First run: creates ml-service\.venv and installs the packages (needs internet, a few minutes).
rem  Every run: retrains a model only if its file does not fit the installed scikit-learn,
rem  puts ML_SERVICE_URL into the Laravel .env if it is empty, and starts the service on port 8100.
setlocal
cd /d "%~dp0"
title ReliefGrid ML service
echo.
echo   ReliefGrid ML service - optional, the application works without it
echo   -------------------------------------------------------------------
echo.

set "PY=python"
where py >nul 2>nul
if not errorlevel 1 set "PY=py -3"

%PY% -c "import sys; raise SystemExit(0 if sys.version_info >= (3, 10) else 1)" >nul 2>nul
if errorlevel 1 (
  echo   Python 3.10 or newer was not found.
  echo   Install it from https://www.python.org/downloads/ and tick "Add python.exe to PATH",
  echo   then double-click this file again.
  echo.
  pause
  exit /b 1
)

if not exist ".venv\Scripts\python.exe" (
  echo   First run: creating a private Python environment in ml-service\.venv ...
  %PY% -m venv .venv
)
if not exist ".venv\Scripts\python.exe" (
  echo   The Python environment could not be created. See the message above.
  echo.
  pause
  exit /b 1
)

".venv\Scripts\python.exe" -c "import fastapi, uvicorn, sklearn, statsmodels, PIL, joblib, numpy" >nul 2>nul
if errorlevel 1 (
  echo   Installing the Python packages, one time only. This takes a few minutes ...
  ".venv\Scripts\python.exe" -m pip install --disable-pip-version-check -r requirements.txt
)
".venv\Scripts\python.exe" -c "import fastapi, uvicorn, sklearn, statsmodels, PIL, joblib, numpy" >nul 2>nul
if errorlevel 1 (
  echo.
  echo   The packages could not be installed. Check the internet connection and the message above.
  echo.
  pause
  exit /b 1
)

".venv\Scripts\python.exe" train.py --if-needed
if errorlevel 1 (
  echo.
  echo   Training failed. See the message above.
  echo.
  pause
  exit /b 1
)
".venv\Scripts\python.exe" link_laravel.py

echo.
echo   Running on http://127.0.0.1:8100   (try it: http://127.0.0.1:8100/docs)
echo   Leave this window open while you use ReliefGrid. Close it to stop the service;
echo   the application then goes back to its own rules by itself.
echo.
".venv\Scripts\python.exe" -m uvicorn main:app --host 127.0.0.1 --port 8100
echo.
echo   The service has stopped.
pause
