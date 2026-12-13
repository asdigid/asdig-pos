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

write_env_value() {
    local name="$1" value="$2"
    value=${value//\\/\\\\}
    value=${value//\"/\\\"}
    value=${value//\$/\\\$}
    printf '%s="%s"\n' "$name" "$value"
}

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
        database_driver=sqlite
        if [[ "${ASDIG_POS_CHOOSE_DATABASE:-}" == 1 ]]; then
            while true; do
                IFS= read -r -p 'Database [sqlite/mysql] (default sqlite): ' database_driver
                case "${database_driver,,}" in
                    ''|sqlite) database_driver=sqlite; break ;;
                    mysql) database_driver=mysql; break ;;
                    *) printf 'Enter sqlite or mysql.\n' >&2 ;;
                esac
            done
            if ! php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "pdo_$database_driver"; then
                printf 'Enable the PHP pdo_%s extension, then rerun setup.\n' "$database_driver" >&2
                exit 1
            fi
        fi

        if [[ "$database_driver" == mysql ]]; then
            printf 'Use an existing MySQL database and a user with permission to run migrations.\n'
            IFS= read -r -p 'MySQL host [127.0.0.1]: ' mysql_host
            IFS= read -r -p 'MySQL port [3306]: ' mysql_port
            mysql_port="${mysql_port:-3306}"
            if [[ ! "$mysql_port" =~ ^[0-9]{1,5}$ ]] || (( 10#$mysql_port < 1 || 10#$mysql_port > 65535 )); then
                printf 'MySQL port must be between 1 and 65535.\n' >&2
                exit 2
            fi
            IFS= read -r -p 'MySQL database name: ' mysql_database
            IFS= read -r -p 'MySQL username: ' mysql_username
            if [[ -z "$mysql_database" || -z "$mysql_username" ]]; then
                printf 'MySQL database name and username are required.\n' >&2
                exit 2
            fi
            IFS= read -r -s -p 'MySQL password: ' mysql_password
            printf '\n'
        fi

        {
            sed -e 's/^APP_ENV=.*/APP_ENV=production/' \
                -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
                -e "s/^DB_CONNECTION=.*/DB_CONNECTION=$database_driver/" \
                "${url_override[@]}" .env.example
            printf '\nSESSION_SECURE_COOKIE=true\n'
            if [[ "$database_driver" == mysql ]]; then
                write_env_value DB_HOST "${mysql_host:-127.0.0.1}"
                write_env_value DB_PORT "$((10#$mysql_port))"
                write_env_value DB_DATABASE "$mysql_database"
                write_env_value DB_USERNAME "$mysql_username"
                write_env_value DB_PASSWORD "$mysql_password"
            fi
        } > .env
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
