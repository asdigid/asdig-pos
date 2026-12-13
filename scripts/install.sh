#!/usr/bin/env bash
set -euo pipefail

if [[ -t 1 && -n "${TERM:-}" ]]; then
    clear || true
fi

mode=''
fix_permissions=0
while (( $# )); do
    case "$1" in
        --fix-permissions) fix_permissions=1 ;;
        --create-admin|--web)
            if [[ -n "$mode" ]]; then
                printf 'Choose either --create-admin or --web.\n' >&2
                exit 2
            fi
            mode="$1"
            ;;
        *)
            printf 'Usage: bash scripts/install.sh [--create-admin | --web] [--fix-permissions]\n' >&2
            exit 2
            ;;
    esac
    shift
done

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

fix_private_file() {
    local path="$1" group_mode="$2" current_mode
    if [[ -L "$path" ]]; then
        printf 'Skipped symlink %s. Manage its target permissions separately.\n' "$path" >&2
        return 0
    fi
    [[ -f "$path" ]] || return 0

    current_mode=$(stat -c '%a' -- "$path")
    case "$current_mode:$group_mode" in
        440:*|640:*) chmod 640 -- "$path" ;;
        660:write) chmod 660 -- "$path" ;;
        *) chmod 600 -- "$path" ;;
    esac
}

fix_private_permissions() {
    local path
    for path in .env storage/app/pos-setup.key bootstrap/cache/config.php; do
        fix_private_file "$path" read
    done
    for path in database/*.sqlite database/*.sqlite-journal database/*.sqlite-wal database/*.sqlite-shm; do
        fix_private_file "$path" write
    done
}

fix_project_permissions() {
    local path
    fix_private_permissions
    for path in app bootstrap config database/{factories,migrations,seeders} public resources routes scripts tests; do
        [[ -d "$path" && ! -L "$path" ]] || continue
        find -P "$path" -xdev \( -path public/storage -o -path bootstrap/cache \) -prune -o \
            \( -type d -o \( -type f ! -name '*.sqlite*' \) \) -exec chmod u=rwX,go=rX -- {} +
    done
    for path in .editorconfig .env.example .gitattributes .gitignore .npmrc README.md artisan \
        composer.json composer.lock package.json package-lock.json \
        phpunit.xml tsconfig.json vite.config.ts vite.config.js; do
        [[ -f "$path" && ! -L "$path" ]] || continue
        chmod u=rwX,go=rX -- "$path"
    done
    printf 'ASDIG POS file permissions checked and updated.\n'
}

if ((fix_permissions)) && [[ -z "$mode" ]]; then
    fix_project_permissions
    exit 0
fi

if [[ "$mode" == --web && ( -e .env || -L .env ) ]]; then
    printf 'Web setup requires a fresh checkout without an existing .env.\n' >&2
    exit 1
fi

if ! command -v node >/dev/null || ! command -v npm >/dev/null; then
    if [[ -x /opt/asdig/node/bin/node && -x /opt/asdig/node/bin/npm ]]; then
        export PATH="/opt/asdig/node/bin:$PATH"
    fi
fi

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

if [[ "$mode" != --web && ! -e .env ]]; then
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

if ((fix_permissions)); then
    fix_project_permissions
fi

php artisan config:clear
php artisan route:clear

if [[ "$mode" == --web ]]; then
    setup_key=storage/app/pos-setup.key
    if [[ -L "$setup_key" ]]; then
        printf 'The setup token must be a regular file at %s.\n' "$setup_key" >&2
        exit 1
    fi
    if [[ ! -e "$setup_key" ]]; then
        (
            umask 077
            set -o noclobber
            php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;' > "$setup_key"
        )
    fi
    if ! php -r 'exit(is_file($argv[1]) && in_array(fileperms($argv[1]) & 07777, [0400, 0440, 0600, 0640], true) ? 0 : 1);' "$setup_key"; then
        printf 'Set %s to mode 600 or 640 and rerun web preparation.\n' "$setup_key" >&2
        exit 1
    fi
    printf 'Open https://yourdomain (replace yourdomain with your hostname). The homepage redirects to the setup wizard on a fresh install.\n'
    printf 'Enter this setup token in the wizard. After setup succeeds, open the same homepage to sign in:\n'
    cat -- "$setup_key"
    exit 0
fi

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

(
    umask 077
    php artisan migrate --force
)
if ((fix_permissions)); then
    (umask 077; php artisan config:cache)
    php artisan optimize --except=config
    fix_private_permissions
else
    php artisan optimize
fi

if [[ "$mode" == --create-admin ]]; then
    php artisan pos:create-admin
fi

printf 'ASDIG POS installer finished.\n'
