#!/usr/bin/env bash
set -euo pipefail

if [[ -t 1 && -n "${TERM:-}" ]]; then
    clear || true
fi

case "${1:-}" in
    --create-admin) create_admin=1 ;;
    '') create_admin=0 ;;
    *) printf 'Usage: bash scripts/install.sh [--create-admin]\n' >&2; exit 2 ;;
esac

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

for executable in php composer node npm; do
    if ! command -v "$executable" >/dev/null; then
        printf '%s must be available on PATH.\n' "$executable" >&2
        exit 1
    fi
done

if [[ ! -e .env ]]; then
    (
        umask 077
        set -o noclobber
        if [[ -n "${ASDIG_POS_INSTALL_URL:-}" && ! "$ASDIG_POS_INSTALL_URL" =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?/?$ ]]; then
            printf 'ASDIG_POS_INSTALL_URL must be an HTTPS site address.\n' >&2
            exit 2
        fi
        url_override=()
        if [[ -n "${ASDIG_POS_INSTALL_URL:-}" ]]; then
            url_override=(-e "s|^APP_URL=.*|APP_URL=${ASDIG_POS_INSTALL_URL%/}|")
        fi
        sed -e 's/^APP_ENV=.*/APP_ENV=production/' \
            -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' "${url_override[@]}" .env.example > .env
        printf '\nSESSION_SECURE_COOKIE=true\n' >> .env
    )
fi

mkdir -p bootstrap/cache storage/app/{private,public} \
    storage/framework/{cache/data,sessions,testing,views} storage/logs

if [[ ! -f composer.lock ]]; then
    composer update --no-install --no-scripts --no-interaction
elif ! php -r '
    $lock = json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR);
    exit(in_array("livewire/livewire", array_column($lock["packages"], "name"), true) ? 0 : 1);
'; then
    composer update livewire/livewire --no-install --no-scripts --no-interaction
fi

composer install --no-dev --optimize-autoloader --no-interaction

if [[ -f package-lock.json ]]; then
    npm ci --include=dev
else
    npm install --include=dev
fi
npm run typecheck
npm run build

php artisan config:clear
php artisan route:clear

read_config() {
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo config($argv[1]);
    ' "$1"
}

if [[ -z "$(read_config app.key)" ]]; then
    php artisan key:generate --force
fi

if [[ "$(read_config database.default)" == sqlite ]] &&
    [[ "$(read_config database.connections.sqlite.database)" == "$PWD/database/database.sqlite" ]] &&
    [[ ! -e database/database.sqlite ]]; then
    (umask 077; touch database/database.sqlite)
fi

php artisan migrate --force
php artisan optimize

if ((create_admin)); then
    php artisan pos:create-admin
fi

printf 'ASDIG POS installer finished.\n'
