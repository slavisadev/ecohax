#!/usr/bin/env bash
# Builds and deploys EcoQuest on this server: API to /opt/ecoquest, web build to web/dist (served by nginx).
# Usage: deploy/deploy.sh [--skip-tests]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export PATH=/opt/node22/bin:$PATH

TESTS=""
[[ "${1:-}" == "--skip-tests" ]] && TESTS="-DskipTests"

echo "==> Building API"
(cd "$ROOT/backend" && MAVEN_OPTS=-Xmx768m ./mvnw -B -q -ntp $TESTS package)

echo "==> Building web"
(cd "$ROOT/web" && npm ci --no-audit --no-fund --silent && npm run build --silent)

echo "==> Installing API"
install -d -o root -g root /opt/ecoquest
install -m 644 "$ROOT/backend/target/backend-0.0.1-SNAPSHOT.jar" /opt/ecoquest/ecoquest.jar.new
mv /opt/ecoquest/ecoquest.jar.new /opt/ecoquest/ecoquest.jar
systemctl restart ecoquest

echo "==> Waiting for health"
for i in $(seq 1 60); do
  if curl -fsS http://127.0.0.1:8080/actuator/health >/dev/null 2>&1; then
    echo "API healthy"; exit 0
  fi
  sleep 2
done
echo "API did not become healthy; see: journalctl -u ecoquest -n 100" >&2
exit 1
