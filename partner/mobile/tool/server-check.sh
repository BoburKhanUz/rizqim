#!/usr/bin/env bash
# The partner app against the REAL server, in one command (about a minute and a half):
#
#   partner/mobile/tool/server-check.sh                    # start Laravel on a fresh database, run the check, clean up
#   partner/mobile/tool/server-check.sh -- --name preview  # arguments after `--` go to `dart test`
#
# What runs: the app's own data layer (PartnerData, RizqimClient; plain Dart, no phone) signs in with a code from the
# SMS log and takes orders through what happens to them and what goes wrong. Every scenario of
# partner/mobile/packages/partner_data/test/support/server_scenarios.dart runs twice, on FakePartnerServer and on
# Laravel, and the two must answer alike: status, reason, state and shape of every answer. So a rule the fake has
# wrong, or a change of the server that the app does not know, fails here. The customers and the clock are
# test_server/staff.php. The alarms run on the sync queue; no push is sent and no socket is opened.
#
# Needs: PHP with pdo_pgsql and `composer install` done in the backend, the Dart workspace resolved (`flutter pub get` at
# the repository root), `dart`, `curl` and `psql` on PATH, and a Postgres. No Redis, no Reverb, no queue worker.
#
#   PARTNER_CHECK_BACKEND   the backend to run               (<repository>/backend)
#   PARTNER_CHECK_PORT      its port                         (the first free one from 18500)
#   PARTNER_CHECK_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD    (127.0.0.1, 5432, testing_pda_check, rizqim, rizqim)
#
# The database is EMPTIED, so its name must contain "e2e" or "testing"; one that was not there before is dropped at the
# end. The application key is made for each run and written nowhere. Pids, logs and caches are in a temporary directory,
# which is kept (and named) only when the check fails.
set -euo pipefail

MOBILE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ROOT="$(cd "$MOBILE/../.." && pwd)"
BACKEND="${PARTNER_CHECK_BACKEND:-$ROOT/backend}"
DB_HOST="${PARTNER_CHECK_DB_HOST:-127.0.0.1}"
DB_PORT="${PARTNER_CHECK_DB_PORT:-5432}"
DB_NAME="${PARTNER_CHECK_DB_DATABASE:-testing_pda_check}"
DB_USER="${PARTNER_CHECK_DB_USERNAME:-rizqim}"
DB_PASS="${PARTNER_CHECK_DB_PASSWORD:-rizqim}"

TEST_ARGS=()
while [ $# -gt 0 ]; do
  case "$1" in
    --) shift; TEST_ARGS=("$@"); break ;;
    -h | --help) sed -n '2,23p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) echo "Unknown argument: $1 (see --help)" >&2; exit 2 ;;
  esac
done

log() { printf '[server-check] %s\n' "$*"; }
die() { printf '[server-check] %s\n' "$*" >&2; exit 1; }

for tool in php dart curl psql createdb dropdb setsid; do
  command -v "$tool" > /dev/null || die "$tool is not on PATH"
done
[ -f "$BACKEND/vendor/autoload.php" ] || die "no $BACKEND/vendor: run composer install there"
[ -f "$ROOT/.dart_tool/package_config.json" ] || die "run: flutter pub get (at the repository root)"
case "$DB_NAME" in
  *e2e* | *testing*) ;;
  *) die "refusing to empty database '$DB_NAME': its name must contain 'e2e' or 'testing'" ;;
esac

port_in_use() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }
PORT="${PARTNER_CHECK_PORT:-18500}"
if [ -z "${PARTNER_CHECK_PORT:-}" ]; then
  while port_in_use "$PORT"; do PORT=$((PORT + 1)); done
elif port_in_use "$PORT"; then
  die "port $PORT is in use"
fi

RUN="$(mktemp -d "${TMPDIR:-/tmp}/partner-server-check.XXXXXX")"
SERVER_PID=''
CREATED_DB=0
export PGPASSWORD="$DB_PASS"

finish() {
  local status=$?
  trap - EXIT INT TERM
  # Started with setsid: its pid is its process group, which takes the PHP workers down with it
  if [ -n "$SERVER_PID" ]; then
    kill -- "-$SERVER_PID" 2> /dev/null || true
    wait "$SERVER_PID" 2> /dev/null || true
  fi
  if [ "$CREATED_DB" = 1 ]; then
    dropdb --if-exists --force -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" "$DB_NAME" || true
  fi
  if [ "$status" -eq 0 ]; then
    rm -rf "$RUN"
  else
    # The configuration cache holds the keys of the run
    rm -f "$RUN/config.php"
    log "FAILED (exit $status); the logs: $RUN"
  fi
  exit "$status"
}
trap finish EXIT
trap 'exit 130' INT TERM

# Environment variables win over the backend's .env (it may be a developer's own); the caches of the configuration are
# this run's, or a developer's cached one would send migrate:fresh to their database
export APP_ENV=e2e APP_DEBUG=false APP_URL="http://127.0.0.1:$PORT" APP_KEY
APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=pgsql DB_HOST DB_PORT DB_DATABASE="$DB_NAME" DB_USERNAME="$DB_USER" DB_PASSWORD="$DB_PASS" DB_URL=
export CACHE_STORE=database QUEUE_CONNECTION=sync SESSION_DRIVER=array REALTIME_REVISION_STORE=database
export BROADCAST_CONNECTION=null SMS_DRIVER=log LOG_CHANNEL=stderr LOG_LEVEL=info TELEGRAM_ALLOW_MOCK_AUTH=false
export APP_CONFIG_CACHE="$RUN/config.php" APP_ROUTES_CACHE="$RUN/routes.php" APP_EVENTS_CACHE="$RUN/events.php"
export BCRYPT_ROUNDS=4 PARTNER_ALERTS_QUEUE=default STOCK_PHOTO_ENABLED=1 STOCK_PHOTO_READER=fake
# A slow answer holds up nobody else
export PHP_CLI_SERVER_WORKERS=2

if ! psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -c 'select 1' > /dev/null 2>&1; then
  createdb -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" "$DB_NAME" || die "cannot create database $DB_NAME"
  CREATED_DB=1
fi

cd "$BACKEND"
# What Laravel itself is connected to, whatever the variables say
# shellcheck disable=SC2016 # PHP code: the $ are PHP's
connected="$(php -r '
  require "vendor/autoload.php";
  $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  echo $app->environment(), "|", Illuminate\Support\Facades\DB::selectOne("select current_database() as name")->name;
' 2> "$RUN/connected.log")" || { cat "$RUN/connected.log" >&2; die "Laravel does not start"; }
[ "$connected" = "e2e|$DB_NAME" ] || die "refusing to empty: Laravel says '$connected', expected 'e2e|$DB_NAME'"

log "migrating $DB_NAME"
php artisan migrate:fresh --force --no-interaction > "$RUN/migrate.log" 2>&1 || { tail -n 30 "$RUN/migrate.log" >&2; die "migrate:fresh failed"; }

# The photos of papers lie in the run's directory, not in the checkout
php artisan config:cache > "$RUN/config.log" 2>&1 || { tail -n 30 "$RUN/config.log" >&2; die "config:cache failed"; }
# shellcheck disable=SC2016 # PHP code: the $ are PHP's
php -r '
  [, $file, $photos] = $argv;
  require "vendor/autoload.php"; // the cache names classes
  $config = require $file;
  $config["filesystems"]["disks"]["local"]["root"] = $photos;
  file_put_contents($file, "<?php return " . var_export($config, true) . ";\n");
' "$RUN/config.php" "$RUN/private"

log "starting $BACKEND on :$PORT"
# As `php artisan serve` does it, but with the compiled code kept between requests: several times faster
cd "$BACKEND/public"
setsid php -d opcache.enable_cli=1 -d opcache.jit=off -S "127.0.0.1:$PORT" \
  "$BACKEND/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php" > "$RUN/server.log" 2>&1 &
SERVER_PID=$!
for ((i = 0; ; i++)); do
  if curl -fsS -o /dev/null "http://127.0.0.1:$PORT/api/v1/health" 2> /dev/null; then break; fi
  if [ "$i" -ge 120 ] || ! kill -0 "$SERVER_PID" 2> /dev/null; then
    tail -n 30 "$RUN/server.log" >&2
    die "the server did not come up"
  fi
  sleep 0.5
done

log "running the check"
cd "$MOBILE/packages/partner_data"
PARTNER_CHECK_API="http://127.0.0.1:$PORT/api" PARTNER_CHECK_LOG="$RUN/server.log" PARTNER_CHECK_BACKEND="$BACKEND" \
  dart test --concurrency=1 --reporter=expanded test_server ${TEST_ARGS[@]+"${TEST_ARGS[@]}"}
