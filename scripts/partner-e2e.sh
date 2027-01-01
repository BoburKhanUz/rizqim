#!/usr/bin/env bash
# Phase 8, H1-I: the alarm of a new order from the checkout to the answer, against the REAL backend, in one command
# (two to three minutes):
#
#   scripts/partner-e2e.sh                                   # start the stack on a fresh database, run the tests, clean up
#   scripts/partner-e2e.sh -- test/till_first_test.dart      # arguments after `--` go to `dart test`
#
# What it starts, all on 127.0.0.1 and on free ports:
#   Laravel API, Reverb, and the queue workers of production (two --queue=alerts,default,broadcasts; one of photos)
#   e2e/partner/bin/outside.dart: Google's sign-in, FCM and the SMS gateway, which write down what they are given
# The partner app is its own data layer (partner/mobile/packages/partner_data) in the tests of e2e/partner. Nobody is
# called outside this machine: the stack's proxy is a dead end that writes down who came, and one visitor fails the run.
#
# Needs: PHP with pdo_pgsql and `composer install` done in backend/, the Dart workspace resolved (`flutter pub get` at the
# repository root), `dart`, `curl` and `psql` on PATH, and a Postgres. No Redis: cache, change tokens and queue are in
# the database.
#
#   PARTNER_E2E_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD      (127.0.0.1, 5432, rizqim_partner_e2e, rizqim, rizqim)
#
# The database is EMPTIED, so its name must contain "e2e" or "testing"; one that was not there before is dropped at the
# end. Split roles and row-level security (docs/OPERATIONS.md 22 and 24): create the database and the roles first, as for
# scripts/pos-e2e.sh, and give DB_OWNER_USERNAME, DB_OWNER_PASSWORD and TENANT_RLS=1 in the environment. Every key is
# made for the run and written only into its temporary directory, which is kept (and named) only when something fails.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKEND="$ROOT/backend"
E2E="$ROOT/e2e/partner"
DB_HOST="${PARTNER_E2E_DB_HOST:-127.0.0.1}"
DB_PORT="${PARTNER_E2E_DB_PORT:-5432}"
DB_NAME="${PARTNER_E2E_DB_DATABASE:-rizqim_partner_e2e}"
DB_USER="${PARTNER_E2E_DB_USERNAME:-rizqim}"
DB_PASS="${PARTNER_E2E_DB_PASSWORD:-rizqim}"

TEST_ARGS=()
while [ $# -gt 0 ]; do
  case "$1" in
    --) shift; TEST_ARGS=("$@"); break ;;
    -h | --help) sed -n '2,26p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) echo "Unknown argument: $1 (see --help)" >&2; exit 2 ;;
  esac
done

log() { printf '[partner-e2e] %s\n' "$*"; }
die() { printf '[partner-e2e] %s\n' "$*" >&2; exit 1; }

for tool in php dart curl psql createdb dropdb setsid; do
  command -v "$tool" > /dev/null || die "$tool is not on PATH"
done
[ -f "$BACKEND/vendor/autoload.php" ] || die "run: cd backend && composer install"
[ -f "$ROOT/.dart_tool/package_config.json" ] || die "run: flutter pub get (at the repository root)"
case "$DB_NAME" in
  *e2e* | *testing*) ;;
  *) die "refusing to empty database '$DB_NAME': its name must contain 'e2e' or 'testing'" ;;
esac

port_in_use() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }
NEXT_PORT=18600
free_port() { # sets PORT
  while port_in_use "$NEXT_PORT"; do NEXT_PORT=$((NEXT_PORT + 1)); done
  PORT=$NEXT_PORT
  NEXT_PORT=$((NEXT_PORT + 1))
}
free_port; API_PORT=$PORT
free_port; LIVE_PORT=$PORT
free_port; OUTSIDE_PORT=$PORT
free_port; PROXY_PORT=$PORT

RUN="$(mktemp -d "${TMPDIR:-/tmp}/partner-e2e.XXXXXX")"
chmod 700 "$RUN"
PIDS=()
CREATED_DB=0
export PGPASSWORD="$DB_PASS"

# shellcheck disable=SC2317,SC2329 # called by the trap
finish() {
  local status=$? pid
  trap - EXIT INT TERM
  # Each was started with setsid: its pid is its process group, which takes its children down with it
  for pid in ${PIDS[@]+"${PIDS[@]}"}; do kill -- "-$pid" 2> /dev/null || true; done
  for pid in ${PIDS[@]+"${PIDS[@]}"}; do wait "$pid" 2> /dev/null || true; done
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

random() { php -r 'echo bin2hex(random_bytes(16));'; }

# Environment variables win over the backend's .env (it may be a developer's own); the caches of the configuration are
# this run's, or a developer's cached one would send migrate:fresh to their database
export APP_ENV=e2e APP_DEBUG=false APP_URL="http://127.0.0.1:$API_PORT" APP_KEY
APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=pgsql DB_HOST DB_PORT DB_DATABASE="$DB_NAME" DB_USERNAME="$DB_USER" DB_PASSWORD="$DB_PASS" DB_URL=
export CACHE_STORE=database QUEUE_CONNECTION=database SESSION_DRIVER=array REALTIME_REVISION_STORE=database
export LOG_CHANNEL=stderr LOG_LEVEL=info BCRYPT_ROUNDS=4 PHP_CLI_SERVER_WORKERS=4
export APP_CONFIG_CACHE="$RUN/config.php" APP_ROUTES_CACHE="$RUN/routes.php" APP_EVENTS_CACHE="$RUN/events.php"
export BROADCAST_CONNECTION=reverb REVERB_APP_ID=partner-e2e REVERB_APP_KEY REVERB_APP_SECRET REVERB_ALLOWED_ORIGINS='*'
REVERB_APP_KEY="$(random)" REVERB_APP_SECRET="$(random)"
export REVERB_HOST=127.0.0.1 REVERB_PORT="$LIVE_PORT" REVERB_SCHEME=http REVERB_SERVER_HOST=127.0.0.1 REVERB_SERVER_PORT="$LIVE_PORT"
# The alarm as in production (docs/PARTNER_APP.md): its own queue, Firebase, a real SMS driver. Telegram stays without a
# bot: its address is not a setting, and the reminder's row says `disabled`
export PARTNER_ALERTS_QUEUE=alerts FIREBASE_CREDENTIALS='' FIREBASE_CREDENTIALS_JSON FIREBASE_PROJECT_ID=''
# shellcheck disable=SC2016 # PHP code: the $ are PHP's
FIREBASE_CREDENTIALS_JSON="$(php -r '
  openssl_pkey_export(openssl_pkey_new(["private_key_bits" => 2048]), $key);
  echo base64_encode(json_encode(["project_id" => "partner-e2e", "client_email" => "e2e@partner-e2e.test", "private_key" => $key]));')"
# "Ombor": two fixed papers instead of the service that reads
export STOCK_PHOTO_ENABLED=1 STOCK_PHOTO_READER=fake
export SMS_DRIVER=onlinegroup ONLINEGROUP_SMS_BASE_URL="http://127.0.0.1:$OUTSIDE_PORT" ONLINEGROUP_API_KEY
ONLINEGROUP_API_KEY="$(random)"
export TELEGRAM_BOT_TOKEN='' TELEGRAM_ALLOW_MOCK_AUTH=false TELEGRAM_WEBHOOK_SECRET SENTRY_LARAVEL_DSN='' SENTRY_DSN=''
TELEGRAM_WEBHOOK_SECRET="$(random)"
# Whatever the backend sends anywhere but this machine goes to the dead end (`dart test` itself may ask pub.dev)
proxy="http://127.0.0.1:$PROXY_PORT"
DEAD_END=(HTTP_PROXY="$proxy" HTTPS_PROXY="$proxy" ALL_PROXY="$proxy" http_proxy="$proxy" https_proxy="$proxy" all_proxy="$proxy"
  NO_PROXY="127.0.0.1,localhost" no_proxy="127.0.0.1,localhost")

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

# Google's addresses are no settings, on purpose. This run's cached configuration names the stand-in instead, and keeps
# the photos of papers in the run's directory
php artisan config:cache > "$RUN/config.log" 2>&1 || { tail -n 30 "$RUN/config.log" >&2; die "config:cache failed"; }
# shellcheck disable=SC2016 # PHP code: the $ are PHP's
php -r '
  [, $file, $outside, $photos] = $argv;
  require "vendor/autoload.php"; // the cache names classes
  $config = require $file;
  $config["push"]["token_uri"] = "$outside/token";
  $config["push"]["endpoint"] = "$outside/v1/projects/{project}/messages:send";
  $config["filesystems"]["disks"]["local"]["root"] = $photos;
  file_put_contents($file, "<?php return " . var_export($config, true) . ";\n");
' "$RUN/config.php" "http://127.0.0.1:$OUTSIDE_PORT" "$RUN/private"

start() { # name command...  (a session of its own, so that the whole process group can be stopped)
  local name="$1"
  shift
  setsid env "${DEAD_END[@]}" "$@" > "$RUN/$name.log" 2>&1 &
  PIDS+=("$!")
}
wait_for() { # name url  (any answer will do: Reverb has only a 404 for a plain GET)
  local i
  for ((i = 0; i < 300; i++)); do
    if curl -sS -o /dev/null "$2" 2> /dev/null; then return 0; fi
    sleep 0.2
  done
  tail -n 30 "$RUN/$1.log" >&2 || true
  die "$1 did not come up at $2"
}

log "starting the API (:$API_PORT), Reverb (:$LIVE_PORT), the workers, Firebase and the SMS gateway (:$OUTSIDE_PORT)"
start outside dart "$E2E/bin/outside.dart" "$OUTSIDE_PORT" "$PROXY_PORT"
start reverb php artisan reverb:start --host=127.0.0.1 --port="$LIVE_PORT"
# The queues of docker-compose.yml, in its order; a shorter look at an empty queue than its 3 seconds
for n in 1 2; do
  start "worker$n" php artisan queue:work --queue=alerts,default,broadcasts --tries=3 --sleep=0.1
done
# The compose service `queue-photos`
start photos php artisan queue:work photos --queue=photos --tries=1 --sleep=0.1
# The real-time heartbeat of the scheduler; its other jobs are not needed and not run
# shellcheck disable=SC2016 # the $ are the inner shell's
start heartbeat bash -c 'while true; do php artisan schedule:test --name=realtime-heartbeat --no-interaction; sleep 15; done'
# As `php artisan serve` does it, but with the compiled code kept between requests: several times faster
cd "$BACKEND/public"
start api php -d opcache.enable_cli=1 -d opcache.jit=off -S "127.0.0.1:$API_PORT" \
  "$BACKEND/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
wait_for outside "http://127.0.0.1:$OUTSIDE_PORT/strangers"
wait_for reverb "http://127.0.0.1:$LIVE_PORT/"
wait_for api "http://127.0.0.1:$API_PORT/api/v1/health"

log "running the scenarios"
cd "$E2E"
status=0
PARTNER_E2E_API="http://127.0.0.1:$API_PORT/api" PARTNER_E2E_LIVE="http://127.0.0.1:$LIVE_PORT/api" PARTNER_E2E_OUTSIDE="http://127.0.0.1:$OUTSIDE_PORT" PARTNER_E2E_BACKEND="$BACKEND" \
  PARTNER_E2E_PROXY="$proxy" dart test ${TEST_ARGS[@]+"${TEST_ARGS[@]}"} || status=$?

strangers="$(curl -fsS "http://127.0.0.1:$OUTSIDE_PORT/strangers")" || die "the stand-in of the outside world is gone"
if [ "$strangers" != '[]' ]; then
  log "somebody called outside this machine: $strangers"
  status=1
fi
exit "$status"
