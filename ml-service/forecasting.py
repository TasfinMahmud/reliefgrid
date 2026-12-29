"""
Demand forecasting for the ML service (Feature 6).

A weekly handover series is short (a few weeks to half a year) and can look very different from one
distribution point to the next: steady, growing, a new point that just opened, or a point that only
distributes every second week. No single method suits them all, so several simple ones are fitted, each is
tested on the series' own recent weeks ("rolling-origin" backtest), and the forecasts of the two that did
best are averaged:

    mean4        average of the last four weeks
    ses          simple exponential smoothing        (statsmodels, smoothing fitted)
    holt         Holt's linear trend                 (statsmodels, smoothing fitted)
    holt-damped  Holt with a damped trend            (statsmodels, smoothing fitted)
    biweekly     average of the same week of a two-week cycle
    holt-fixed   Holt with the fixed alpha / beta of config/forecast.php – the PHP rule, always available

The answer names the methods used and how the best of them and the fixed rule did in the backtest.
"""
from __future__ import annotations

import math
import warnings
from typing import Any, Callable

try:
    from statsmodels.tsa.holtwinters import Holt, SimpleExpSmoothing
except ImportError:  # pragma: no cover - the service then answers with the fixed rule
    Holt = SimpleExpSmoothing = None

MIN_WEEKS_FOR_SELECTION = 6     # shorter series: fitted Holt (4–5 weeks) or the fixed rule
ORDER = ["mean4", "ses", "holt-fixed", "holt-damped", "holt", "biweekly"]   # ties go to the simpler method
LABELS = {
    "mean4": "average of the last four weeks", "ses": "exponential smoothing", "holt": "Holt linear trend",
    "holt-damped": "Holt with damped trend", "biweekly": "two-week cycle average", "holt-fixed": "Holt with fixed smoothing",
}


def _steps_total(steps: list[float], horizon_weeks: float) -> float:
    """Sum of weekly forecasts over a horizon that may end inside a week (14 days = 2.0, 10 days = 1.43)."""
    whole = math.ceil(horizon_weeks)
    steps = [max(0.0, float(v)) for v in steps[:whole]]
    return sum(steps[:-1]) + steps[-1] * (horizon_weeks - (whole - 1)) if steps else 0.0


def holt_fixed(y: list[float], horizon_weeks: float, alpha: float = 0.5, beta: float = 0.3) -> dict[str, float]:
    """Holt's linear smoothing with fixed parameters – identical to DemandForecastService::smooth()."""
    level = float(y[0])
    trend = float(y[1] - y[0]) if len(y) > 1 else 0.0
    for t in range(1, len(y)):
        previous = level
        level = alpha * y[t] + (1 - alpha) * (level + trend)
        trend = beta * (level - previous) + (1 - beta) * trend
    forecast = max(0.0, level + trend * (horizon_weeks + 1) / 2) * horizon_weeks
    return {"level": max(0.0, level), "trend": trend, "forecast": forecast}


def _mean4(y: list[float], h: float) -> dict[str, float]:
    level = sum(y[-4:]) / len(y[-4:])
    return {"level": level, "trend": 0.0, "forecast": level * h}


def _biweekly(y: list[float], h: float) -> dict[str, float]:
    # week k ahead looks like the weeks at the same position of the two-week cycle
    steps = []
    for k in range(1, math.ceil(h) + 1):
        same = [y[i] for i in range(len(y) - 1, -1, -1) if (len(y) - 1 - i + k) % 2 == 0][:3]
        steps.append(sum(same) / len(same) if same else y[-1])
    total = _steps_total(steps, h)
    return {"level": total / h, "trend": 0.0, "forecast": total}


def _statsmodels(kind: str) -> Callable[[list[float], float], dict[str, float] | None]:
    def fit(y: list[float], h: float) -> dict[str, float] | None:
        if Holt is None or len(y) < 4:
            return None
        try:
            with warnings.catch_warnings():
                warnings.simplefilter("ignore")
                if kind == "ses":
                    model = SimpleExpSmoothing(y, initialization_method="estimated").fit(optimized=True)
                else:
                    model = Holt(y, damped_trend=(kind == "holt-damped"), initialization_method="estimated").fit(optimized=True)
                steps = [float(v) for v in model.forecast(math.ceil(h))]
        except Exception:  # noqa: BLE001 - a series the optimiser cannot handle is simply not a candidate
            return None
        if any(math.isnan(v) or math.isinf(v) for v in steps):
            return None
        params = model.params
        out = {"level": max(0.0, float(model.level[-1])), "trend": float(model.trend[-1]) if kind != "ses" else 0.0,
               "forecast": _steps_total(steps, h), "alpha": float(params.get("smoothing_level", float("nan")))}
        if kind != "ses":
            out["beta"] = float(params.get("smoothing_trend", float("nan")))
        if kind == "holt-damped":
            out["phi"] = float(params.get("damping_trend", float("nan")))
        return out
    return fit


def methods(alpha: float, beta: float) -> dict[str, Callable[[list[float], float], dict[str, float] | None]]:
    return {
        "mean4": _mean4,
        "ses": _statsmodels("ses"),
        "holt-fixed": lambda y, h: holt_fixed(y, h, alpha, beta),
        "holt-damped": _statsmodels("holt-damped"),
        "holt": _statsmodels("holt"),
        "biweekly": _biweekly,
    }


def backtest(y: list[float], horizon_weeks: float, candidates: dict[str, Callable], origins: int = 3) -> dict[str, float]:
    """Mean absolute error of each method when forecasting the last weeks of y from the weeks before them."""
    span = max(1, min(math.ceil(horizon_weeks), 2))          # weeks forecast at each origin (the data is short)
    errors: dict[str, list[float]] = {name: [] for name in candidates}
    for back in range(origins):
        cut = len(y) - span - back
        if cut < 4:
            break
        actual = sum(y[cut:cut + span])
        for name, method in candidates.items():
            result = method(y[:cut], float(span))
            if result is not None:
                errors[name].append(abs(result["forecast"] - actual))
    return {name: sum(e) / len(e) for name, e in errors.items() if e}


def forecast_series(values: list[float], horizon_weeks: float, alpha: float = 0.5, beta: float = 0.3, origins: int = 5) -> dict[str, Any]:
    """Level, weekly trend and total forecast for the horizon, with the methods used and their backtest."""
    first = next((i for i, v in enumerate(values) if v > 0), None)
    if first is None:
        return {"level": 0.0, "trend": 0.0, "forecast": 0.0, "model": "rules", "method": "none", "note": "no handovers yet"}
    y = [float(v) for v in values[first:]]
    candidates = methods(alpha, beta)
    rule = holt_fixed(y, horizon_weeks, alpha, beta)
    scores: dict[str, float] = {}
    used: list[str] = ["holt-fixed"]
    fitted: list[dict[str, float]] = [rule]

    if Holt is not None and len(y) >= MIN_WEEKS_FOR_SELECTION:
        # the two methods that forecast this series' own recent weeks best, averaged
        scores = backtest(y, horizon_weeks, candidates, origins)
        ranked = sorted(scores, key=lambda name: (round(scores[name], 6), ORDER.index(name)))
        picked = [(name, candidates[name](y, horizon_weeks)) for name in ranked]
        picked = [(name, result) for name, result in picked if result is not None][:2]
        if picked:
            used, fitted = [name for name, _ in picked], [result for _, result in picked]
    elif Holt is not None and len(y) >= 4:
        result = candidates["holt"](y, horizon_weeks)
        if result is not None:
            used, fitted = ["holt"], [result]

    level = sum(r["level"] for r in fitted) / len(fitted)
    trend = sum(r["trend"] for r in fitted) / len(fitted)
    total = sum(r["forecast"] for r in fitted) / len(fitted)
    learned = bool(scores) or used == ["holt"]
    out: dict[str, Any] = {
        "level": round(level, 2), "trend": round(trend, 2), "forecast": round(max(0.0, total), 2),
        "model": ("statsmodels-backtest" if scores else "statsmodels-holt") if learned else "rules",
        "method": "+".join(used), "weeks_fitted": len(y),
    }
    if scores:
        out["backtest"] = {"mae": round(scores[used[0]], 2), "rule_mae": round(scores.get("holt-fixed", float("nan")), 2), "origins": origins,
                           "all": {name: round(v, 2) for name, v in scores.items()}}
        names = " and ".join(LABELS[name] for name in used)
        out["note"] = (f"{names}: the {'two methods' if len(used) > 1 else 'method'} that forecast this point's recent weeks best "
                       f"(error {out['backtest']['mae']:g} against {out['backtest']['rule_mae']:g} for the fixed rule)")
    elif learned:
        out["note"] = f"{LABELS['holt']} with fitted smoothing; too few weeks for a backtest"
        out["alpha"], out["beta"] = round(fitted[0].get("alpha", alpha), 2), round(fitted[0].get("beta", beta), 2)
    else:
        out["note"] = f"{LABELS['holt-fixed']} (alpha {alpha:g}, beta {beta:g}); too few weeks to fit a model"
    return out
