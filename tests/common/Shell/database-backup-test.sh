#!/bin/sh
# Isolated contract tests; never connect to Docker, PostgreSQL or Redis.
set -eu
umask 077

test_dir=$(CDPATH='' cd -- "$(dirname -- "$0")" && pwd -P)
source_root=$(CDPATH='' cd -- "$test_dir/../../.." && pwd -P)
source_script="$source_root/docker/backup/database-backup.sh"
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$tmp/app/docker/backup" "$tmp/app/vendor" "$tmp/bin" "$tmp/empty"
cp "$source_script" "$tmp/app/docker/backup/database-backup.sh"
: > "$tmp/app/artisan"
: > "$tmp/app/vendor/autoload.php"
script="$tmp/app/docker/backup/database-backup.sh"

cat > "$tmp/bin/id" <<'MOCK'
#!/bin/sh
[ "$#" -eq 1 ] && [ "$1" = '-u' ] || exit 90
printf '%s\n' "${MOCK_UID:-1000}"
MOCK

cat > "$tmp/bin/php" <<'MOCK'
#!/bin/sh
printf '%s|%s|%s\n' "$HEJI_SITE_PROFILE" "$PWD" "$*" >> "$MOCK_LOG"
case "$*" in
    'artisan help heji:database-backup --no-interaction --no-ansi')
        exit "${MOCK_HELP_STATUS:-0}" ;;
    'artisan schedule:list --no-interaction --no-ansi')
        [ "${MOCK_LIST_STATUS:-0}" -eq 0 ] || exit "$MOCK_LIST_STATUS"
        printf '%s\n' "${MOCK_SCHEDULE:-* * * * * php artisan heji:database-backup}"
        ;;
    'artisan schedule:run --no-interaction --no-ansi')
        exit "${MOCK_RUN_STATUS:-0}" ;;
    *) exit 91 ;;
esac
MOCK

cat > "$tmp/bin/pg_dump" <<'MOCK'
#!/bin/sh
[ "$#" -eq 1 ] && [ "$1" = '--version' ] || exit 92
printf '%s\n' 'pg_dump (PostgreSQL) 19.0 (mock)'
exit "${MOCK_DUMP_STATUS:-0}"
MOCK

cat > "$tmp/bin/pg_restore" <<'MOCK'
#!/bin/sh
[ "$#" -eq 1 ] && [ "$1" = '--version' ] || exit 93
printf '%s\n' 'pg_restore (PostgreSQL) 19.0 (mock)'
exit "${MOCK_RESTORE_STATUS:-0}"
MOCK

chmod 700 "$tmp/bin/"*
export PATH="$tmp/bin:$PATH"
export MOCK_LOG="$tmp/calls.log"
export HEJI_SITE_PROFILE=shop
unset HEJI_APP_ROOT PG_DUMP_BINARY
unset MOCK_UID MOCK_HELP_STATUS MOCK_LIST_STATUS MOCK_SCHEDULE MOCK_RUN_STATUS
unset MOCK_DUMP_STATUS MOCK_RESTORE_STATUS
: > "$MOCK_LOG"
count=0

expect_status() {
    expected=$1
    label=$2
    shift 2
    actual=0
    "$@" > "$tmp/output" 2>&1 || actual=$?
    if [ "$actual" -ne "$expected" ]; then
        printf 'FAIL: %s (expected %s, got %s)\n' "$label" "$expected" "$actual" >&2
        cat "$tmp/output" >&2
        exit 1
    fi
    count=$((count + 1))
    printf 'PASS: %s\n' "$label"
}

assert_no_run() {
    if grep -F 'artisan schedule:run' "$MOCK_LOG" >/dev/null; then
        printf 'FAIL: check unexpectedly ran scheduler\n' >&2
        exit 1
    fi
}

expect_status 0 'help does not need a profile' env HEJI_SITE_PROFILE= sh "$script" --help
expect_status 1 'unknown mode rejected' sh "$script" --unknown
expect_status 1 'multiple modes rejected' sh "$script" --check --run
expect_status 1 'missing profile rejected' env HEJI_SITE_PROFILE= sh "$script" --run
expect_status 1 'untrusted profile rejected' env HEJI_SITE_PROFILE=testing sh "$script" --run
expect_status 1 'root rejected' env MOCK_UID=0 sh "$script" --run
expect_status 1 'relative app root rejected' env HEJI_APP_ROOT=relative sh "$script" --run
expect_status 1 'missing project rejected' env HEJI_APP_ROOT="$tmp/empty" sh "$script" --run

mv "$tmp/app/vendor/autoload.php" "$tmp/autoload.php"
expect_status 1 'missing dependencies rejected' sh "$script" --run
mv "$tmp/autoload.php" "$tmp/app/vendor/autoload.php"

expect_status 0 'default is a non-backup check' sh "$script"
grep -Fx 'CHECK_OK profile=shop' "$tmp/output" >/dev/null
expect_status 0 'explicit check with absolute app root' env HEJI_APP_ROOT="$tmp/app" sh "$script" --check
expect_status 1 'missing configured dump binary rejected' env PG_DUMP_BINARY="$tmp/missing-pg-dump" sh "$script" --check
expect_status 1 'dump version failure rejected' env MOCK_DUMP_STATUS=5 sh "$script" --check
expect_status 1 'restore version failure rejected' env MOCK_RESTORE_STATUS=6 sh "$script" --check
expect_status 1 'missing Artisan command rejected' env MOCK_HELP_STATUS=7 sh "$script" --check
expect_status 1 'schedule inspection failure rejected' env MOCK_LIST_STATUS=8 sh "$script" --check
expect_status 1 'missing scheduled backup rejected' env MOCK_SCHEDULE='other:task' sh "$script" --check
assert_no_run

for profile in shop stock recipe shop.dev stock.dev recipe.dev; do
    : > "$MOCK_LOG"
    expect_status 0 "scheduler uses profile $profile" env HEJI_SITE_PROFILE="$profile" sh "$script" --run
    expected="$profile|$(CDPATH='' cd -- "$tmp/app" && pwd -P)|artisan schedule:run --no-interaction --no-ansi"
    [ "$(cat "$MOCK_LOG")" = "$expected" ] || {
        printf 'FAIL: wrong scheduler invocation for %s\n' "$profile" >&2
        exit 1
    }
done

expect_status 23 'scheduler exit status preserved' env MOCK_RUN_STATUS=23 sh "$script" --run
printf 'ALL_TESTS_PASSED (%s cases)\n' "$count"
