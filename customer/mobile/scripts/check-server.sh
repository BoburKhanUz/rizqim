#!/usr/bin/env bash
# The app's own session code (SessionCore over HttpWire) against the REAL server, on the JVM: no phone, no fake answers.
# Not part of scripts/check.sh: it needs Postgres and backend/vendor. CI runs it when either side of the sign-in changes
# (the customer-app-server job).
#   scripts/check-server.sh
# Makes a database of its own (testing_native_<pid>), serves the backend with SMS codes in the log, puts TLS in front of it
# (scripts/lossy-proxy.mjs, which can also lose an answer), runs RealServerTest and removes everything again.
#   NATIVE_BACKEND_PORT (18010), NATIVE_TLS_PORT (18011), NATIVE_DB_HOST/PORT/USERNAME/PASSWORD (127.0.0.1 5432 rizqim rizqim),
#   NATIVE_DB_NAME (the database it makes, which must not exist yet)
set -euo pipefail
cd "$(dirname "$0")/.."
mobile="$PWD"
backend="$(cd ../../backend && pwd)"
port="${NATIVE_BACKEND_PORT:-18010}"
tls="${NATIVE_TLS_PORT:-18011}"
export PGHOST="${NATIVE_DB_HOST:-127.0.0.1}" PGPORT="${NATIVE_DB_PORT:-5432}" PGUSER="${NATIVE_DB_USERNAME:-rizqim}" PGPASSWORD="${NATIVE_DB_PASSWORD:-rizqim}"
database="${NATIVE_DB_NAME:-testing_native_$$}"
run="$(mktemp -d)"
pids=()
made=0

# shellcheck disable=SC2317,SC2329 # called by the trap
finish() {
  # Each was started with setsid: its pid is its process group, which takes PHP's worker with it
  for pid in "${pids[@]}"; do kill -- "-$pid" 2> /dev/null || true; done
  for pid in "${pids[@]}"; do wait "$pid" 2> /dev/null || true; done
  if [ "$made" = 1 ]; then dropdb --force "$database" || echo "left behind: database $database" >&2; fi
  rm -rf "$run"
}
trap finish EXIT
trap 'exit 130' INT TERM

for busy in "$port" "$tls"; do
  if (exec 3<> "/dev/tcp/127.0.0.1/$busy") 2> /dev/null; then echo "port $busy is in use" >&2; exit 1; fi
done

# Set here, these win over backend/.env; the caches are this run's own, so a developer's cached config is never read
settings=(
  APP_ENV=e2e APP_DEBUG=false APP_URL="https://localhost:$tls" APP_KEY="base64:$(openssl rand -base64 32)"
  DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_DATABASE="$database" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD" DB_URL=
  CACHE_STORE=database QUEUE_CONNECTION=sync SESSION_DRIVER=array BROADCAST_CONNECTION=null
  SMS_DRIVER=log LOG_CHANNEL=stderr LOG_LEVEL=info TELEGRAM_BOT_TOKEN= TELEGRAM_ALLOW_MOCK_AUTH=false
  CUSTOMER_APP_ENABLED=true
  # PHP's JIT off, as in production: the function JIT of 8.3 can end a worker with SIGSEGV (scripts/php-no-jit/no-jit.ini)
  PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$(cd ../../scripts/php-no-jit && pwd)"
  APP_CONFIG_CACHE="$run/config.php" APP_ROUTES_CACHE="$run/routes.php" APP_EVENTS_CACHE="$run/events.php"
)

# The php that serves must have the JIT off whatever its own ini files say ('' = a php without OPcache)
jit="$(env "${settings[@]}" php -r 'echo ini_get("opcache.jit_buffer_size");')"
case "$jit" in '' | 0) ;; *) echo "PHP's JIT is on (opcache.jit_buffer_size=$jit): see scripts/php-no-jit/no-jit.ini" >&2; exit 1 ;; esac

createdb "$database"
made=1
# shellcheck disable=SC2016 # PHP, not the shell, reads these
used="$(cd "$backend" && env "${settings[@]}" php -r '
  require "vendor/autoload.php";
  $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  echo Illuminate\Support\Facades\DB::selectOne("select current_database() as name")->name;')"
if [ "$used" != "$database" ]; then echo "Laravel is on database '$used', not on '$database'" >&2; exit 1; fi
(cd "$backend" && env "${settings[@]}" php artisan migrate --force) > "$run/migrate.log" 2>&1 || { tail -20 "$run/migrate.log" >&2; exit 1; }

(cd "$backend" && exec env "${settings[@]}" setsid php artisan serve --host=127.0.0.1 --port="$port" --no-reload) > "$run/server.log" 2>&1 &
pids+=("$!")
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=localhost -addext 'subjectAltName=DNS:localhost' -keyout "$run/tls.key" -out "$run/tls.crt" 2> /dev/null
"${JAVA_HOME:+$JAVA_HOME/bin/}keytool" -importcert -noprompt -alias local -file "$run/tls.crt" -keystore "$run/trust.jks" -storepass changeit > /dev/null 2>&1
setsid node scripts/lossy-proxy.mjs "$tls" "$port" "$run/tls.key" "$run/tls.crt" > "$run/proxy.log" 2>&1 &
pids+=("$!")
for _ in $(seq 60); do
  curl -fsS -o /dev/null --noproxy '*' --cacert "$run/tls.crt" "https://localhost:$tls/api/v1/health" 2> /dev/null && break
  sleep 0.5
done
curl -fsS -o /dev/null --noproxy '*' --cacert "$run/tls.crt" "https://localhost:$tls/api/v1/health" || { tail -20 "$run/server.log" "$run/proxy.log" >&2; exit 1; }

export RIZQIM_SERVER="https://localhost:$tls/api/v1" RIZQIM_SERVER_LOG="$run/server.log" RIZQIM_SERVER_TRUST="$run/trust.jks"
report="$mobile/android/app/build/test-results/testProdDebugUnitTest/TEST-uz.rizqim.app.session.RealServerTest.xml"
rm -f "$report" # never the one of an earlier run
result=0
(cd "$mobile/android" && ./gradlew --no-daemon :app:testProdDebugUnitTest --tests '*RealServerTest') || result=$?
if [ "$result" = 0 ]; then scripts/check-ran.sh "$report" 3 || result=$?; fi
if [ "$result" != 0 ]; then echo 'the server said:' >&2; tail -40 "$run/server.log" >&2; fi

# What it left at the server. Four people signed in on this phone: one row each, never a second one made by the push token.
# All of them signed out or were refused: no phone gets their notifications, no refresh token is good
left="$(psql -d "$database" -Atc "select count(*), count(push_token), (select count(*) from refresh_tokens where revoked_at is null and used_at is null) from devices")"
echo "devices|with a push token|refresh tokens still good: $left"
if [ "$left" != '4|0|0' ]; then
  echo 'expected 4|0|0' >&2
  result=1
fi
exit "$result"
