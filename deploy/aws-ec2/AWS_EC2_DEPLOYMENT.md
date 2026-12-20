# AWS EC2 Deployment Guide (Module 4 — Step 6)

This guide deploys the verified `covertype-devops-capstone` Docker Compose stack onto an **Ubuntu 24.04 LTS** EC2 instance with a least-privilege Security Group.

## 1. Instance Specifications

- **AMI:** Ubuntu Server 24.04 LTS (HVM, SSD, 64-bit x86)
- **Instance Type:** `t3.small` (2 vCPU, 2 GiB RAM — recommended for scikit-learn + PHP + Nginx builds) or `t2.micro` with a 2 GB swapfile for Free Tier
- **Storage:** 20 GiB `gp3` EBS root volume
- **Key Pair:** Create/select an `.pem` RSA/ED25519 key pair (keep private key outside Git!)

## 2. Security Group Inbound Rules (`covertype-capstone-sg`)

See [security-group-rules.json](security-group-rules.json):

| Type | Protocol | Port | Source | Purpose |
|---|---|---:|---|---|
| SSH | TCP | `22` | `<YOUR_IP>/32` | Secure SSH management |
| HTTP | TCP | `80` | `0.0.0.0/0` | Public Angular UI + Nginx `/api` proxy |
| HTTPS | TCP | `443` | `0.0.0.0/0` | Public HTTPS (optional TLS domain) |
| Custom TCP | TCP | `8000` | `0.0.0.0/0` | Optional direct PHP REST API health check |

> Port `5000` (`ml-service`) stays **closed** publicly — only `backend-php` calls it over the private `covertype-net` Docker bridge network.

## 3. Automated Deployment (3 Minutes)

### Option A — Run via SSH after launching the instance
```bash
chmod 400 your-key.pem
ssh -i your-key.pem ubuntu@<EC2_PUBLIC_IP>

curl -fsSL https://raw.githubusercontent.com/ehtishamamjaddev/covertype-devops-capstone/main/deploy/aws-ec2/ec2-bootstrap.sh | bash
```

### Option B — EC2 User Data
Paste the contents of [ec2-bootstrap.sh](ec2-bootstrap.sh) into **Advanced details → User data** when launching the instance.

## 4. Public Internet Verification

```bash
# 1. Public web interface
curl -I http://<EC2_PUBLIC_IP>/

# 2. PHP backend + ML orchestration health (via Nginx proxy)
curl -sS http://<EC2_PUBLIC_IP>/api/health

# 3. Run full 9-step E2E suite from your local machine against EC2
FRONTEND_URL=http://<EC2_PUBLIC_IP> \
BACKEND_URL=http://<EC2_PUBLIC_IP>:8000 \
ML_URL=http://<EC2_PUBLIC_IP>:5000 \
python tests/e2e/test_e2e.py
```

Take screenshots of:
1. EC2 Instance Summary (running state + Public IPv4)
2. Security Group Inbound Rules table
3. Live browser demo showing `http://<EC2_PUBLIC_IP>/` returning a real forest cover prediction

## 5. Run Ansible Directly on EC2

```bash
sudo apt-get install -y ansible-core python3-docker
ansible-galaxy collection install community.docker
cd /opt/covertype-devops-capstone/ansible
ansible-playbook -i inventory.ini install_monitoring.yml
# Run again to confirm changed=0 idempotency:
ansible-playbook -i inventory.ini install_monitoring.yml
```
