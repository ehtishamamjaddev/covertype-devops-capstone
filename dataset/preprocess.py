"""Reproducible preprocessing and stratified sampling script for UCI Covertype."""

from __future__ import annotations

import gzip
import json
from pathlib import Path
from zipfile import ZipFile

import pandas as pd

DATASET_DIR = Path(__file__).resolve().parent
DATA_ZIP = DATASET_DIR / "covertype.zip"
SAMPLE_CSV = DATASET_DIR / "sample_covertype.csv"
SAMPLE_INPUTS_CSV = DATASET_DIR / "sample_inputs.csv"
STATS_JSON = DATASET_DIR / "dataset_stats.json"

CONTINUOUS_COLUMNS = [
    "Elevation",
    "Aspect",
    "Slope",
    "Horizontal_Distance_To_Hydrology",
    "Vertical_Distance_To_Hydrology",
    "Horizontal_Distance_To_Roadways",
    "Hillshade_9am",
    "Hillshade_Noon",
    "Hillshade_3pm",
    "Horizontal_Distance_To_Fire_Points",
]
WILDERNESS_COLUMNS = [f"Wilderness_Area_{i}" for i in range(1, 5)]
SOIL_COLUMNS = [f"Soil_Type_{i}" for i in range(1, 41)]
FEATURE_COLUMNS = CONTINUOUS_COLUMNS + WILDERNESS_COLUMNS + SOIL_COLUMNS
ALL_COLUMNS = FEATURE_COLUMNS + ["Cover_Type"]

COVER_TYPES = {
    1: "Spruce / fir",
    2: "Lodgepole pine",
    3: "Ponderosa pine",
    4: "Cottonwood / willow",
    5: "Aspen",
    6: "Douglas-fir",
    7: "Krummholz",
}


def load_covertype(zip_path: Path = DATA_ZIP) -> pd.DataFrame:
    if not zip_path.is_file():
        raise FileNotFoundError(f"Dataset archive not found: {zip_path}")
    with ZipFile(zip_path) as archive:
        with archive.open("covtype.data.gz") as compressed:
            with gzip.GzipFile(fileobj=compressed) as source:
                return pd.read_csv(source, header=None, names=ALL_COLUMNS)


def main() -> None:
    df = load_covertype()
    class_counts = {
        str(int(k)): int(v)
        for k, v in df["Cover_Type"].value_counts().sort_index().items()
    }
    stats = {
        "rows": int(df.shape[0]),
        "columns": int(df.shape[1]),
        "features": len(FEATURE_COLUMNS),
        "missing_values": int(df.isna().sum().sum()),
        "duplicate_rows": int(df.duplicated().sum()),
        "classes": COVER_TYPES,
        "class_counts": class_counts,
        "continuous_ranges": {
            col: {"min": int(df[col].min()), "max": int(df[col].max())}
            for col in CONTINUOUS_COLUMNS
        },
    }

    # Build a deterministic 500-row stratified sample preserving class proportions.
    sample_parts = []
    total_rows = len(df)
    target_sample = 500
    for class_id, group in df.groupby("Cover_Type"):
        n = max(10, round(len(group) / total_rows * target_sample))
        sample_parts.append(group.sample(n=min(n, len(group)), random_state=42))
    sample_df = pd.concat(sample_parts, ignore_index=True)
    sample_df.to_csv(SAMPLE_CSV, index=False)

    # Keep first public observation (without target) for smoke tests.
    df.iloc[[0]][FEATURE_COLUMNS].to_csv(SAMPLE_INPUTS_CSV, index=False)
    STATS_JSON.write_text(json.dumps(stats, indent=2) + "\n", encoding="utf-8")

    print(f"Validated {stats['rows']:,} rows x {stats['columns']} columns.")
    print(f"Missing values: {stats['missing_values']} | Duplicate rows: {stats['duplicate_rows']}")
    print(f"Wrote {len(sample_df)} stratified rows to {SAMPLE_CSV.name}")
    print(f"Wrote statistics to {STATS_JSON.name}")


if __name__ == "__main__":
    main()
