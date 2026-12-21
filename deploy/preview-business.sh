#!/usr/bin/env bash
# Local preview of the business pages (/business, /business/demo, Admin > Business).
# Starts a second API container on 127.0.0.1:8081 against the test database with BUSINESS_PAGES=1
# and the Vite dev server on 127.0.0.1:5199. The live site, its container and its database are not touched.
# Usage: deploy/preview-business.sh        (Ctrl+C stops both)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export PATH=/opt/node22/bin:$PATH
ENV_FILE=/etc/ecoquest/api.env
NAME=ecoquest-business-preview

[[ -f "$ENV_FILE" ]] || { echo "Missing $ENV_FILE (see deploy/api.env.example)" >&2; exit 1; }
DATABASE_URL="$(grep '^DATABASE_URL=' "$ENV_FILE" | cut -d= -f2- | sed 's#/ecoquest?#/ecoquest_test?#')"
[[ "$DATABASE_URL" == */ecoquest_test\?* ]] || { echo "Could not point the preview at ecoquest_test; not starting" >&2; exit 1; }
export DATABASE_URL

echo "==> Building preview image"
(cd "$ROOT/api" && docker build -q --target prod -t ecoquest-api:preview . >/dev/null)

echo "==> Migrating the test database"
docker run --rm --network host --env-file "$ENV_FILE" -e DATABASE_URL ecoquest-api:preview \
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration >/dev/null

echo "==> Starting preview API on 127.0.0.1:8081"
docker rm -f "$NAME" >/dev/null 2>&1 || true
docker run -d --rm --name "$NAME" --network host --env-file "$ENV_FILE" -e DATABASE_URL \
  -e REDIS_URL=redis://127.0.0.1:6379/14 -e COOKIE_SECURE=0 -e PUBLIC_URL=http://127.0.0.1:5199 \
  -e STORAGE_ROOT=/tmp/media -e GUEST_ACCESS=0 -e BUSINESS_PAGES=1 -e SERVER_NAME=:8081 -e PORT=8081 \
  ecoquest-api:preview >/dev/null
trap 'docker stop "$NAME" >/dev/null 2>&1 || true' EXIT
for i in $(seq 1 30); do
  curl -fsS http://127.0.0.1:8081/api/v1/business/config >/dev/null 2>&1 && break
  sleep 1
done

echo "==> Open http://127.0.0.1:5199/business (from another machine: ssh -L 5199:127.0.0.1:5199 <this server>)"
cd "$ROOT/web"
VITE_API_PROXY=http://127.0.0.1:8081 npx vite --host 127.0.0.1 --port 5199 --strictPort
