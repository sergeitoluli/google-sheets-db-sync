#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT_DIR"

info() {
    printf '\n==> %s\n' "$1"
}

fail() {
    printf 'ERROR: %s\n' "$1" >&2
    exit 1
}

require_command() {
    local cmd="$1"
    local hint="$2"

    if ! command -v "$cmd" >/dev/null 2>&1; then
        fail "'${cmd}' is not installed. ${hint}"
    fi
}

env_get() {
    local key="$1"
    local default_value="${2:-}"
    local value=""

    if [[ -f .env ]]; then
        value="$(grep -E "^${key}=" .env | tail -n 1 | cut -d '=' -f2- || true)"
        value="${value%\"}"
        value="${value#\"}"
        value="${value%\'}"
        value="${value#\'}"
    fi

    if [[ -z "$value" ]]; then
        printf '%s' "$default_value"
    else
        printf '%s' "$value"
    fi
}

env_set() {
    local key="$1"
    local value="$2"

    php -r '
        $path = ".env";
        $key = $argv[1];
        $value = $argv[2];
        $contents = file_exists($path) ? file_get_contents($path) : "";
        $line = $key . "=" . $value;
        $pattern = "/^" . preg_quote($key, "/") . "=.*/m";

        if (preg_match($pattern, $contents) === 1) {
            $contents = preg_replace($pattern, $line, $contents, 1);
        } else {
            $contents = rtrim($contents) . PHP_EOL . $line . PHP_EOL;
        }

        file_put_contents($path, $contents);
    ' "$key" "$value"
}

prompt_with_default() {
    local label="$1"
    local default_value="$2"
    local reply=""

    read -r -p "${label} [${default_value}]: " reply || true
    if [[ -z "$reply" ]]; then
        printf '%s' "$default_value"
    else
        printf '%s' "$reply"
    fi
}

port_in_use() {
    local port="$1"

    if command -v ss >/dev/null 2>&1; then
        ss -ltn "( sport = :${port} )" 2>/dev/null | tail -n +2 | grep -q .
        return $?
    fi

    if command -v lsof >/dev/null 2>&1; then
        lsof -iTCP:"${port}" -sTCP:LISTEN >/dev/null 2>&1
        return $?
    fi

    # Fallback: try opening a TCP connection to localhost.
    (echo >/dev/tcp/127.0.0.1/"${port}") >/dev/null 2>&1
}

find_free_port() {
    local port="$1"
    local attempts=0

    while port_in_use "$port"; do
        port=$((port + 1))
        attempts=$((attempts + 1))
        if [[ "$attempts" -ge 50 ]]; then
            fail "Could not find a free TCP port starting near ${1}"
        fi
    done

    printf '%s' "$port"
}

url_port() {
    local url="$1"
    local port=""

    port="$(printf '%s' "$url" | sed -n 's#.*://[^/:]*:\([0-9][0-9]*\).*#\1#p')"
    if [[ -z "$port" ]]; then
        printf '8000'
    else
        printf '%s' "$port"
    fi
}

PID_DIR="${ROOT_DIR}/storage/framework/setup-pids"
LOG_DIR="${ROOT_DIR}/storage/logs"

start_background() {
    local name="$1"
    shift
    local pid_file="${PID_DIR}/${name}.pid"
    local log_file="${LOG_DIR}/${name}.log"

    mkdir -p "$PID_DIR" "$LOG_DIR"

    if [[ -f "$pid_file" ]]; then
        local old_pid
        old_pid="$(cat "$pid_file" 2>/dev/null || true)"
        if [[ -n "${old_pid}" ]] && kill -0 "$old_pid" 2>/dev/null; then
            echo "Stopping existing ${name} (pid ${old_pid})"
            kill "$old_pid" 2>/dev/null || true
            sleep 1
        fi
        rm -f "$pid_file"
    fi

    nohup "$@" >>"$log_file" 2>&1 &
    local new_pid=$!
    echo "$new_pid" >"$pid_file"
    echo "Started ${name} (pid ${new_pid}) -> ${log_file}"
}

info 'Checking required tools'
require_command php 'Install PHP 8.3+: sudo apt install php-cli  (or https://php.new/install/linux/8.5)'
require_command composer 'Install Composer: sudo apt install composer  (or https://getcomposer.org/download/)'
require_command mysql 'Install MySQL client: sudo apt install mysql-client'
require_command npm 'Install Node.js/npm: sudo apt install npm  (or https://nodejs.org/)'

info 'Preparing environment file'
if [[ ! -f .env ]]; then
    cp .env.example .env
    echo 'Created .env from .env.example'
else
    echo '.env already exists; leaving it in place'
fi

info 'Installing PHP dependencies'
if [[ -d vendor ]] && [[ ! -f vendor/autoload.php ]]; then
    echo 'Incomplete vendor/ detected; removing it before install'
    rm -rf vendor
fi

if ! composer install --no-interaction --prefer-dist; then
    echo 'composer install failed (often a corrupted vendor or a post-script). Cleaning vendor and retrying without scripts...'
    rm -rf vendor
    composer install --no-interaction --prefer-dist --no-scripts
    composer dump-autoload --optimize --no-interaction
    php artisan package:discover --ansi || true
    php artisan filament:upgrade || echo 'Warning: filament:upgrade failed. Ensure public/js and public/css are writable, then run: php artisan filament:upgrade'
fi

info 'Generating application key'
php artisan key:generate --force

info 'Preparing Google Sheets credentials'
mkdir -p storage/app/google
if [[ ! -f storage/app/google/credentials.json ]]; then
    if [[ ! -f storage/app/google/credentials.example.json ]]; then
        fail 'Missing storage/app/google/credentials.example.json'
    fi

    cp storage/app/google/credentials.example.json storage/app/google/credentials.json
    echo 'Copied credentials.example.json -> credentials.json'
    echo 'Replace storage/app/google/credentials.json with your real Google Service Account key before syncing sheets.'
else
    echo 'storage/app/google/credentials.json already exists; leaving it in place'
fi

info 'Database configuration'
DB_HOST="$(prompt_with_default 'DB_HOST' "$(env_get DB_HOST 127.0.0.1)")"
DB_PORT="$(prompt_with_default 'DB_PORT' "$(env_get DB_PORT 3306)")"
DB_DATABASE="$(prompt_with_default 'DB_DATABASE' "$(env_get DB_DATABASE sheets_sync)")"
DB_USERNAME="$(prompt_with_default 'DB_USERNAME' "$(env_get DB_USERNAME root)")"
DB_PASSWORD="$(prompt_with_default 'DB_PASSWORD' "$(env_get DB_PASSWORD admin1234)")"

env_set DB_CONNECTION mysql
env_set DB_HOST "$DB_HOST"
env_set DB_PORT "$DB_PORT"
env_set DB_DATABASE "$DB_DATABASE"
env_set DB_USERNAME "$DB_USERNAME"
env_set DB_PASSWORD "$DB_PASSWORD"

if ! grep -q '^GOOGLE_SHEETS_CREDENTIALS_PATH=' .env; then
    env_set GOOGLE_SHEETS_CREDENTIALS_PATH storage/app/google/credentials.json
fi

info 'Checking database connection'
if ! php artisan db:show >/dev/null 2>&1; then
    fail "Cannot connect to MySQL with the configured credentials. Create the database if needed: CREATE DATABASE \\\`${DB_DATABASE}\\\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; then re-run ./setup.sh"
fi
php artisan db:show

info 'Running migrations and seeders'
php artisan migrate --seed --force

info 'Installing Node dependencies and building assets'
npm install --no-fund --no-audit
npm run build

info 'Setting writable permissions'
# Use +rwX so directories stay executable; files (e.g. .gitignore) do not get +x.
chmod -R ug+rwX storage bootstrap/cache || echo 'Warning: could not chmod storage/bootstrap/cache; fix ownership if needed.'
echo 'If the web server user differs from your shell user, also chown storage and bootstrap/cache appropriately.'

info 'Choosing HTTP listen port'
PREFERRED_PORT="$(url_port "$(env_get APP_URL http://127.0.0.1:8000)")"
SUGGESTED_PORT="$(find_free_port "$PREFERRED_PORT")"

if port_in_use "$PREFERRED_PORT"; then
    echo "Port ${PREFERRED_PORT} is already in use; suggesting free port ${SUGGESTED_PORT}."
fi

SERVE_PORT="$(prompt_with_default 'SERVE_PORT' "$SUGGESTED_PORT")"
if ! [[ "$SERVE_PORT" =~ ^[0-9]+$ ]]; then
    fail "SERVE_PORT must be a number (got: ${SERVE_PORT})"
fi
if port_in_use "$SERVE_PORT"; then
    fail "Port ${SERVE_PORT} is already in use. Re-run setup and pick a free port (suggested: ${SUGGESTED_PORT})."
fi

APP_URL="http://127.0.0.1:${SERVE_PORT}"
env_set APP_URL "$APP_URL"

info 'Starting queue, schedule, and HTTP server'
start_background queue php artisan queue:work --tries=3 --sleep=1
start_background schedule php artisan schedule:work
start_background serve php artisan serve --host=127.0.0.1 --port="${SERVE_PORT}"

cat <<EOF

Setup complete.

HTTP server:
  host ${APP_URL}
  port ${SERVE_PORT}

Background processes:
  queue     -> storage/logs/queue.log
  schedule -> storage/logs/schedule.log  (sheets:sync hourly via schedule:work)
  serve    -> storage/logs/serve.log

Production crontab alternative (instead of schedule:work):
* * * * * cd $(pwd) && php artisan schedule:run >> /dev/null 2>&1

Admin panel:
${APP_URL}/admin

Seeded login:
email: admin@example.com
password: Admin1234.@

EOF
