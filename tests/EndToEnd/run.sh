#!/usr/bin/env bash
#
# Proves that the server, laradar-beacon and laradar-watcher work together: from empty databases to a
# request on the Requests page, then while each part is stopped in turn, and with a full spool. It covers
# only what no other test does, and is run by hand:
#
#   bash tests/EndToEnd/run.sh
#
# It needs Docker, PHP 8.4, Composer, Rust, jq, network access and the ports below. PostgreSQL and ClickHouse
# run in containers of its own, which it removes afterwards, together with its spools. After a failure it
# keeps its directory, for the logs.

set -euo pipefail

SERVER=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
BEACON=${BEACON_DIR:-$HOME/Code/laradar/laradar-beacon}
WATCHER=${WATCHER_DIR:-$HOME/Code/laradar/laradar-watcher}
COMPOSER=${COMPOSER_PHAR:-$HOME/Library/Application Support/io.yerd.Yerd/tools/composer/composer.phar}

CLICKHOUSE_IMAGE=clickhouse/clickhouse-server:26.8.80.15
POSTGRES_IMAGE=postgres:18-alpine
LARADAR_PORT=8791
APP_PORT=8792
CLICKHOUSE_PORT=18124
POSTGRES_PORT=18125

RUN=laradar_e2e_$(date +%Y%m%d%H%M%S)
CLICKHOUSE=$RUN-clickhouse
POSTGRES=$RUN-postgres
WORK=$(mktemp -d)
SPOOL=$WORK/laradar-spool
APP=$WORK/app
PIDS=()
WEB_PID=
WATCHER_PID=
TRAFFIC_PID=
CONTAINERS=()
PORTS=()

# Never exported: the monitored app would inherit it. No free-space floor, so that a full disk of this machine
# does not fail the run.
LARADAR=(env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=$POSTGRES_PORT DB_USERNAME=postgres DB_PASSWORD= DB_DATABASE=laradar
    CLICKHOUSE_HOST=127.0.0.1 CLICKHOUSE_PORT=$CLICKHOUSE_PORT CLICKHOUSE_DATABASE=laradar
    CLICKHOUSE_USERNAME=default CLICKHOUSE_PASSWORD= LARADAR_SPOOL_PATH="$SPOOL" LARADAR_SPOOL_MIN_FREE_BYTES=0
    LOG_CHANNEL=stderr
    php8.4 "$SERVER/artisan")

stage() { printf '\n== %s\n' "$1"; }
ok() { printf '   ok: %s\n' "$1"; }
fail() {
    printf '   FAILED: %s\n' "$1" >&2
    exit 1
}

# wait_for <seconds> <description> <command...>
wait_for() {
    local deadline=$((SECONDS + $1)) description=$2
    shift 2
    until "$@" >/dev/null 2>&1; do
        ((SECONDS < deadline)) || fail "timed out waiting: $description"
        sleep 0.5
    done
    ok "$description"
}

# Connects without sending a request, because the monitored app records every request.
listening() { (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; }

files() { find "$1" -type f -name "$2" 2>/dev/null | wc -l | tr -d ' '; }

cleanup() {
    local status=$?
    set +e
    trap - EXIT INT TERM
    stage 'Clean up'

    if [[ -n $TRAFFIC_PID ]]; then
        touch "$WORK/stop-traffic"
        wait "$TRAFFIC_PID"
    fi
    for pid in ${PIDS[@]+"${PIDS[@]}"} $WATCHER_PID $WEB_PID; do kill "$pid" 2>/dev/null; done
    for pid in ${PIDS[@]+"${PIDS[@]}"} $WATCHER_PID $WEB_PID; do wait "$pid" 2>/dev/null; done

    for container in ${CONTAINERS[@]+"${CONTAINERS[@]}"}; do
        docker unpause "$container" >/dev/null 2>&1
        docker rm --force --volumes "$container" >/dev/null || status=1
    done

    for port in ${PORTS[@]+"${PORTS[@]}"}; do
        if listening "$port"; then
            printf '   FAILED: something still listens on port %s\n' "$port" >&2
            status=1
        fi
    done

    if ((status == 0)); then
        rm -rf "$WORK"
        ok 'nothing is left running'
        printf '\nPASSED\n'
    else
        printf '\nFAILED. The logs are in %s\n' "$WORK" >&2
    fi
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# --- Laradar's own pages, as the browser asks for them once it is loaded, so no frontend build is needed

INERTIA_VERSION=
if [[ -f $SERVER/public/build/manifest.json ]]; then
    INERTIA_VERSION=$(php8.4 -r 'echo hash_file("xxh128", $argv[1]);' "$SERVER/public/build/manifest.json")
fi

# web <path> [<json to post>]: prints the page as JSON, after following any redirect
web() {
    local arguments=(--silent --show-error --fail --location --cookie "$WORK/cookies" --cookie-jar "$WORK/cookies"
        --header 'X-Inertia: true' --header "X-Inertia-Version: $INERTIA_VERSION" --header 'Accept: text/html')
    if (($# > 1)); then
        local token
        token=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$WORK/cookies")
        token=$(php8.4 -r 'echo rawurldecode($argv[1]);' "$token")
        arguments+=(--header "X-XSRF-TOKEN: $token" --header 'Content-Type: application/json' --data "$2")
    fi
    curl "${arguments[@]}" "http://127.0.0.1:$LARADAR_PORT$1"
}

# recorded <jq condition on the list of requests>
recorded() { web "/environments/$ENVIRONMENT/requests" | jq --exit-status ".props.requests | $1"; }

# --- Checks before anything is started

# With a cached configuration the settings above would be ignored, and the real databases used.
[[ ! -f $SERVER/bootstrap/cache/config.php ]] || fail 'the server has a cached configuration; run "php artisan config:clear"'
for port in $LARADAR_PORT $APP_PORT $CLICKHOUSE_PORT $POSTGRES_PORT; do
    ! listening "$port" || fail "port $port is already in use"
done
PORTS=($LARADAR_PORT $APP_PORT $CLICKHOUSE_PORT $POSTGRES_PORT)

stage 'Formats and dependencies'
for repository in "$BEACON" "$WATCHER"; do
    diff -r "$SERVER/tests/Formats" "$repository/tests/Formats" || fail "$repository has a different tests/Formats"
done
ok 'the three copies of tests/Formats are identical'
for lock in "$SERVER/composer.lock" "$BEACON/composer.lock" "$WATCHER/Cargo.lock"; do
    [[ -f $lock ]] || fail "$lock is missing"
    ! grep -iE '^ *"?name"? *[:=].*nightwatch' "$lock" || fail "$lock contains a Nightwatch package"
done
ok 'no Nightwatch package'
(cd "$WATCHER" && cargo build --locked --quiet)
WATCHER_BINARY=$(cd "$WATCHER" && cargo metadata --format-version 1 --no-deps | jq --raw-output .target_directory)/debug/laradar-watcher
[[ -x $WATCHER_BINARY ]] || fail "$WATCHER_BINARY was not built"
ok 'the watcher is built'

stage 'From empty databases to an environment'
CONTAINERS+=("$CLICKHOUSE")
docker run --detach --name "$CLICKHOUSE" --env CLICKHOUSE_SKIP_USER_SETUP=1 --env CLICKHOUSE_DB=laradar \
    --publish "127.0.0.1:$CLICKHOUSE_PORT:8123" "$CLICKHOUSE_IMAGE" >/dev/null
CONTAINERS+=("$POSTGRES")
docker run --detach --name "$POSTGRES" --env POSTGRES_HOST_AUTH_METHOD=trust --env POSTGRES_DB=laradar \
    --publish "127.0.0.1:$POSTGRES_PORT:5432" "$POSTGRES_IMAGE" >/dev/null
# Over TCP, because the image first runs a temporary server that only has a socket.
postgres_ready() { docker exec "$POSTGRES" pg_isready --host=127.0.0.1 --username=postgres --dbname=laradar; }
wait_for 60 'PostgreSQL is ready' postgres_ready
wait_for 60 'ClickHouse is ready' \
    curl --silent --fail --data 'EXISTS DATABASE laradar' "http://127.0.0.1:$CLICKHOUSE_PORT/?database=laradar"
"${LARADAR[@]}" migrate --force >"$WORK/migrate.log" 2>&1 || fail 'migrate'
PASSWORD=$(php8.4 -r 'echo bin2hex(random_bytes(12));')
"${LARADAR[@]}" laradar:user --name=Tester --email=tester@example.com --team=Testers --password="$PASSWORD" \
    >"$WORK/user.log" 2>&1 || fail 'laradar:user'
ok 'migrated, with a first user'

start_web() {
    "${LARADAR[@]}" serve --no-reload --port=$LARADAR_PORT >>"$WORK/web.log" 2>&1 &
    WEB_PID=$!
    wait_for 15 'Laradar is serving' listening $LARADAR_PORT
}
stop_web() {
    kill "$WEB_PID"
    wait "$WEB_PID" || true
    WEB_PID=
    ! listening $LARADAR_PORT || fail 'Laradar is still serving'
}
start_web
web /login >/dev/null
page=$(web /login "{\"email\":\"tester@example.com\",\"password\":\"$PASSWORD\"}")
team=$(jq --exit-status --raw-output .props.team.id <<<"$page") || fail 'could not log in'
web "/teams/$team/environments/create" >/dev/null
page=$(web "/teams/$team/environments" '{"name":"Shop","classification":"Testing"}')
ENVIRONMENT=$(jq --exit-status --raw-output .props.environment.uuid <<<"$page") || fail 'could not create an environment'
TOKEN=$(web "/environments/$ENVIRONMENT/settings" | jq --exit-status --raw-output .props.token) || fail 'no token'
recorded 'length == 0' >/dev/null || fail 'the new environment is not empty'
ok 'logged in, created an environment and read its token'

stage 'A monitored app with cached configuration, and no watcher'
php8.4 "$COMPOSER" create-project --no-interaction --quiet 'laravel/laravel:^13' "$APP" >"$WORK/app-install.log" 2>&1 ||
    fail 'create-project'
(
    cd "$APP"
    php8.4 "$COMPOSER" config repositories.beacon path "$BEACON"
    php8.4 "$COMPOSER" require --no-interaction 'laradarapp/laradar-beacon:@dev'
) >>"$WORK/app-install.log" 2>&1 || fail 'could not install the beacon'
cat >>"$APP/routes/web.php" <<'PHP'

Route::get('/hello', fn () => 'hello');
Route::get('/items', fn () => 'items');
Route::get('/items/{item}', fn (string $item) => "item {$item}");
PHP
printf '\nLARADAR_ENABLED=true\n' >>"$APP/.env"
(cd "$APP" && php8.4 artisan optimize) >>"$WORK/app-install.log" 2>&1 || fail 'optimize'
[[ -f $APP/bootstrap/cache/config.php ]] || fail 'the configuration is not cached'
ok 'installed'

# The beacon keeps its log markers in the temporary directory.
TMPDIR=$WORK php8.4 "$APP/artisan" serve --no-reload --port=$APP_PORT >"$WORK/app.log" 2>&1 &
PIDS+=($!)
wait_for 15 'the app is serving' listening $APP_PORT

# visit <path> <expected body>: also counts the page as served
visit() {
    [[ $(curl --silent --show-error --fail --max-time 10 "http://127.0.0.1:$APP_PORT$1") == "$2" ]] ||
        fail "$1 did not answer normally"
    echo "$1" >>"$WORK/served"
}
visit /hello hello
visit /items items
visit /items/7 'item 7'
ok 'every page answers normally'
READY=$APP/storage/laradar/ready
BATCHES=$APP/storage/laradar/batches
three_chunks() { [[ $(files "$READY" '*.ndjson') == 3 ]]; }
wait_for 5 'one chunk for each visit is in ready/' three_chunks

stage 'Confirmed while ClickHouse is down'
docker pause "$CLICKHOUSE" >/dev/null
AGENT=(env LARADAR_URL="http://127.0.0.1:$LARADAR_PORT" LARADAR_TOKEN="$TOKEN" LARADAR_SPOOL="$APP/storage/laradar"
    "$WATCHER_BINARY")
"${AGENT[@]}" check >"$WORK/check.log" 2>&1 || fail 'laradar-watcher check'
ok 'laradar-watcher check finds nothing wrong'

start_watcher() {
    "${AGENT[@]}" >>"$WORK/watcher.log" 2>&1 &
    WATCHER_PID=$!
}
stop_watcher() {
    kill "$WATCHER_PID"
    wait "$WATCHER_PID" || fail 'the watcher did not stop normally'
    WATCHER_PID=
}
start_watcher
spool_empty() { [[ $(files "$READY" '*') == 0 && $(files "$BATCHES" '*') == 0 ]]; }
delivered() { spool_empty && [[ $(files "$SPOOL/incoming" "${ENVIRONMENT}_*.gz") -ge 1 ]]; }
wait_for 30 "the watcher's spool is empty and the batch is in incoming/" delivered

stage 'Visible within 30 seconds'
docker unpause "$CLICKHOUSE" >/dev/null
"${LARADAR[@]}" laradar:drain >"$WORK/drain.log" 2>&1 &
PIDS+=($!)
wait_for 30 'the three waiting requests are on the Requests page' \
    recorded 'map(.path) | sort == ["/hello", "/items", "/items/{item}"]'

started=$SECONDS
visit /items/7 'item 7'
wait_for 30 'a new request is on the Requests page' recorded 'length == 4'
elapsed=$((SECONDS - started))
recorded '.[0] | .method == "GET" and .path == "/items/{item}" and .status == 200 and .duration > 0' >/dev/null ||
    fail 'the new request is not shown as recorded'
ok "it took about $elapsed seconds, and shows GET /items/{item}, 200 and a duration"

stage 'Each part stopped in turn'
# Requests /hello about five times a second. It is stopped by a file, never by a signal, which could end it
# between a request and its count.
traffic() {
    while [[ ! -e $WORK/stop-traffic ]]; do
        visit /hello hello
        sleep 0.2
    done
}
start_traffic() {
    rm -f "$WORK/stop-traffic"
    traffic &
    TRAFFIC_PID=$!
}
stop_traffic() {
    local pid=$TRAFFIC_PID
    touch "$WORK/stop-traffic"
    TRAFFIC_PID=
    wait "$pid" || fail 'a page did not answer normally'
}

served() { wc -l <"$WORK/served" | tr -d ' '; }

# stored <expression>: asks ClickHouse directly, because the Requests page shows only 100
stored() {
    curl --silent --show-error --fail "http://127.0.0.1:$CLICKHOUSE_PORT/?database=laradar" \
        --data "SELECT $1 FROM request_events WHERE environment_uuid = '$ENVIRONMENT'"
}
stored_requests() { [[ $(stored 'uniqExact(execution_id)') == "$1" ]]; }

batch_waits() { [[ $(files "$BATCHES" '*.gz') -ge 1 ]]; }
probe_answers() {
    [[ $(curl --silent --output /dev/null --write-out '%{http_code}' --header "Authorization: Bearer $TOKEN" \
        "http://127.0.0.1:$LARADAR_PORT/api/v1/ingest") == "$1" ]]
}

stop_postgres() { docker stop "$POSTGRES" >/dev/null; }
start_postgres() {
    docker start "$POSTGRES" >/dev/null
    wait_for 60 'PostgreSQL is ready' postgres_ready
}

# outage <name> <web|watcher|postgres>
outage() {
    local before stopped returned expected
    before=$(served)
    start_traffic
    sleep 2

    "stop_$2"
    stopped=$SECONDS
    # Longer than the 10 seconds after which the watcher seals what is waiting.
    sleep 12
    if [[ $2 != watcher ]]; then
        wait_for 30 "$1 is stopped, and a batch waits on the app host" batch_waits
    fi
    if [[ $2 == postgres ]]; then
        probe_answers 503 || fail 'ingest did not answer 503 while PostgreSQL was stopped'
        ok 'ingest answers 503'
    fi

    "start_$2"
    returned=$SECONDS
    sleep 2
    stop_traffic

    expected=$(served)
    wait_for 90 "$1 was stopped for $((returned - stopped)) seconds, and all $expected requests so far arrived" \
        stored_requests "$expected"
    ok "$((expected - before)) of them were made from just before to just after the stop; the last arrived $((SECONDS - returned)) seconds after the return"
    ok "ClickHouse holds $(stored 'count()') rows for them"
}
outage 'the watcher' watcher
outage 'Laradar' web
outage 'PostgreSQL' postgres

stage 'A full spool'
stop_watcher
spool_empty || fail 'the spool is not empty'
before=$(served)
printf 'LARADAR_SPOOL_MAX_FILES=5\nLARADAR_SPOOL_MAX_BYTES=1000000\n' >>"$APP/.env"
(cd "$APP" && php8.4 artisan optimize) >>"$WORK/app-install.log" 2>&1 || fail 'optimize'
settings=$(cd "$APP" && php8.4 artisan config:show laradar-beacon)
grep -Eq 'max_files .* 5 *$' <<<"$settings" && grep -Eq 'max_bytes .* 1000000 *$' <<<"$settings" ||
    fail 'the cached configuration does not have the new limits'
ok 'the limits from .env are in the cached configuration'

# Lets the next request measure the spool again without waiting a minute.
age_usage() { touch -t 202001010000 "$APP/storage/laradar/usage"; }
for _ in 1 2 3 4 5; do visit /hello hello; done
age_usage
for _ in 1 2 3; do visit /hello hello; done
ok 'all eight pages answer normally'
limit_logged() { grep -q 'LARADAR_SPOOL_MAX_FILES' "$APP/storage/logs/laravel.log"; }
wait_for 5 "the app's log names the limit" limit_logged
[[ $(files "$READY" '*') == 5 ]] || fail "ready/ holds $(files "$READY" '*') files instead of five"
ok 'ready/ still holds five chunks'

start_watcher
wait_for 30 'the watcher emptied the spool' spool_empty
age_usage
visit /hello hello
wait_for 60 'recording resumed, and exactly six more requests arrived' stored_requests $((before + 6))
