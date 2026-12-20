"""Flask JSON microservice for Covertype ML inference (invoked by PHP backend)."""

from __future__ import annotations

import json
import math
import os
from pathlib import Path
from typing import Any

import joblib
import pandas as pd
from flask import Flask, jsonify, request

from app.schema import (
    COVER_TYPES,
    FEATURES,
    NUMERIC_FEATURES,
    SAMPLE_INPUT,
    SOIL_FEATURES,
    WILDERNESS_FEATURES,
)

BASE = Path(__file__).resolve().parents[1]
BUNDLE_PATH = Path(os.getenv("MODEL_PATH", str(BASE / "models" / "model_bundle.joblib")))
METRICS_PATH = Path(os.getenv("METRICS_PATH", str(BASE / "models" / "model-metrics.json")))
app = Flask(__name__)

_BUNDLE_CACHE: dict[str, Any] | None = None
_BUNDLE_MTIME: float | None = None


def load_bundle() -> dict[str, Any] | None:
    global _BUNDLE_CACHE, _BUNDLE_MTIME
    if not BUNDLE_PATH.is_file():
        return None
    mtime = BUNDLE_PATH.stat().st_mtime
    if _BUNDLE_CACHE is None or _BUNDLE_MTIME != mtime:
        _BUNDLE_CACHE = joblib.load(BUNDLE_PATH)
        _BUNDLE_MTIME = mtime
    return _BUNDLE_CACHE


def load_metrics() -> dict[str, Any] | None:
    if not METRICS_PATH.is_file():
        return None
    return json.loads(METRICS_PATH.read_text(encoding="utf-8"))


@app.get("/")
def index():
    bundle = load_bundle()
    return jsonify(
        service="Covertype ML Inference Microservice",
        version="1.0.0",
        status="ok",
        endpoints={
            "health": "/health",
            "schema": "/schema",
            "metrics": "/metrics",
            "predict": "POST /predict",
        },
        model_loaded=bundle is not None,
    )


@app.get("/health")
def health():
    bundle = load_bundle()
    return jsonify(
        status="ok" if bundle else "model_not_ready",
        service="ml-service",
        model_loaded=bool(bundle),
        model_name=bundle.get("model_name") if bundle else None,
        model_version=bundle.get("model_version") if bundle else None,
        features=len(FEATURES),
        classes=len(COVER_TYPES),
        task="multiclass_classification",
    )


@app.get("/schema")
def schema():
    return jsonify(
        task="multiclass_classification",
        feature_count=len(FEATURES),
        numeric_features=NUMERIC_FEATURES,
        wilderness_features=WILDERNESS_FEATURES,
        soil_features=SOIL_FEATURES,
        classes=[{"id": key, "name": name} for key, name in COVER_TYPES.items()],
        sample=SAMPLE_INPUT,
    )


@app.get("/metrics")
def metrics():
    data = load_metrics()
    if data is None:
        return jsonify(error="Model metrics are not available yet."), 404
    return jsonify(data)


def validate_payload(data: Any) -> tuple[pd.DataFrame | None, list[str]]:
    if not isinstance(data, dict):
        return None, ["Expected a JSON object containing all 54 feature values."]
    missing = [name for name in FEATURES if name not in data]
    extra = [name for name in data if name not in FEATURES]
    issues: list[str] = []
    if missing:
        issues.append(f"Missing features: {', '.join(missing[:10])}{'...' if len(missing) > 10 else ''}")
    if extra:
        issues.append(f"Unexpected features: {', '.join(extra[:10])}{'...' if len(extra) > 10 else ''}")
    if issues:
        return None, issues

    for definition in NUMERIC_FEATURES:
        name = definition["name"]
        value = data[name]
        if isinstance(value, bool) or not isinstance(value, (int, float)):
            issues.append(f"{name} must be a number.")
        elif not math.isfinite(value) or not float(value).is_integer():
            issues.append(f"{name} must be a whole number.")
        elif not definition["min"] <= value <= definition["max"]:
            issues.append(f"{name} must be between {definition['min']} and {definition['max']}.")

    for name in WILDERNESS_FEATURES + SOIL_FEATURES:
        value = data[name]
        if isinstance(value, bool) or value not in (0, 1):
            issues.append(f"{name} must be either 0 or 1.")

    if not issues:
        if sum(int(data[name]) for name in WILDERNESS_FEATURES) != 1:
            issues.append("Select exactly one wilderness area.")
        if sum(int(data[name]) for name in SOIL_FEATURES) != 1:
            issues.append("Select exactly one soil type.")

    if issues:
        return None, issues
    return pd.DataFrame([[data[name] for name in FEATURES]], columns=FEATURES), []


@app.post("/predict")
def predict():
    frame, issues = validate_payload(request.get_json(silent=True))
    if issues:
        return jsonify(error="Invalid input", details=issues), 400
    bundle = load_bundle()
    if bundle is None:
        return jsonify(error="Model bundle is not installed. Run training first."), 503

    try:
        model = bundle["pipeline"]
        class_id = int(model.predict(frame)[0])
        probabilities = model.predict_proba(frame)[0]
        probability_by_class = {
            str(int(label)): round(float(probability), 6)
            for label, probability in zip(model.classes_, probabilities)
        }
        return jsonify(
            prediction={"id": class_id, "name": COVER_TYPES[class_id]},
            probabilities=probability_by_class,
            model=bundle.get("model_name", "Covertype classifier"),
            model_version=bundle.get("model_version", "1.0.0"),
            disclaimer="Research and teaching prototype. Not a field survey or land-management recommendation.",
        )
    except (ValueError, TypeError, KeyError) as exc:
        return jsonify(error="Prediction could not be produced", details=[str(exc)]), 400
    except Exception:
        app.logger.exception("Prediction processing failed")
        return jsonify(error="Prediction processing failed"), 500


if __name__ == "__main__":
    host = os.getenv("FLASK_HOST", "0.0.0.0")
    port = int(os.getenv("FLASK_PORT", "5000"))
    app.run(host=host, port=port, debug=False)
