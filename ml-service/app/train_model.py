"""Train and export the Covertype HistGradientBoosting pipeline and comparison metrics."""

from __future__ import annotations

import gzip
import json
import os
import time
from pathlib import Path
from zipfile import ZipFile

import joblib
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import HistGradientBoostingClassifier
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, balanced_accuracy_score, f1_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler

from app.schema import COVER_TYPES, FEATURES, NUMERIC_FEATURES

ROOT = Path(__file__).resolve().parents[1]
REPO_ROOT = ROOT.parent
DATA_ZIP = Path(os.getenv("DATA_ZIP", str(REPO_ROOT / "dataset" / "covertype.zip")))
MODEL_PATH = Path(os.getenv("MODEL_PATH", str(ROOT / "models" / "model_bundle.joblib")))
METRICS_PATH = Path(os.getenv("METRICS_PATH", str(ROOT / "models" / "model-metrics.json")))
RANDOM_STATE = 42


def load_training_data() -> tuple[pd.DataFrame, pd.Series]:
    if not DATA_ZIP.is_file():
        raise FileNotFoundError(f"Dataset archive not found: {DATA_ZIP}")

    columns = FEATURES + ["Cover_Type"]
    with ZipFile(DATA_ZIP) as archive:
        with archive.open("covtype.data.gz") as compressed:
            with gzip.GzipFile(fileobj=compressed) as source:
                frame = pd.read_csv(source, header=None, names=columns)
    return frame[FEATURES], frame["Cover_Type"].astype(int)


def main() -> None:
    features, target = load_training_data()
    x_train, x_test, y_train, y_test = train_test_split(
        features,
        target,
        test_size=0.20,
        random_state=RANDOM_STATE,
        stratify=target,
    )

    numeric_names = [item["name"] for item in NUMERIC_FEATURES]

    # 1. Baseline model from notebook: Multinomial Logistic Regression (standardized)
    linear_preprocessor = ColumnTransformer(
        [
            (
                "numeric",
                Pipeline(
                    [
                        ("imputer", SimpleImputer(strategy="median")),
                        ("scaler", StandardScaler()),
                    ]
                ),
                numeric_names,
            ),
            ("indicators", SimpleImputer(strategy="most_frequent"), FEATURES[10:]),
        ],
        remainder="drop",
    )
    baseline_pipeline = Pipeline(
        [
            ("preprocessor", linear_preprocessor),
            (
                "classifier",
                LogisticRegression(
                    solver="lbfgs",
                    max_iter=300,
                    class_weight="balanced",
                    random_state=RANDOM_STATE,
                ),
            ),
        ]
    )

    baseline_cap = int(os.getenv("BASELINE_MAX_ROWS", "60000"))
    if baseline_cap > 0 and len(x_train) > baseline_cap:
        bx_train, _, by_train, _ = train_test_split(
            x_train,
            y_train,
            train_size=baseline_cap,
            random_state=RANDOM_STATE,
            stratify=y_train,
        )
    else:
        bx_train, by_train = x_train, y_train

    print(f"Training baseline Logistic Regression on {len(bx_train):,} rows...", flush=True)
    t0 = time.perf_counter()
    baseline_pipeline.fit(bx_train, by_train)
    baseline_pred = baseline_pipeline.predict(x_test)
    baseline_metrics = {
        "model": "Multinomial Logistic Regression (Baseline)",
        "training_rows": int(len(bx_train)),
        "fit_seconds": round(time.perf_counter() - t0, 2),
        "accuracy": round(float(accuracy_score(y_test, baseline_pred)), 4),
        "balanced_accuracy": round(float(balanced_accuracy_score(y_test, baseline_pred)), 4),
        "macro_f1": round(float(f1_score(y_test, baseline_pred, average="macro")), 4),
        "weighted_f1": round(float(f1_score(y_test, baseline_pred, average="weighted")), 4),
    }

    # 2. Primary production model from notebook: Histogram Gradient Boosting
    tree_preprocessor = ColumnTransformer(
        [
            ("numeric", SimpleImputer(strategy="median"), numeric_names),
            ("indicators", SimpleImputer(strategy="most_frequent"), FEATURES[10:]),
        ],
        remainder="drop",
    )
    max_iter = int(os.getenv("HGB_MAX_ITER", "150"))
    pipeline = Pipeline(
        [
            ("preprocessor", tree_preprocessor),
            (
                "classifier",
                HistGradientBoostingClassifier(
                    max_iter=max_iter,
                    learning_rate=0.1,
                    max_leaf_nodes=31,
                    l2_regularization=1.0,
                    random_state=RANDOM_STATE,
                ),
            ),
        ]
    )

    print(f"Training HistGradientBoosting on {len(x_train):,} rows (max_iter={max_iter})...", flush=True)
    t1 = time.perf_counter()
    pipeline.fit(x_train, y_train)
    predicted = pipeline.predict(x_test)
    primary_metrics = {
        "model": "Histogram Gradient Boosting",
        "training_rows": int(len(x_train)),
        "fit_seconds": round(time.perf_counter() - t1, 2),
        "accuracy": round(float(accuracy_score(y_test, predicted)), 4),
        "balanced_accuracy": round(float(balanced_accuracy_score(y_test, predicted)), 4),
        "macro_f1": round(float(f1_score(y_test, predicted, average="macro")), 4),
        "weighted_f1": round(float(f1_score(y_test, predicted, average="weighted")), 4),
    }

    metrics = {
        "model": primary_metrics["model"],
        "model_version": "1.0.0",
        "split": "stratified 80/20 holdout",
        "random_state": RANDOM_STATE,
        "training_rows": int(len(x_train)),
        "holdout_rows": int(len(x_test)),
        "features": len(FEATURES),
        "classes": {str(key): value for key, value in COVER_TYPES.items()},
        "accuracy": primary_metrics["accuracy"],
        "balanced_accuracy": primary_metrics["balanced_accuracy"],
        "macro_f1": primary_metrics["macro_f1"],
        "weighted_f1": primary_metrics["weighted_f1"],
        "comparison": [baseline_metrics, primary_metrics],
    }

    MODEL_PATH.parent.mkdir(parents=True, exist_ok=True)
    METRICS_PATH.parent.mkdir(parents=True, exist_ok=True)
    bundle = {
        "pipeline": pipeline,
        "features": FEATURES,
        "task": "multiclass_classification",
        "model_name": "Histogram Gradient Boosting",
        "model_version": "1.0.0",
        "classes": COVER_TYPES,
        "random_state": RANDOM_STATE,
        "training_rows": int(len(x_train)),
    }
    joblib.dump(bundle, MODEL_PATH, compress=3)
    METRICS_PATH.write_text(json.dumps(metrics, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(metrics, indent=2))
    print(f"Saved model bundle to {MODEL_PATH}")


if __name__ == "__main__":
    main()
