#!/bin/sh
# Entrypoint of the Booksmart production image. The first argument is the
# role of the container: app (web server, runs migrations), horizon,
# scheduler or reverb. Anything else is run as a command, e.g.
# `docker compose run --rm app php artisan tinker`.
set -eu

cd /app

role="${1:-app}"
key_file=/app/storage/app/.app-key

mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs

# Without an APP_KEY the app container generates one on first start and keeps
# it in the storage volume, which every role shares. Copy it into .env (see
# docs/self-hosting.md): it encrypts Provider Credentials and sessions.
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$key_file" ] && [ "$role" = "app" ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$key_file.tmp"
        mv "$key_file.tmp" "$key_file"
        echo "Booksmart: generated APP_KEY in storage/app/.app-key. Copy it into your .env:" >&2
        echo "  APP_KEY=$(cat "$key_file")" >&2
    fi

    waited=0
    while [ ! -s "$key_file" ]; do
        if [ "$waited" -ge 120 ]; then
            echo "Booksmart: APP_KEY is not set and the app container has not generated one." >&2
            exit 1
        fi
        sleep 2
        waited=$((waited + 2))
    done

    APP_KEY="$(cat "$key_file")"
    export APP_KEY
fi

# Reverb signs private channel subscriptions with its app secret. Unless one
# is set, derive it from APP_KEY, so every role agrees on it and it is never
# a published default.
if [ -z "${REVERB_APP_SECRET:-}" ]; then
    REVERB_APP_SECRET="$(php -r 'echo hash("sha256", "reverb:".getenv("APP_KEY"));')"
    export REVERB_APP_SECRET
fi

# Configuration comes from the environment: cache it for this container.
php artisan optimize --quiet

case "$role" in
    app)
        if [ "${BOOKSMART_MIGRATE:-true}" = "true" ]; then
            php artisan migrate --force
        fi
        exec frankenphp run --config /etc/frankenphp/Caddyfile
        ;;
    horizon)
        exec php artisan horizon
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    reverb)
        exec php artisan reverb:start --host=0.0.0.0 --port="${REVERB_SERVER_PORT:-8080}"
        ;;
    *)
        exec "$@"
        ;;
esac
