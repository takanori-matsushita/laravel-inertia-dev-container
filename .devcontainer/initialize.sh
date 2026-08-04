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

# compose.yaml's laravel.test build context is vendor/laravel/sail/runtimes/8.5,
# but vendor/ is normally populated by `composer install` running INSIDE the
# container via post-create.sh. On a fresh clone this is a chicken-and-egg
# problem: the container image can't even build without vendor/ existing yet.
# Bootstrap it here, on the host, with a throwaway composer container before
# `docker compose up` (which the CLI runs right after this script) tries to build.
# Note: this uses the generic `composer` image (not laravelsail/phpNN-composer,
# which as of writing has no PHP 8.5 tag) with --ignore-platform-reqs and
# --no-scripts, since its PHP version/extensions won't match the project's.
# It only needs to populate vendor/ enough for the Sail build context to exist;
# post-create.sh runs the real `composer install` inside the container after build.
if [ ! -f vendor/autoload.php ]; then
    echo "vendor/ not found; bootstrapping via a throwaway composer container..."
    docker run --rm \
        -u "$(id -u):$(id -g)" \
        -v "$(pwd):/var/www/html" \
        -w /var/www/html \
        composer:latest \
        composer install --no-interaction --ignore-platform-reqs --no-scripts
fi
