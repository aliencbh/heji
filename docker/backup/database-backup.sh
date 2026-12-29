#!/bin/sh
# HEJI Laravel 13 scheduler entry point. Run as the site's PHP runtime user.
# The existing Laravel scheduler and DatabaseBackupManager own backup policy.
set -eu
umask 077

fail() {
    printf 'ERROR: %s\n' "$1" >&2
    exit 1
}

usage() {
    printf '%s\n' \
        'Usage: database-backup.sh [--check | --run | --help]' \
        'Default: --check (no backup is requested).' \
        'Set HEJI_SITE_PROFILE in the trusted container environment.' \
        'Optional: HEJI_APP_ROOT (absolute Laravel project directory).' \
        'Run --run once per minute using the container scheduler.'
}

prepare() {
    case "${HEJI_SITE_PROFILE:-}" in
        shop|stock|recipe|shop.dev|stock.dev|recipe.dev) ;;
        *) fail 'A valid HEJI_SITE_PROFILE is required.' ;;
    esac

    [ "$(id -u)" != '0' ] || fail 'Run as the site PHP runtime user, not root.'

    if [ -n "${HEJI_APP_ROOT:-}" ]; then
        case "$HEJI_APP_ROOT" in
            /*) app_root=$HEJI_APP_ROOT ;;
            *) fail 'HEJI_APP_ROOT must be an absolute path.' ;;
        esac
    else
        script_dir=$(CDPATH='' cd -- "$(dirname -- "$0")" && pwd -P) \
            || fail 'Cannot resolve the script directory.'
        app_root="$script_dir/../.."
    fi

    CDPATH='' cd -- "$app_root" || fail 'Cannot enter the Laravel project directory.'
    [ -f artisan ] && [ -r artisan ] || fail 'Laravel artisan is missing or unreadable.'
    [ -f vendor/autoload.php ] && [ -r vendor/autoload.php ] \
        || fail 'Laravel Composer dependencies are missing or unreadable.'
    command -v php >/dev/null 2>&1 || fail 'PHP CLI is not available.'
}

check_runtime() {
    # This checks the CLI tools on PATH (or an exported PG_DUMP_BINARY).
    # A value loaded only from Laravel dotenv/config cache must be verified
    # separately in the actual deployment.
    dump_binary=${PG_DUMP_BINARY:-pg_dump}
    command -v "$dump_binary" >/dev/null 2>&1 || fail 'pg_dump is not available.'
    command -v pg_restore >/dev/null 2>&1 || fail 'pg_restore is not available.'
    "$dump_binary" --version || fail 'pg_dump version check failed.'
    pg_restore --version || fail 'pg_restore version check failed.'

    php artisan help heji:database-backup --no-interaction --no-ansi >/dev/null \
        || fail 'Laravel backup command is not available.'

    schedule=$(php artisan schedule:list --no-interaction --no-ansi) \
        || fail 'Laravel schedule inspection failed.'
    printf '%s\n' "$schedule" | grep -F 'heji:database-backup' >/dev/null \
        || fail 'The backup command is not present in the Laravel schedule.'

    printf 'CHECK_OK profile=%s\n' "$HEJI_SITE_PROFILE"
}

run_scheduler() {
    # Do not run pg_dump independently. Laravel reads the site's settings,
    # uses its scheduler/cache locks, and writes the existing backup records.
    # exec preserves the scheduler process exit status and signal delivery.
    exec php artisan schedule:run --no-interaction --no-ansi
}

main() {
    [ "$#" -le 1 ] || fail 'Only one mode may be specified.'
    case "${1:---check}" in
        --help|-h) usage ;;
        --check) prepare; check_runtime ;;
        --run) prepare; run_scheduler ;;
        *) fail 'Unknown mode. Use --help.' ;;
    esac
}

main "$@"
