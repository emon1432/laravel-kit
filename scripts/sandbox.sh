#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
SANDBOX_DIR="${KIT_SANDBOX_DIR:-$(dirname "${REPO_DIR}")/laravel-kit-sandbox}"

BLUE='\033[0;34m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

info()  { echo -e "${BLUE}[laravel-kit]${NC} $*"; }
ok()    { echo -e "${GREEN}[laravel-kit]${NC} $*"; }
warn()  { echo -e "${YELLOW}[laravel-kit]${NC} $*"; }
error() { echo -e "${RED}[laravel-kit]${NC} $*" >&2; }

ensure_sandbox_exists() {
    if [[ ! -d "${SANDBOX_DIR}" || ! -f "${SANDBOX_DIR}/artisan" ]]; then
        error "Sandbox not found at: ${SANDBOX_DIR}"
        error "Run 'composer sandbox:init' (or 'bash scripts/sandbox.sh init') first."
        exit 1
    fi
}

cmd_init() {
    local tier="${1:-tier-5}"
    local prefix="${2:-admin}"

    if [[ -d "${SANDBOX_DIR}" && -f "${SANDBOX_DIR}/artisan" ]]; then
        warn "Sandbox already exists at: ${SANDBOX_DIR}"
        warn "Use 'bash scripts/sandbox.sh reset ${tier}' to reset it, or delete it first to recreate."
        exit 0
    fi

    info "Creating local Laravel sandbox at: ${SANDBOX_DIR}"
    composer create-project laravel/laravel "${SANDBOX_DIR}" --prefer-dist --no-interaction

    cd "${SANDBOX_DIR}"

    # Ensure SQLite database is configured for zero-friction local dev
    touch database/database.sqlite
    if grep -q '^DB_CONNECTION=' .env; then
        sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' .env
    else
        echo 'DB_CONNECTION=sqlite' >> .env
    fi
    sed -i 's/^DB_HOST=/# DB_HOST=/; s/^DB_PORT=/# DB_PORT=/; s/^DB_DATABASE=/# DB_DATABASE=/; s/^DB_USERNAME=/# DB_USERNAME=/; s/^DB_PASSWORD=/# DB_PASSWORD=/' .env

    # Link local emon1432/laravel-kit via Composer path repository (live symlink)
    info "Linking local package (${REPO_DIR}) via Composer path symlink..."
    composer config repositories.laravel-kit "{\"type\":\"path\",\"url\":\"${REPO_DIR}\",\"options\":{\"symlink\":true}}"
    composer require laravel/fortify laravel/sanctum appslabke/lara-izitoast --no-interaction
    composer require emon1432/laravel-kit:@dev --dev --no-interaction

    # Publish lara-izitoast assets & create storage link before base snapshot
    php artisan vendor:publish --provider="LaraIzitoast\\LaraIzitoastServiceProvider" --force
    php artisan storage:link || true

    # Save clean Git snapshot so future resets take ~2 seconds
    info "Saving clean Git base snapshot..."
    git init -q
    git add -A
    git commit -q -m "chore: clean laravel base with symlinked laravel-kit"

    ok "Sandbox initialized!"
    cmd_reset "${tier}" "${prefix}"
}

cmd_reset() {
    ensure_sandbox_exists
    local tier="${1:-tier-5}"
    local prefix="${2:-admin}"
    local start_ts
    start_ts="$(date +%s)"

    cd "${SANDBOX_DIR}"

    info "Resetting sandbox to clean Laravel base..."
    git reset --hard HEAD -q
    git clean -fd -q

    info "Installing Laravel Kit (${tier}, prefix: /${prefix})..."
    php artisan kit:install \
        --tier="${tier}" \
        --prefix="${prefix}" \
        --portals=admin,customer,seller \
        --modules=settings,contact-us,activity-log,trash,invitations,media \
        --admin-name="Super Admin" \
        --admin-email="admin@example.com" \
        --admin-password="password" \
        --skip-composer \
        --skip-migrate \
        --force \
        --no-interaction

    info "Symlinking Vuexy static assets (public/admin -> assets/vuexy)..."
    php artisan kit:sync --symlink-assets --views-only

    info "Running fresh migrations & seeding default admin..."
    php artisan migrate:fresh --force
    php artisan db:seed --class="Database\\Seeders\\KitDatabaseSeeder" --force
    php artisan optimize:clear -q

    local elapsed=$(( $(date +%s) - start_ts ))
    echo ""
    ok "Sandbox ready (${tier}) in ${elapsed}s!"
    echo "  Sandbox Path : ${SANDBOX_DIR}"
    echo "  Login URL    : http://127.0.0.1:8000/${prefix}/login"
    echo "  Admin URL    : http://127.0.0.1:8000/${prefix}/dashboard"
    echo "  Credentials  : admin@example.com / password"
    echo "  Start Dev    : composer sandbox:dev"
}

cmd_sync() {
    ensure_sandbox_exists
    cd "${SANDBOX_DIR}"
    php artisan kit:sync "$@"
}

cmd_watch() {
    ensure_sandbox_exists
    cd "${SANDBOX_DIR}"
    php artisan kit:sync --watch --symlink-assets "$@"
}

cmd_serve() {
    ensure_sandbox_exists
    local port="${1:-8000}"
    cd "${SANDBOX_DIR}"
    info "Starting Laravel dev server at http://127.0.0.1:${port} ..."
    php artisan serve --host=127.0.0.1 --port="${port}"
}

cmd_dev() {
    ensure_sandbox_exists
    local port="${1:-8000}"
    cd "${SANDBOX_DIR}"

    info "Starting live preview server (http://127.0.0.1:${port}) + stub watcher..."
    php artisan serve --host=127.0.0.1 --port="${port}" &
    local serve_pid=$!

    cleanup() {
        echo ""
        info "Stopping dev server (PID ${serve_pid})..."
        kill "${serve_pid}" 2>/dev/null || true
        wait "${serve_pid}" 2>/dev/null || true
    }
    trap cleanup INT TERM EXIT

    php artisan kit:sync --watch --symlink-assets
}

cmd_help() {
    cat <<EOF
Usage: bash scripts/sandbox.sh <command> [args]

Commands:
  init  [tier] [prefix]   Create local sandbox beside this repo & install kit (default: tier-5, admin)
  reset [tier] [prefix]   Reset sandbox to clean base & reinstall kit in ~2s (tier-1..tier-6|custom)
  sync  [options]         One-shot sync of stubs/assets into sandbox (e.g. --views-only)
  watch [options]         Watch stubs/ & assets/ and auto-sync on save
  serve [port]            Start php artisan serve in sandbox (default port: 8000)
  dev   [port]            Start serve + live watcher together in one terminal

Environment:
  KIT_SANDBOX_DIR         Override sandbox path (default: ${SANDBOX_DIR})
EOF
}

COMMAND="${1:-help}"
shift || true

case "${COMMAND}" in
    init)  cmd_init "$@" ;;
    reset) cmd_reset "$@" ;;
    sync)  cmd_sync "$@" ;;
    watch) cmd_watch "$@" ;;
    serve) cmd_serve "$@" ;;
    dev)   cmd_dev "$@" ;;
    *)     cmd_help ;;
esac
