"""Unit tests for the Covertype ML inference microservice."""

from __future__ import annotations

import copy

from app.app import app
from app.schema import FEATURES, SAMPLE_INPUT


def test_health_endpoint():
    client = app.test_client()
    response = client.get("/health")
    assert response.status_code == 200
    body = response.get_json()
    assert body["service"] == "ml-service"
    assert body["features"] == 54
    assert body["classes"] == 7


def test_schema_endpoint():
    client = app.test_client()
    response = client.get("/schema")
    assert response.status_code == 200
    body = response.get_json()
    assert body["feature_count"] == len(FEATURES)
    assert len(body["classes"]) == 7
    assert set(body["sample"].keys()) == set(FEATURES)


def test_predict_rejects_missing_features():
    client = app.test_client()
    bad = copy.deepcopy(SAMPLE_INPUT)
    del bad["Elevation"]
    response = client.post("/predict", json=bad)
    assert response.status_code == 400
    body = response.get_json()
    assert body["error"] == "Invalid input"
    assert any("Missing features" in d for d in body["details"])


def test_predict_rejects_multiple_wilderness_areas():
    client = app.test_client()
    bad = copy.deepcopy(SAMPLE_INPUT)
    bad["Wilderness_Area_1"] = 1
    bad["Wilderness_Area_2"] = 1
    response = client.post("/predict", json=bad)
    assert response.status_code == 400
    assert any("wilderness" in d.lower() for d in response.get_json()["details"])


def test_predict_rejects_boolean_indicator():
    client = app.test_client()
    bad = copy.deepcopy(SAMPLE_INPUT)
    bad["Soil_Type_29"] = True
    response = client.post("/predict", json=bad)
    assert response.status_code == 400
    assert any("Soil_Type_29" in d for d in response.get_json()["details"])


def test_predict_valid_sample_when_model_loaded():
    client = app.test_client()
    health = client.get("/health").get_json()
    if not health["model_loaded"]:
        response = client.post("/predict", json=SAMPLE_INPUT)
        assert response.status_code == 503
        return
    response = client.post("/predict", json=SAMPLE_INPUT)
    assert response.status_code == 200
    body = response.get_json()
    assert body["prediction"]["id"] in range(1, 8)
    assert len(body["probabilities"]) == 7
    assert abs(sum(body["probabilities"].values()) - 1.0) < 1e-3
