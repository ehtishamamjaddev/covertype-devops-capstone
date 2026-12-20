# Stage 1: build Python dependencies into wheels/site-packages
FROM python:3.12-slim AS builder

WORKDIR /build
ENV PYTHONDONTWRITEBYTECODE=1 \
    PIP_NO_CACHE_DIR=1

COPY requirements.txt .
RUN pip install --prefix=/install -r requirements.txt

# Stage 2: lean runtime container serving Flask via Gunicorn
FROM python:3.12-slim AS runtime

WORKDIR /srv/ml
ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    MODEL_PATH=/srv/ml/models/model_bundle.joblib \
    METRICS_PATH=/srv/ml/models/model-metrics.json

RUN apt-get update \
    && apt-get install -y --no-install-recommends libgomp1 curl \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --shell /bin/bash mluser

COPY --from=builder /install /usr/local
COPY app ./app
COPY models ./models

RUN chown -R mluser:mluser /srv/ml
USER mluser

EXPOSE 5000

HEALTHCHECK --interval=15s --timeout=5s --start-period=15s --retries=4 \
    CMD curl -fsS http://127.0.0.1:5000/health | grep -q '"model_loaded":true\|"model_loaded": true' || exit 1

CMD ["gunicorn", "--bind", "0.0.0.0:5000", "--workers", "2", "--threads", "2", "--timeout", "60", "app.app:app"]
