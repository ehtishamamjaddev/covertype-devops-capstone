# Fieldnote / Forest — Covertype Multi-Technology DevOps Capstone

End-to-end, containerized full-stack research platform built for the **UCI Forest Cover Type (`covertype`)** classification project — implementing **all 5 Modules (Steps 1–8 of the capstone pipeline: Research & Dataset → Multi-Tech Stack → Git & GitHub → Decoupled & E2E CI → Docker & Compose → AWS EC2 → Ansible Automation → IEEE LaTeX Journal Manuscript)**.

## 1. Research Contribution & Dataset

- **Problem Statement:** Seven-class multiclass forest cover type prediction (`Cover_Type` 1–7) from 54 cartographic variables (10 continuous terrain measurements, 4 wilderness area indicators, 40 soil type indicators).
- **Dataset:** UCI Machine Learning Repository — Covertype (Dataset ID 31): <https://archive.ics.uci.edu/dataset/31/covertype>
  - Included archive: `dataset/covertype.zip` (`covtype.data.gz`, 581,012 rows × 55 columns, 11.25 MB compressed).
  - Full documentation: [dataset/DATA_DICTIONARY.md](dataset/DATA_DICTIONARY.md).
  - Notebook: [dataset/Covertype_ML_Comparison.ipynb](dataset/Covertype_ML_Comparison.ipynb).
  - Baseline citation: Blackard, J. A., & Dean, D. J. (1999). *Comparative accuracies of artificial neural networks and discriminant analysis in predicting forest cover types from cartographic variables.* Computers and Electronics in Agriculture, 24(3), 131–151.
- **Models Compared:**
  - **Baseline:** Multinomial Logistic Regression (`class_weight='balanced'`, standardized numeric features).
  - **Tree Ensemble:** Random Forest (`n_estimators=250`, `class_weight='balanced_subsample'`).
  - **Production Model:** Histogram Gradient Boosting (`HistGradientBoostingClassifier`, `max_iter=150`, `learning_rate=0.1`, `l2_regularization=1.0`, stratified 80/20 holdout split, `random_state=42`).
- **Evaluation Metrics:** Written reproducibly by `ml-service/app/train_model.py` to `ml-service/models/model-metrics.json` and exposed live via `GET /api/metrics`.

## 2. Multi-Technology Architecture

```text
Browser (http://localhost:8080)
        │
        ▼
┌─────────────────────────────────┐
│  frontend (Angular 22 + Nginx)  │  Port 8080 -> 80
│  • Predict / Catalog / History  │
│  • Proxies /api/* to PHP tier   │
└────────────────┬────────────────┘
                 │  Docker bridge network: covertype-net
                 ▼
┌─────────────────────────────────┐
│  backend-php (PHP 8.3 + Apache) │  Port 8000 -> 80
│  • Mandatory PHP REST API       │
│  • Composer, PHPStan, PHPUnit   │
│  • Auth (HMAC JWT), CORS        │
│  • SQLite persistence (volume)  │
└────────────────┬────────────────┘
                 │  HTTP JSON (http://ml-service:5000)
                 ▼
┌─────────────────────────────────┐
│  ml-service (Python 3.12 Flask) │  Port 5000 -> 5000
│  • Gunicorn WSGI server         │
│  • scikit-learn pipeline        │
│  • /health /schema /metrics     │
│  • POST /predict                │
└─────────────────────────────────┘
```

## 3. Repository Structure

```text
.
├── backend-php/                  # Mandatory PHP 8.3 REST API (Composer, PHPStan, PHPUnit, Dockerfile)
├── ml-service/                   # Python 3.12 Flask + Gunicorn ML inference microservice
├── frontend/                     # Angular 22 UI + Nginx reverse proxy (ESLint, unit tests, Dockerfile)
├── dataset/                      # covertype.zip, notebook, DATA_DICTIONARY.md, preprocess.py
├── ansible/                      # inventory.ini, install_monitoring.yml, ansible_run.log
├── deploy/aws-ec2/               # ec2-bootstrap.sh, security-group-rules.json, AWS_EC2_DEPLOYMENT.md
├── paper/                        # IEEE LaTeX source (main.tex, references.bib, figures/) + Journal_Manuscript.pdf
├── tests/e2e/test_e2e.py         # Live full-stack E2E integration tests
├── .github/workflows/
│   ├── backend-ci.yml            # Pipeline 1: Independent PHP + ML CI (path-filtered)
│   ├── frontend-ci.yml           # Pipeline 2: Independent Angular CI (path-filtered)
│   └── integration-e2e.yml       # Pipeline 3: Combined Docker Compose E2E quality gate
├── compose.yaml                  # Single-command multi-container orchestration
├── .env.example                  # Documented environment variable template (no hardcoded secrets)
├── .gitignore
└── README.md
```

## 4. Quick Start with Docker Compose

```bash
# 1. Create your local .env from the template
cp .env.example .env

# 2. Build and launch all three services on the covertype-net bridge network
docker compose up -d --build

# 3. Verify all containers are running and healthy
docker compose ps

# 4. Run automated end-to-end tests against the live stack
python tests/e2e/test_e2e.py
```

### Local Endpoints
- **Web UI (Angular + Nginx):** <http://localhost:8080>
- **PHP Backend API (direct with CORS):** <http://localhost:8000/api/health>
- **Python ML Microservice:** <http://localhost:5000/health>

### Environment Variables
See [.env.example](.env.example) for `IMAGE_TAG`, `FRONTEND_PORT`, `BACKEND_PORT`, `ML_SERVICE_PORT`, `ML_SERVICE_URL`, `DB_PATH`, `APP_SECRET`, `CORS_ALLOWED_ORIGINS`, `DEMO_USER_EMAIL`, and `DEMO_USER_PASSWORD`.

## 5. Decoupled & Combined CI/CD Workflows

| Workflow | Trigger | Checks |
|---|---|---|
| `.github/workflows/backend-ci.yml` | Path-filtered to `backend-php/**`, `ml-service/**` | Composer install, `php -l`, PHPStan (level 6), PHPUnit, artifact upload, Python pytest |
| `.github/workflows/frontend-ci.yml` | Path-filtered to `frontend/**` | `npm ci`, ESLint, `tsc --noEmit`, unit tests, production Angular build, artifact upload |
| `.github/workflows/integration-e2e.yml` | Push/PR to `main`, `develop` | `docker compose config`, `docker compose up -d --build`, health checks, 9 E2E checks, deployment gate |

Backend and frontend pipelines run independently with strict failure isolation. `integration-e2e.yml` blocks `release-gate` if any end-to-end assertion fails.

## 6. Local Verification Commands (Without Docker)

```bash
# PHP backend
cd backend-php
composer install
composer run lint
composer run analyse
composer run test

# ML service
cd ml-service
pip install -r requirements.txt
python -m app.train_model
python -m pytest -q tests

# Frontend
cd frontend
npm ci
npm run lint
npm run typecheck
npm test
npm run build
```

## 7. Git Branching Strategy

- `main` — stable, release-ready capstone state gated by all three workflows
- `develop` — active integration branch
- `feature/*` — scoped feature branches merged into `develop` via PRs

## 8. AWS EC2 Deployment, Ansible Automation & Journal Manuscript (Modules 4 & 5)

### AWS EC2 Deployment (`deploy/aws-ec2/`)
- **Live Public Deployment:**
  - **Web UI (Angular + Nginx):** <http://3.26.215.229/>
  - **PHP API Health (via Nginx proxy):** <http://3.26.215.229/api/health>
  - **Model Metrics Endpoint:** <http://3.26.215.229/api/metrics>
  - **Public DNS:** `ec2-3-26-215-229.ap-southeast-2.compute.amazonaws.com`
  - **Instance:** `i-0a5663adc4b75301e` (`t3.small`, Ubuntu Server, `ap-southeast-2`, 20 GiB `gp3` EBS)
- **Guide & Rules:** [deploy/aws-ec2/AWS_EC2_DEPLOYMENT.md](deploy/aws-ec2/AWS_EC2_DEPLOYMENT.md) · [deploy/aws-ec2/security-group-rules.json](deploy/aws-ec2/security-group-rules.json)
- **Least-Privilege Security Group (`covertype-capstone-sg`):** TCP `22` (operator IP `154.192.21.127/32` only), TCP `80`/`443` (`0.0.0.0/0`); port `5000` (`ml-service`) remains internal-only on `covertype-net`.
- **One-Command Bootstrap:** [deploy/aws-ec2/ec2-bootstrap.sh](deploy/aws-ec2/ec2-bootstrap.sh) installs Docker Engine + Compose plugin, clones the repo, generates random secrets in `.env`, starts all 3 containers, and runs the 9-step E2E suite (9/9 passed on EC2).

### Ansible Container Configuration Management (`ansible/`)
- **Inventory:** [ansible/inventory.ini](ansible/inventory.ini) targets `covertype-ml-service`, `covertype-backend-php` (Debian), and `covertype-frontend` (Alpine) via `community.docker.docker` (no SSH daemon required inside containers).
- **Idempotent Playbook:** [ansible/install_monitoring.yml](ansible/install_monitoring.yml) installs and verifies `curl`, `htop`, and `net-tools` across both `apt-get` and `apk` in one execution.
- **Verified Execution Log:** [ansible/ansible_run.log](ansible/ansible_run.log)
  - **Run 1:** `ok=6 changed=1 unreachable=0 failed=0` on all 3 containers
  - **Run 2 (Idempotency):** `ok=6 changed=0 unreachable=0 failed=0` on all 3 containers

### Research Manuscript & Citation (`paper/`)
- **Compiled PDF:** [paper/Journal_Manuscript.pdf](paper/Journal_Manuscript.pdf)
- **LaTeX Source (Overleaf-ready IEEEtran):** [paper/main.tex](paper/main.tex) · [paper/references.bib](paper/references.bib) · [paper/generate_figures.py](paper/generate_figures.py)
- **Target Format:** IEEE Transactions (`IEEEtran` journal template) including the dedicated *System Architecture, DevOps Pipeline & Reproducibility* section.
