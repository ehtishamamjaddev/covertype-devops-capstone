#!/usr/bin/env bash
# Turnkey Ubuntu 24.04 EC2 bootstrap script for Covertype DevOps Capstone.
# Run as ubuntu (sudo) OR pass as EC2 User Data when launching the instance.
set -euo pipefail

REPO_URL="${REPO_URL:-https://github.com/ehtishamamjaddev/covertype-devops-capstone.git}"
APP_DIR="${APP_DIR:-/opt/covertype-devops-capstone}"
IMDS_TOKEN="$(curl -fsS -X PUT 'http://169.254.169.254/latest/api/token' -H 'X-aws-ec2-metadata-token-ttl-seconds: 60' || true)"
if [ -n "$IMDS_TOKEN" ]; then
  PUBLIC_IP="$(curl -fsS --max-time 3 -H "X-aws-ec2-metadata-token: $IMDS_TOKEN" http://169.254.169.254/latest/meta-data/public-ipv4 || echo '127.0.0.1')"
else
  PUBLIC_IP="$(curl -fsS --max-time 3 http://169.254.169.254/latest/meta-data/public-ipv4 || echo '127.0.0.1')"
fi

echo "[1/5] Installing Docker Engine and Docker Compose plugin..."
export DEBIAN_FRONTEND=noninteractive
sudo apt-get update -y
sudo apt-get install -y ca-certificates curl gnupg git python3 openssl
sudo install -m 0755 -d /etc/apt/keyrings
if [ ! -f /etc/apt/keyrings/docker.asc ]; then
  sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  sudo chmod a+r /etc/apt/keyrings/docker.asc
fi
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
sudo apt-get update -y
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo systemctl enable --now docker
sudo usermod -aG docker "$USER" || true

echo "[2/5] Cloning or updating repository..."
if [ -d "$APP_DIR/.git" ]; then
  sudo git -C "$APP_DIR" pull --ff-only origin main
else
  sudo git clone --branch main "$REPO_URL" "$APP_DIR"
fi
sudo chown -R "$USER:$USER" "$APP_DIR"
cd "$APP_DIR"

echo "[3/5] Generating production .env (no hardcoded secrets)..."
if [ ! -f .env ]; then
  cp .env.example .env
  APP_SECRET="$(openssl rand -hex 32)"
  DEMO_PASS="EC2Demo!$(openssl rand -hex 6)"
  sed -i "s|^FRONTEND_PORT=.*|FRONTEND_PORT=80|" .env
  sed -i "s|^APP_SECRET=.*|APP_SECRET=${APP_SECRET}|" .env
  sed -i "s|^DEMO_USER_PASSWORD=.*|DEMO_USER_PASSWORD=${DEMO_PASS}|" .env
  sed -i "s|^CORS_ALLOWED_ORIGINS=.*|CORS_ALLOWED_ORIGINS=http://${PUBLIC_IP},http://${PUBLIC_IP}:80,http://localhost:8080,http://127.0.0.1|" .env
fi

echo "[4/5] Building and launching all three services..."
sudo docker compose up -d --build

echo "[5/5] Waiting for healthchecks and verifying stack..."
for i in $(seq 1 30); do
  if curl -fsS http://127.0.0.1/ >/dev/null && curl -fsS http://127.0.0.1:8000/api/health | grep -q '"model_loaded":true\|"model_loaded": true'; then
    break
  fi
  sleep 5
done
sudo docker compose ps
FRONTEND_URL="http://127.0.0.1" BACKEND_URL="http://127.0.0.1:8000" ML_URL="http://127.0.0.1:5000" python3 tests/e2e/test_e2e.py

echo "Deployment complete!"
echo "Public Web UI: http://${PUBLIC_IP}/"
echo "PHP API Health: http://${PUBLIC_IP}:8000/api/health"
