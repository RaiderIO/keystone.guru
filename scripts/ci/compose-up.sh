#!/usr/bin/env bash
# Starts the CI services from docker-compose.ci.yml and waits until they are healthy.
#
# The images are pulled first, with retries: Docker Hub's registry and token endpoint return
# transient errors (e.g. a 504 from auth.docker.io/token), and `up` gives up on the first one.
#
# Usage: scripts/ci/compose-up.sh [attempts=4]
set -uo pipefail

compose_file="docker-compose.ci.yml"
attempts="${1:-4}"
delay="${COMPOSE_PULL_RETRY_DELAY:-10}"

for ((attempt = 1; ; attempt++)); do
  if docker compose -f "$compose_file" pull --quiet; then
    break
  fi
  if ((attempt >= attempts)); then
    echo "::error::docker compose pull failed ${attempts} times, giving up"
    exit 1
  fi
  echo "::warning::docker compose pull failed (attempt ${attempt}/${attempts}), retrying in ${delay}s"
  sleep "$delay"
  delay=$((delay * 2))
done

exec docker compose -f "$compose_file" up -d --wait --pull never
