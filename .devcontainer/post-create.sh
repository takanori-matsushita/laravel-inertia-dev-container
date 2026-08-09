#!/usr/bin/env bash
# Runs inside the dev container once after creation (devcontainer.json: postCreateCommand).
set -euo pipefail
cd /var/www/html

[ -f .env ] || cp .env.example .env

composer install
bun install

# Build the frontend assets. Blade's @vite reads public/build/manifest.json, so without this
# every page 500s with ViteManifestNotFoundException until someone runs a build (or starts the
# Vite dev server, which points @vite at itself via public/hot instead).
bun run build

if grep -q '^APP_KEY=$' .env; then
    php artisan key:generate --ansi
fi

# Wait for the pgsql service to accept connections, then run dev migrations.
# Retries are capped so a real connectivity problem (e.g. a stale/detached
# docker network after a container rebuild) surfaces instead of looping forever.
attempt=0
max_attempts=30
until output=$(php artisan db:show 2>&1); do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge "$max_attempts" ]; then
        echo "Database did not become reachable after ${max_attempts} attempts. Last error:"
        echo "$output"
        echo "If this looks like a DNS/connection error to host 'pgsql', the docker network may be stale (this can happen after a container rebuild/rename). On the HOST run: docker compose down && docker compose up -d"
        exit 1
    fi
    echo "Waiting for database... (attempt ${attempt}/${max_attempts})"
    sleep 2
done

php artisan migrate

echo "Setup complete. The app is already served on the forwarded app port; run 'bun run dev' to start Vite."
