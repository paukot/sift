#!/usr/bin/env bash
#
# The laptop half of deploy.sh. Runs inside the checkout on the laptop.
#
#   remote-deploy.sh deploy [--app-url URL]  back up, build, restart (migrations run on start)
#   remote-deploy.sh backup                  write an encrypted database backup
#   remote-deploy.sh export-backups          write all backups to stdout as a tar archive
#   remote-deploy.sh restore FILE            restore one backup
#   remote-deploy.sh status | logs
#
# The data lives in Docker volumes. A deploy only replaces containers and images:
# never run `docker compose down -v` here.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

BACKUP_DIR=storage/app/private/backups
COMPOSE=(docker compose)

die() {
    printf 'remote-deploy: %s\n' "$*" >&2
    exit 1
}

info() {
    printf '  -> %s\n' "$*"
}

require_docker() {
    "${COMPOSE[@]}" version >/dev/null 2>&1 \
        || die 'Docker Compose v2 is required and this user must be able to run docker (docker group).'
}

take_lock() {
    exec 9>.deploy.lock
    flock -n 9 || die 'another deploy or restore is already running'
}

# Reads KEY from .env (the last assignment wins).
env_value() {
    grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2- || true
}

# Sets KEY in .env only while it is empty or missing: fill_env KEY VALUE
fill_env() {
    [[ -z $(env_value "$1") ]] || return 0
    if grep -q "^$1=" .env; then
        sed -i "s|^$1=.*|$1=$2|" .env
    else
        printf '\n%s=%s\n' "$1" "$2" >>.env
    fi
    info "Set $1 in .env"
}

has_database() {
    docker volume inspect "${COMPOSE_PROJECT_NAME:-sift}_postgres_data" >/dev/null 2>&1
}

artisan() {
    "${COMPOSE[@]}" exec -T app php artisan "$@"
}

# psql in the postgres container: db_query DATABASE SQL
db_query() {
    "${COMPOSE[@]}" exec -T postgres psql -v ON_ERROR_STOP=1 -U sift -d "$1" -tAc "$2"
}

app_running() {
    [[ -n $("${COMPOSE[@]}" ps --status running -q app 2>/dev/null) ]]
}

# Until there is a database, creates .env and fills whatever secrets are empty, so
# a half-made file does not block the first deploy. After that it is never touched:
# new secrets would not match the stored data.
ensure_env() {
    local app_url=$1

    if has_database; then
        [[ -n $(env_value DB_PASSWORD) ]] \
            || die 'the database exists but .env has no DB_PASSWORD: restore the .env it was created with'
        return 0
    fi

    [[ -n $app_url || -n $(env_value APP_URL) ]] \
        || die 'first deploy: set DEPLOY_APP_URL to the https:// address you will open'
    command -v openssl >/dev/null 2>&1 || die 'openssl is required'

    if [[ ! -f .env ]]; then
        info 'Creating .env'
        (
            umask 077
            cp .env.docker.example .env
        )
    fi
    chmod 600 .env
    fill_env APP_KEY "base64:$(openssl rand -base64 32)"
    fill_env APP_URL "$app_url"
    fill_env DB_PASSWORD "$(openssl rand -hex 24)"
    fill_env ADMIN_PASSWORD "$(openssl rand -hex 12)"
    fill_env SIFT_BACKUP_KEY "$(openssl rand -base64 32)"
}

backup() {
    app_running || die 'the app is not running, nothing to back up'
    # A fresh container, so it reads .env as it is now: the running one keeps the
    # values it started with, and a corrected key would never reach it.
    "${COMPOSE[@]}" run --rm --no-deps -T -e AUTORUN_ENABLED=false app php artisan backup:create
}

# Only on an empty database: the seeder resets the admin password every time it runs.
seed_once() {
    local users
    users=$(db_query sift 'SELECT count(*) FROM users')
    [[ $users == 0 ]] || return 0

    info 'Empty database: creating the admin account, sources, taxonomy and presets'
    artisan db:seed --force
    printf '\n  Sign in with %s / %s\n  Change the password on the Account page. It is also in .env on this laptop.\n\n' \
        "$(env_value ADMIN_EMAIL)" "$(env_value ADMIN_PASSWORD)"
}

smoke_test() {
    local port code
    port=$(env_value APP_PORT)
    port=${port:-8090}
    if ! command -v curl >/dev/null 2>&1; then
        info 'curl is not installed, skipping the final check'
        return 0
    fi
    code=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 "http://127.0.0.1:${port}/up" || true)
    [[ $code == 200 ]] || die "Sift did not answer /up with 200 on port ${port} (got: ${code:-no response})"
    info "Sift answers on 127.0.0.1:${port}"
}

start_stack() {
    if ! "${COMPOSE[@]}" up -d --wait --remove-orphans --no-build; then
        "${COMPOSE[@]}" ps || true
        "${COMPOSE[@]}" logs --tail=80 || true
        die 'the stack did not become healthy (see above). The data is untouched.'
    fi
}

deploy() {
    local app_url=
    if [[ ${1:-} == --app-url ]]; then
        app_url=${2:?--app-url needs a value}
    fi
    [[ -z $app_url || $app_url =~ ^https://[A-Za-z0-9._:-]+$ ]] || die "invalid --app-url: $app_url"

    take_lock
    ensure_env "$app_url"

    if app_running; then
        info 'Backing up the database before touching anything'
        backup
    fi

    info 'Building the image (the running app keeps serving meanwhile)'
    "${COMPOSE[@]}" build app

    info 'Restarting'
    "${COMPOSE[@]}" stop horizon scheduler
    start_stack
    # Before seeding, so a weak ADMIN_PASSWORD never becomes a real account.
    artisan ops:preflight

    seed_once
    artisan taxonomy:sync
    artisan sources:publish-policy --all
    smoke_test
    # Only replaced Sift images: a plain prune would also drop the build cache
    # (without buildx) and other projects' images.
    docker image prune -f --filter label=app=sift >/dev/null
    info 'Done'
}

# Follows documentation/runbooks.md, "Restore PostgreSQL". The current database
# is kept under another name.
restore() {
    local file=${1:-} output scratch previous
    [[ $file =~ ^sift-[0-9]{8}-[0-9]{6}-[a-z0-9]{4}\.dump\.enc$ ]] || die "not a backup file name: $file"

    take_lock
    app_running || die 'the app is not running, deploy first'
    "${COMPOSE[@]}" exec -T app test -r "$BACKUP_DIR/$file" || die "no such backup: $file"

    # Whatever happens below, do not leave Sift stopped.
    trap '"${COMPOSE[@]}" up -d --wait --no-build || true' EXIT

    info 'Stopping the workers'
    "${COMPOSE[@]}" stop horizon scheduler

    info "Loading $file into a new database"
    output=$(artisan backup:verify "$BACKUP_DIR/$file" --keep) || die "could not load the backup: $output"
    scratch=$(grep -oE 'sift_restore_check_[a-z0-9]+' <<<"$output" | head -1)
    [[ -n $scratch ]] || die "could not tell which database was restored: $output"

    # Alerts pending at backup time may have been sent since: do not send them twice.
    db_query "$scratch" "UPDATE notification_outbox SET status = 'PERMANENT_FAILURE' WHERE status IN ('PENDING', 'DEFERRED_QUIET_HOURS', 'RETRYABLE_FAILURE', 'SENDING')"

    info 'Taking a safety backup of the current database'
    backup

    info 'Swapping the databases'
    "${COMPOSE[@]}" stop app
    previous="sift_before_$(date +%Y%m%d_%H%M%S)"
    db_query postgres "ALTER DATABASE sift RENAME TO $previous"
    if ! db_query postgres "ALTER DATABASE $scratch RENAME TO sift"; then
        db_query postgres "ALTER DATABASE $previous RENAME TO sift"
        die 'could not swap the databases, nothing changed'
    fi

    trap - EXIT
    start_stack
    info "Restored. The previous database is kept as $previous."
    info 'Check Notifications and Sources health, see DEPLOYMENT.md.'
}

mode=${1:-deploy}
[[ $# -eq 0 ]] || shift

require_docker
case $mode in
    deploy) deploy "$@" ;;
    backup) backup ;;
    export-backups) "${COMPOSE[@]}" exec -T app tar -cf - -C "$BACKUP_DIR" . ;;
    restore) restore "$@" ;;
    status) "${COMPOSE[@]}" ps ;;
    logs) "${COMPOSE[@]}" logs -f --tail=100 ;;
    *) die "unknown mode: $mode" ;;
esac
