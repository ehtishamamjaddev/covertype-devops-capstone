"""End-to-end integration test suite against the live Docker Compose stack."""

from __future__ import annotations

import json
import os
import sys
import urllib.error
import urllib.request
import uuid

FRONTEND_URL = os.getenv("FRONTEND_URL", "http://127.0.0.1:8080").rstrip("/")
BACKEND_URL = os.getenv("BACKEND_URL", "http://127.0.0.1:8000").rstrip("/")
ML_URL = os.getenv("ML_URL", "http://127.0.0.1:5000").rstrip("/")


def http_json(method: str, url: str, payload: dict | None = None, headers: dict | None = None) -> tuple[int, dict, dict]:
    req_headers = {"Accept": "application/json"}
    if headers:
        req_headers.update(headers)
    data = None
    if payload is not None:
        data = json.dumps(payload).encode("utf-8")
        req_headers["Content-Type"] = "application/json"

    req = urllib.request.Request(url, data=data, headers=req_headers, method=method)
    try:
        with urllib.request.urlopen(req, timeout=20) as resp:
            raw = resp.read().decode("utf-8")
            return resp.status, (json.loads(raw) if raw else {}), dict(resp.headers)
    except urllib.error.HTTPError as exc:
        raw = exc.read().decode("utf-8")
        try:
            body = json.loads(raw) if raw else {}
        except json.JSONDecodeError:
            body = {"raw": raw}
        return exc.code, body, dict(exc.headers)


def assert_eq(actual, expected, msg: str) -> None:
    if actual != expected:
        raise AssertionError(f"{msg}: expected {expected!r}, got {actual!r}")


def main() -> None:
    print(f"1. Checking Frontend SPA at {FRONTEND_URL} ...")
    with urllib.request.urlopen(f"{FRONTEND_URL}/", timeout=15) as resp:
        html = resp.read().decode("utf-8")
        assert_eq(resp.status, 200, "Frontend HTTP status")
        assert "Fieldnote / Forest" in html, "Frontend HTML missing expected app title"

    print(f"2. Checking ML microservice directly at {ML_URL}/health ...")
    status, ml_health, _ = http_json("GET", f"{ML_URL}/health")
    assert_eq(status, 200, "ML health status")
    assert_eq(ml_health.get("model_loaded"), True, "ML model_loaded")

    print(f"3. Checking PHP Backend API health & CORS at {BACKEND_URL}/api/health ...")
    status, php_health, headers = http_json(
        "GET",
        f"{BACKEND_URL}/api/health",
        headers={"Origin": "http://localhost:8080"},
    )
    assert_eq(status, 200, "PHP health status")
    assert_eq(php_health.get("service"), "backend-php", "PHP service name")
    assert_eq(php_health.get("model_loaded"), True, "PHP sees ML model loaded")
    cors_origin = headers.get("Access-Control-Allow-Origin") or headers.get("access-control-allow-origin")
    assert_eq(cors_origin, "http://localhost:8080", "CORS Access-Control-Allow-Origin header")

    print("4. Checking Frontend Nginx -> PHP API proxy (/api/metrics) ...")
    status, metrics, _ = http_json("GET", f"{FRONTEND_URL}/api/metrics")
    assert_eq(status, 200, "Proxied metrics status")
    assert metrics.get("accuracy", 0) > 0.7, f"Expected accuracy > 0.7, got {metrics.get('accuracy')}"

    print("5. Testing User Registration, Login, and /api/auth/me ...")
    email = f"e2e-{uuid.uuid4().hex[:8]}@covertype.local"
    password = "E2ePassword!2026"
    status, reg, _ = http_json(
        "POST",
        f"{FRONTEND_URL}/api/auth/register",
        {"name": "E2E Tester", "email": email, "password": password},
    )
    assert_eq(status, 201, "Register status")
    assert reg.get("token"), "Register must return token"

    status, login, _ = http_json(
        "POST",
        f"{FRONTEND_URL}/api/auth/login",
        {"email": email, "password": password},
    )
    assert_eq(status, 200, "Login status")
    token = login["token"]
    auth_headers = {"Authorization": f"Bearer {token}"}

    status, me, _ = http_json("GET", f"{FRONTEND_URL}/api/auth/me", headers=auth_headers)
    assert_eq(status, 200, "/api/auth/me status")
    assert_eq(me["user"]["email"], email, "Authenticated user email")

    print("6. Testing Forest Plot Catalog listing & detail retrieval ...")
    status, catalog, _ = http_json("GET", f"{FRONTEND_URL}/api/plots")
    assert_eq(status, 200, "Catalog status")
    assert catalog.get("count", 0) >= 7, "Expected at least 7 plots"

    plot_id = catalog["plots"][0]["id"]
    status, plot_detail, _ = http_json("GET", f"{FRONTEND_URL}/api/plots/{plot_id}")
    assert_eq(status, 200, "Plot detail status")
    features = plot_detail["plot"]["features"]
    assert_eq(len(features), 54, "Plot features count")

    print("7. Testing End-to-End ML Prediction orchestrated via Frontend -> PHP -> ML ...")
    status, pred, _ = http_json("POST", f"{FRONTEND_URL}/api/predict", features, headers=auth_headers)
    assert_eq(status, 200, "Predict status")
    assert_eq(pred.get("orchestrated_by"), "backend-php", "Prediction must be orchestrated by PHP")
    assert pred["prediction"]["id"] in range(1, 8), "Predicted class must be 1..7"
    assert_eq(len(pred["probabilities"]), 7, "Must return 7 class probabilities")
    record_id = pred["record_id"]

    print("8. Testing Prediction History persistence & cleanup (DELETE) ...")
    status, history, _ = http_json("GET", f"{FRONTEND_URL}/api/predictions?scope=mine", headers=auth_headers)
    assert_eq(status, 200, "History status")
    ids = [r["id"] for r in history["predictions"]]
    assert record_id in ids, f"Saved prediction {record_id} not found in history {ids}"

    status, deleted, _ = http_json("DELETE", f"{FRONTEND_URL}/api/predictions/{record_id}", headers=auth_headers)
    assert_eq(status, 200, "Delete prediction status")
    assert_eq(deleted.get("deleted"), True, "Deleted flag")

    print("9. Testing negative validation path (400 Bad Request) ...")
    bad = dict(features)
    bad["Elevation"] = 99999
    status, err, _ = http_json("POST", f"{FRONTEND_URL}/api/predict", bad, headers=auth_headers)
    assert_eq(status, 400, "Invalid payload status")

    print("ALL 9 END-TO-END CHECKS PASSED!")


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        print(f"E2E FAILED: {exc}", file=sys.stderr)
        sys.exit(1)
