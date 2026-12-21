#!/usr/bin/env bash
# Builds and deploys EcoQuest on this server: the API runs in Docker (api/compose.yaml) on 127.0.0.1:8080,
# the web build goes to web/dist (served by nginx). Usage: deploy/deploy.sh
set -euo pipefail
# nginx reads web/dist as another user, so the build must not inherit a stricter umask from the caller.
umask 022
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export PATH=/opt/node22/bin:$PATH

[[ -f /etc/ecoquest/api.env ]] || { echo "Missing /etc/ecoquest/api.env (see deploy/api.env.example)" >&2; exit 1; }

echo "==> Building API image"
(cd "$ROOT/api" && docker compose build)

echo "==> Building web"
(cd "$ROOT/web" && npm ci --no-audit --no-fund --silent && npm run build --silent)

echo "==> Migrating database"
docker run --rm --network host --env-file /etc/ecoquest/api.env ecoquest-api:latest \
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "==> Restarting API"
(cd "$ROOT/api" && docker compose up -d --remove-orphans)

echo "==> Waiting for health"
for i in $(seq 1 60); do
  if curl -fsS http://127.0.0.1:8080/health >/dev/null 2>&1; then
    echo "API healthy"; exit 0
  fi
  sleep 2
done
echo "API did not become healthy; see: cd api && docker compose logs api" >&2
exit 1
