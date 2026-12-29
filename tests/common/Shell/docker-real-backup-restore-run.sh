#!/bin/sh
set -eu
umask 077

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$work/bootstrap/cache" "$work/storage/framework/cache/data" \
    "$work/storage/framework/sessions" "$work/storage/framework/views" \
    "$work/storage/logs" "$work/docker" "$work/public"
for dir in vendor app tests config routes database resources lang; do
    if [ -d "/source/$dir" ]; then
        cp -R "/source/$dir" "$work/"
    fi
done
cp /source/bootstrap/*.php "$work/bootstrap/"
cp /source/artisan /source/composer.json /source/phpunit.xml "$work/"
if [ -f /source/composer.lock ]; then cp /source/composer.lock "$work/"; fi
if [ -f /source/pint.json ]; then cp /source/pint.json "$work/"; fi
if [ -d /source/docker/backup ]; then cp -R /source/docker/backup "$work/docker/"; fi
cp /incoming/tests/common/Shell/docker-real-backup-restore-test.php "$work/tests/common/Shell/"

cd "$work"
unset HEJI_SITE_PROFILE HEJI_DOCKER_NETWORK APP_CONFIG_CACHE APP_SERVICES_CACHE \
    APP_PACKAGES_CACHE APP_ROUTES_CACHE APP_EVENTS_CACHE PG_DUMP_BINARY
export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432
export DB_DATABASE=heji_testing DB_USERNAME=heji_testing DB_URL=
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
export MAIL_MAILER=array BROADCAST_CONNECTION=null PULSE_ENABLED=false
export TELESCOPE_ENABLED=false NIGHTWATCH_ENABLED=false
export HEJI_VITE_DEV_SERVER=false
cat > .env.testing <<'ENV'
APP_NAME=HejiDisposableBackupTest
APP_ENV=testing
APP_DEBUG=false
APP_URL=http://localhost
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=heji_testing
DB_USERNAME=heji_testing
DB_URL=
CACHE_STORE=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
PULSE_ENABLED=false
ENV

echo "===== POSTGRESQL CLIENT TOOLS ====="
pg_dump --version | grep -E '^pg_dump \(PostgreSQL\) 19([. ]|$)'
pg_restore --version | grep -E '^pg_restore \(PostgreSQL\) 19([. ]|$)'
echo "===== DISPOSABLE DATABASE PREFLIGHT ====="
php -d zend.exception_ignore_args=1 tests/common/Shell/docker-real-backup-restore-test.php --preflight
echo "===== EXISTING BACKUP FEATURE TESTS ====="
php -d memory_limit=512M -d zend.exception_ignore_args=1 vendor/bin/pest \
    tests/common/Feature/DatabaseBackupTest.php --do-not-record-test-run-history --fail-on-skipped
echo BACKUP_FEATURE_TESTS_OK
echo "===== DISPOSABLE MIGRATIONS ====="
php -d zend.exception_ignore_args=1 artisan migrate --force --no-interaction --no-ansi
echo "===== REAL BACKUP AND RESTORE ====="
php -d zend.exception_ignore_args=1 tests/common/Shell/docker-real-backup-restore-test.php
