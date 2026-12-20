# UCI Forest Cover Type (`covertype`) Dataset — Data Dictionary

## Source & Citation

- **Dataset Name:** Forest Cover Type (`Covertype`)
- **Source:** UCI Machine Learning Repository (Dataset ID 31)
- **URL:** https://archive.ics.uci.edu/dataset/31/covertype
- **Archive Included:** `dataset/covertype.zip` (`covtype.data.gz`, 11.25 MB compressed — under the 100 MB GitHub limit)
- **Original Citation:** Blackard, J. A., & Dean, D. J. (1999). *Comparative accuracies of artificial neural networks and discriminant analysis in predicting forest cover types from cartographic variables.* Computers and Electronics in Agriculture, 24(3), 131–151.
- **Notebook:** `dataset/Covertype_ML_Comparison.ipynb`

## Dataset Overview

- **Total observations:** 581,012 forest map cells (30 m × 30 m patches from Roosevelt National Forest, northern Colorado, USA)
- **Predictor features:** 54 (10 continuous terrain measurements, 4 binary wilderness area indicators, 40 binary soil type indicators)
- **Target column:** `Cover_Type` (integer 1–7, multiclass classification)
- **Missing values:** None reported (defensive median / most-frequent imputation still included in sklearn pipeline)
- **Split protocol:** Stratified 80/20 holdout (`random_state=42`) — 464,809 train rows / 116,203 holdout test rows

## Target Classes (`Cover_Type`)

| Class ID | Cover Type Name | Ecological Notes |
|---:|---|---|
| 1 | Spruce / fir | High-elevation subalpine conifers |
| 2 | Lodgepole pine | Dominant mid-to-high elevation pine forest |
| 3 | Ponderosa pine | Lower montane, drier slopes |
| 4 | Cottonwood / willow | Riparian corridors, lowest elevations |
| 5 | Aspen | Deciduous stands on moist mid-elevation slopes |
| 6 | Douglas-fir | Cool, shaded montane slopes |
| 7 | Krummholz | Wind-sculpted timberline vegetation |

## Feature Definitions (54 Predictors)

### Continuous Terrain Features (Columns 1–10)

| # | Column Name | Unit | Observed Range | Description |
|---:|---|---|---|---|
| 1 | `Elevation` | meters | 1859 – 3858 | Elevation above sea level |
| 2 | `Aspect` | degrees | 0 – 360 | Azimuth compass direction |
| 3 | `Slope` | degrees | 0 – 66 | Surface slope steepness |
| 4 | `Horizontal_Distance_To_Hydrology` | meters | 0 – 1397 | Horizontal distance to nearest surface water |
| 5 | `Vertical_Distance_To_Hydrology` | meters | -173 – 601 | Vertical distance to nearest surface water |
| 6 | `Horizontal_Distance_To_Roadways` | meters | 0 – 7117 | Horizontal distance to nearest roadway |
| 7 | `Hillshade_9am` | index | 0 – 255 | Hillshade index at 9:00 AM, summer solstice |
| 8 | `Hillshade_Noon` | index | 0 – 255 | Hillshade index at noon, summer solstice |
| 9 | `Hillshade_3pm` | index | 0 – 255 | Hillshade index at 3:00 PM, summer solstice |
| 10 | `Horizontal_Distance_To_Fire_Points` | meters | 0 – 7173 | Horizontal distance to nearest wildfire ignition point |

### Binary Wilderness Area Indicators (Columns 11–14)

Exactly **one** of `Wilderness_Area_1` … `Wilderness_Area_4` equals `1` per record:

1. `Wilderness_Area_1` — Rawah Wilderness Area
2. `Wilderness_Area_2` — Neota Wilderness Area
3. `Wilderness_Area_3` — Comanche Peak Wilderness Area
4. `Wilderness_Area_4` — Cache la Poudre Wilderness Area

### Binary Soil Type Indicators (Columns 15–54)

`Soil_Type_1` … `Soil_Type_40` correspond to USFS Ecological Landtype Units (ELUs). Exactly **one** indicator equals `1` per record.

## Reproducible Preprocessing

Run `python dataset/preprocess.py` to:
1. Validate `dataset/covertype.zip` integrity, row count, column count, missing values, and class distribution.
2. Export a 500-row stratified sample (`dataset/sample_covertype.csv`) with headers for inspection and API catalog seeding.
3. Export a single feature-only JSON/CSV payload (`dataset/sample_inputs.csv`).
