#!/usr/bin/env bash
# The courier app against the REAL server, in one command (about a minute):
#
#   courier/tool/server-check.sh                      # start Laravel on a fresh database, run the check, stop and clean up
#   courier/tool/server-check.sh -- --name takeover   # arguments after `--` go to `dart test`
#   courier/tool/server-check.sh --e2e                # Reverb and redis-geo too, and e2e/courier instead (scripts/courier-e2e.sh)
#
# What runs: the app's own data layer (CourierStore, CourierApi, RizqimClient; plain Dart, no phone) signs in with a code
# from the SMS log and drives /courier/* through a courier's day and through what goes wrong in it. Every scenario of
# courier/packages/courier_data/test/support/server_scenarios.dart runs twice, on FakeCourierServer and on Laravel, and
# the two must answer alike: status, reason, state and shape of every answer. So a rule the fake has wrong, or a change
# of the server that the app does not know, fails here. The store's side is test_server/staff.php and the staff routes.
#
# Needs: PHP with pdo_pgsql and `composer install` done in the backend, the Dart workspace resolved (`flutter pub get` at
# the repository root), `dart`, `curl` and `psql` on PATH, and a Postgres. No Redis, no queue worker. With --e2e also
# redis-server and redis-cli (the store of the couriers' positions, K3), PHP's redis extension, and Node with `npm ci` done in
# packages/ts/api-client and customer/miniapp: the order page's own code reads the real answers.
#
#   COURIER_CHECK_BACKEND   the backend to run               (<repository>/backend)
#   COURIER_CHECK_PORT      its port                         (the first free one from 18400; Reverb: from 18480)
#   COURIER_CHECK_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD    (127.0.0.1, 5432, rizqim_courier_e2e, rizqim, rizqim)
#
# The database is EMPTIED, so its name must contain "e2e" or "testing"; one that was not there before is dropped at the
# end. The application key and the key of the customers' codes are made for each run and written nowhere. Pids, logs and
# caches are in a temporary directory, which is kept (and named) only when the check fails.
set -euo pipefail

COURIER="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ROOT="$(cd "$COURIER/.." && pwd)"
BACKEND="${COURIER_CHECK_BACKEND:-$ROOT/backend}"
DB_HOST="${COURIER_CHECK_DB_HOST:-127.0.0.1}"
DB_PORT="${COURIER_CHECK_DB_PORT:-5432}"
DB_NAME="${COURIER_CHECK_DB_DATABASE:-rizqim_courier_e2e}"
DB_USER="${COURIER_CHECK_DB_USERNAME:-rizqim}"
DB_PASS="${COURIER_CHECK_DB_PASSWORD:-rizqim}"

E2E=0
TEST_ARGS=()
while [ $# -gt 0 ]; do
  case "$1" in
    --e2e) E2E=1; shift ;;
    --) shift; TEST_ARGS=("$@"); break ;;
    -h | --help) sed -n '2,25p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) echo "Unknown argument: $1 (see --help)" >&2; exit 2 ;;
  esac
done

log() { printf '[server-check] %s\n' "$*"; }
die() { printf '[server-check] %s\n' "$*" >&2; exit 1; }

for tool in php dart curl psql createdb dropdb setsid; do
  command -v "$tool" > /dev/null || die "$tool is not on PATH"
done
if [ "$E2E" = 1 ]; then
  for tool in redis-server redis-cli node; do
    command -v "$tool" > /dev/null || die "$tool is not on PATH"
  done
  [ -d "$ROOT/customer/miniapp/node_modules" ] || die "run: npm ci (in customer/miniapp)"
  [ -f "$ROOT/packages/ts/api-client/dist/index.js" ] || die "run: npm ci && npm run build (in packages/ts/api-client)"
fi
[ -f "$BACKEND/vendor/autoload.php" ] || die "no $BACKEND/vendor: run composer install there"
[ -f "$ROOT/.dart_tool/package_config.json" ] || die "run: flutter pub get (at the repository root)"
case "$DB_NAME" in
  *e2e* | *testing*) ;;
  *) die "refusing to empty database '$DB_NAME': its name must contain 'e2e' or 'testing'" ;;
esac

port_in_use() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }
PORT="${COURIER_CHECK_PORT:-18400}"
if [ -z "${COURIER_CHECK_PORT:-}" ]; then
  while port_in_use "$PORT"; do PORT=$((PORT + 1)); done
elif port_in_use "$PORT"; then
  die "port $PORT is in use"
fi
REVERB_PORT=18480
while [ "$REVERB_PORT" = "$PORT" ] || port_in_use "$REVERB_PORT"; do REVERB_PORT=$((REVERB_PORT + 1)); done
GEO_PORT=18560
while [ "$GEO_PORT" = "$PORT" ] || [ "$GEO_PORT" = "$REVERB_PORT" ] || port_in_use "$GEO_PORT"; do GEO_PORT=$((GEO_PORT + 1)); done

RUN="$(mktemp -d "${TMPDIR:-/tmp}/courier-server-check.XXXXXX")"
PIDS=()
CREATED_DB=0
export PGPASSWORD="$DB_PASS"

finish() {
  local status=$?
  trap - EXIT INT TERM
  # Started with setsid: a pid is its process group, which takes the PHP workers down with it
  local pid
  for pid in ${PIDS[@]+"${PIDS[@]}"}; do
    kill -- "-$pid" 2> /dev/null || true
    wait "$pid" 2> /dev/null || true
  done
  if [ "$CREATED_DB" = 1 ]; then
    dropdb --if-exists --force -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" "$DB_NAME" || true
  fi
  if [ "$status" -eq 0 ]; then
    rm -rf "$RUN"
  else
    log "FAILED (exit $status); the logs: $RUN"
  fi
  exit "$status"
}
trap finish EXIT
trap 'exit 130' INT TERM

random_key() { php -r 'echo base64_encode(random_bytes(32));'; }

# Environment variables win over the backend's .env (it may be a developer's own); the caches of the configuration are
# this run's, or a developer's cached one would send migrate:fresh to their database
export APP_ENV=e2e APP_DEBUG=false APP_URL="http://127.0.0.1:$PORT" APP_KEY COURIER_CODE_KEY
APP_KEY="base64:$(random_key)"
COURIER_CODE_KEY="$(random_key)"
export DB_CONNECTION=pgsql DB_HOST DB_PORT DB_DATABASE="$DB_NAME" DB_USERNAME="$DB_USER" DB_PASSWORD="$DB_PASS" DB_URL=
export CACHE_STORE=database QUEUE_CONNECTION=sync SESSION_DRIVER=array REALTIME_REVISION_STORE=database
export BROADCAST_CONNECTION=null SMS_DRIVER=log LOG_CHANNEL=stderr LOG_LEVEL=info TELEGRAM_ALLOW_MOCK_AUTH=false
export APP_CONFIG_CACHE="$RUN/config.php" APP_ROUTES_CACHE="$RUN/routes.php" APP_EVENTS_CACHE="$RUN/events.php"
export BCRYPT_ROUNDS=4
ROUTER="$BACKEND/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
if [ "$E2E" = 1 ]; then
  # The live channel, and a bot whose launches of the Mini App the check signs itself; Telegram is never called: what the
  # bot sends goes to a file (fake_telegram.php), which the check reads, and it presses the buttons at the webhook
  export BROADCAST_CONNECTION=reverb REVERB_APP_ID=courier-e2e REVERB_APP_KEY=courier-e2e REVERB_APP_SECRET
  export REVERB_HOST=127.0.0.1 REVERB_PORT REVERB_SCHEME=http REVERB_SERVER_HOST=127.0.0.1 REVERB_SERVER_PORT="$REVERB_PORT"
  export REVERB_ALLOWED_ORIGINS='*' TELEGRAM_BOT_USERNAME=rizqim_e2e_bot TELEGRAM_BOT_TOKEN
  REVERB_APP_SECRET="$(random_key)"
  TELEGRAM_BOT_TOKEN="$(random_key)"
  export TELEGRAM_WEBHOOK_SECRET COURIER_CHECK_TELEGRAM="$RUN/telegram.jsonl"
  TELEGRAM_WEBHOOK_SECRET="$(random_key)"
  : > "$COURIER_CHECK_TELEGRAM"
  # K3: the server's own switch is on, each store's is its flag; the positions in a Redis of their own, as in production
  export COURIER_GPS_ENABLED=true COURIER_INGEST_KEY REDIS_CLIENT=phpredis
  export REDIS_GEO_HOST=127.0.0.1 REDIS_GEO_PORT="$GEO_PORT" REDIS_GEO_DB=0 REDIS_GEO_PASSWORD
  COURIER_INGEST_KEY="$(random_key)"
  REDIS_GEO_PASSWORD="$(random_key)"
  # RIZQIM's own couriers beside the stores' (docs/FLEET_API.md)
  export FLEET_ENABLED=true
  # The router runs before Laravel does (auto_prepend_file does not work with one)
  printf '<?php require "%s"; return require "%s";\n' "$COURIER/tool/fake_telegram.php" "$ROUTER" > "$RUN/router.php"
  ROUTER="$RUN/router.php"
fi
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

log "starting $BACKEND on :$PORT"
# As `php artisan serve` does it, but with the compiled code kept between requests: several times faster
cd "$BACKEND/public"
setsid php -d opcache.enable_cli=1 -d opcache.jit=off -S "127.0.0.1:$PORT" "$ROUTER" > "$RUN/server.log" 2>&1 &
PIDS+=("$!")

wait_for() { # name url pid curl-options...
  local name="$1" url="$2" pid="$3" i
  shift 3
  for ((i = 0; ; i++)); do
    if curl -sS "$@" -o /dev/null "$url" 2> /dev/null; then return; fi
    if [ "$i" -ge 120 ] || ! kill -0 "$pid" 2> /dev/null; then
      tail -n 30 "$RUN/$name.log" >&2
      die "$name did not come up"
    fi
    sleep 0.5
  done
}
wait_for server "http://127.0.0.1:$PORT/api/v1/health" "${PIDS[0]}" -f

export COURIER_CHECK_API="http://127.0.0.1:$PORT/api" COURIER_CHECK_LOG="$RUN/server.log" COURIER_CHECK_BACKEND="$BACKEND"
export COURIER_CHECK_STAFF="$COURIER/packages/courier_data/test_server/staff.php"
if [ "$E2E" = 1 ]; then
  log "starting Reverb on :$REVERB_PORT"
  cd "$BACKEND"
  setsid php artisan reverb:start --host=127.0.0.1 --port="$REVERB_PORT" > "$RUN/reverb.log" 2>&1 &
  PIDS+=("$!")
  # A plain GET is answered 404: it is up when it answers at all
  wait_for reverb "http://127.0.0.1:$REVERB_PORT/" "${PIDS[1]}"
  log "starting redis-geo on :$GEO_PORT"
  printf '%s\n' 'bind 127.0.0.1' "port $GEO_PORT" "requirepass $REDIS_GEO_PASSWORD" 'save ""' 'appendonly no' \
    'maxmemory 16mb' 'maxmemory-policy allkeys-lru' "dir $RUN" > "$RUN/geo.conf"
  # A test takes it away (the file, then SHUTDOWN) and gives it back, empty as after any restart (the file goes)
  export COURIER_CHECK_GEO_DOWN="$RUN/geo.down"
  # shellcheck disable=SC2016 # the inner shell's own
  setsid bash -c 'while :; do [ -e "$1.down" ] || redis-server "$1.conf"; sleep 0.1; done' geo "$RUN/geo" > "$RUN/geo.log" 2>&1 &
  PIDS+=("$!")
  for ((i = 0; ; i++)); do
    [ "$(REDISCLI_AUTH="$REDIS_GEO_PASSWORD" redis-cli -p "$GEO_PORT" ping 2> /dev/null)" = PONG ] && break
    [ "$i" -lt 100 ] || { tail -n 30 "$RUN/geo.log" >&2; die "redis-geo did not come up"; }
    sleep 0.1
  done
  export COURIER_CHECK_REVERB_URL="ws://127.0.0.1:$REVERB_PORT" COURIER_CHECK_REVERB_KEY="$REVERB_APP_KEY"
  cd "$ROOT/e2e/courier"
  SUITE='test'
else
  cd "$COURIER/packages/courier_data"
  SUITE='test_server'
fi

log "running the check ($SUITE)"
dart test --concurrency=1 --reporter=expanded "$SUITE" ${TEST_ARGS[@]+"${TEST_ARGS[@]}"}
