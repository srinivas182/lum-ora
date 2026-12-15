#!/usr/bin/env bash
# Runs on the VPS: build, start, migrate, seed reference data, health-check.
# A failed health check rolls the api back to the previous image.
set -euo pipefail
cd "$(dirname "$0")"

compose() { docker compose -f docker-compose.yml "$@"; }

if docker image inspect lumora-api:staging >/dev/null 2>&1; then
  docker tag lumora-api:staging lumora-api:previous
fi

compose build --pull
compose up -d postgres redis meilisearch
compose up -d --remove-orphans

compose exec -T api php artisan migrate --force
compose exec -T api php artisan db:seed --force
compose exec -T api php artisan optimize
compose restart queue scheduler

for i in $(seq 1 20); do
  if compose exec -T api curl -fsS http://localhost:8080/up >/dev/null; then
    echo "Health check passed."
    docker image prune -f >/dev/null
    exit 0
  fi
  sleep 3
done

echo "Health check failed: rolling back the api image." >&2
if docker image inspect lumora-api:previous >/dev/null 2>&1; then
  docker tag lumora-api:previous lumora-api:staging
  compose up -d --no-build api queue scheduler
fi
exit 1
