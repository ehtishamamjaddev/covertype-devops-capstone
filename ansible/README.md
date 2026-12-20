# Ansible Container Configuration Management

Automates idempotent installation and verification of standardized diagnostic/monitoring packages (`curl`, `htop`, `net-tools`) across all three running application containers using the `community.docker.docker` connection plugin.

## Files
- `ansible.cfg` — control-node defaults (`inventory.ini`, YAML callback)
- `inventory.ini` — targets `covertype-ml-service`, `covertype-backend-php` (Debian), and `covertype-frontend` (Alpine)
- `install_monitoring.yml` — idempotent playbook handling both `apt-get` and `apk` plus binary verification
- `ansible_run.log` — captured execution log proving Run 1 installs packages and Run 2 reports `changed=0` (full idempotency)

## Run From a Control Node (Linux / WSL / Docker)

```bash
# With ansible-core and community.docker installed:
cd ansible
ansible-playbook -i inventory.ini install_monitoring.yml

# Re-run to verify idempotency (expect changed=0 on all 3 hosts):
ansible-playbook -i inventory.ini install_monitoring.yml
```
