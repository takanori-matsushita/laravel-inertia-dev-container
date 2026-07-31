#!/usr/bin/env bash
# Runs on the HOST before the dev container is built (devcontainer.json: initializeCommand).
# Sail's compose.yaml expects WWWUSER/WWWGROUP env vars, which the "sail" shell
# script normally exports. Since the dev container talks to docker compose
# directly, we bake the host UID/GID into .env instead so the container's
# "sail" user matches host file ownership (avoids permission mismatches on
# the bind-mounted project directory).

set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    cp .env.example .env
fi

set_env() {
    local key="$1" value="$2"
    if grep -q "^${key}=" .env; then
        sed -i "s/^${key}=.*/${key}=${value}/" .env
    else
        printf '\n%s=%s\n' "$key" "$value" >> .env
    fi
}

set_env WWWUSER "$(id -u)"
set_env WWWGROUP "$(id -g)"
