#!/usr/bin/env bash
#
# Proves that the server, laradar-beacon and laradar-watcher work together: from empty databases to a
# request on the Requests page, then while each part is stopped in turn, for a request that goes wrong, for work of
# every kind (a queue worker, the scheduler, mail and a signed-in user), and with a full spool. It covers only what no
# other test does, and is run by hand:
#
#   bash tests/EndToEnd/run.sh
#
# It needs PHP 8.4, Composer, Rust, jq, network access, the ports below, and the PostgreSQL and ClickHouse servers
# of the server's .env file. On both it creates one database of its own, named laradar_e2e_..., and drops it
# afterwards. Other projects share these servers, so it never stops them: Laradar reaches them through forwarders,
# and an "outage" is a forwarder that is stopped. After a failure it keeps its directory, for the logs.
#
# ClickHouse is away for 20 seconds. This takes the time after which the banner appears by itself, and more:
#
#   CLICKHOUSE_OUTAGE_SECONDS=600 bash tests/EndToEnd/run.sh

set -euo pipefail

SERVER=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
BEACON=${BEACON_DIR:-$HOME/Code/laradar/laradar-beacon}
WATCHER=${WATCHER_DIR:-$HOME/Code/laradar/laradar-watcher}
COMPOSER=${COMPOSER_PHAR:-$HOME/Library/Application Support/io.yerd.Yerd/tools/composer/composer.phar}

CLICKHOUSE_OUTAGE_SECONDS=${CLICKHOUSE_OUTAGE_SECONDS:-20}

LARADAR_PORT=8791
APP_PORT=8792
CLICKHOUSE_PORT=18124
POSTGRES_PORT=18125

DATABASE=laradar_e2e_$(date +%Y%m%d%H%M%S)_$$
HAS_DATABASE=
WORK=$(mktemp -d)
SPOOL=$WORK/laradar-spool
APP=$WORK/app
PIDS=()
WEB_PID=
WATCHER_PID=
DRAINER_PID=
TRAFFIC_PID=
CLICKHOUSE_PID=
POSTGRES_PID=
FORWARDER_PID=
PORTS=()

# Never exported: the monitored app would inherit it. No free-space floor, so that a full disk of this machine
# does not fail the run. The users and passwords of both databases come from .env.
SETTINGS=(env DB_CONNECTION=pgsql DB_URL= DB_HOST=127.0.0.1 DB_PORT=$POSTGRES_PORT DB_DATABASE="$DATABASE"
    CLICKHOUSE_HOST=127.0.0.1 CLICKHOUSE_PORT=$CLICKHOUSE_PORT CLICKHOUSE_DATABASE="$DATABASE"
    LARADAR_SPOOL_PATH="$SPOOL" LARADAR_SPOOL_MIN_FREE_BYTES=0 LOG_CHANNEL=stderr)
LARADAR=("${SETTINGS[@]}" php8.4 "$SERVER/artisan")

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

databases() { php8.4 "$SERVER/tests/EndToEnd/databases.php" "$@"; }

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
    # It may be paused, and would not end then.
    [[ -z $DRAINER_PID ]] || kill -CONT "$DRAINER_PID" 2>/dev/null
    local pids=(${PIDS[@]+"${PIDS[@]}"} $WATCHER_PID $WEB_PID $DRAINER_PID $CLICKHOUSE_PID $POSTGRES_PID $FORWARDER_PID)
    for pid in ${pids[@]+"${pids[@]}"}; do kill "$pid" 2>/dev/null; done
    for pid in ${pids[@]+"${pids[@]}"}; do wait "$pid" 2>/dev/null; done

    if [[ -n $HAS_DATABASE ]]; then
        if [[ $DATABASE == laradar_e2e_* ]] && databases drop "$DATABASE"; then
            ok "dropped $DATABASE"
        else
            printf '   FAILED: could not drop %s\n' "$DATABASE" >&2
            status=1
        fi
    fi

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

# web <path> [<json to post, or nothing> [<curl arguments...>]]: prints the page as JSON, after following any redirect
web() {
    local path=$1 json=${2:-}
    shift $(($# > 2 ? 2 : $#))
    local arguments=(--silent --show-error --fail --location --cookie "$WORK/cookies" --cookie-jar "$WORK/cookies"
        --header 'X-Inertia: true' --header "X-Inertia-Version: $INERTIA_VERSION" --header 'Accept: text/html')
    if [[ -n $json ]]; then
        local token
        token=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$WORK/cookies")
        token=$(php8.4 -r 'echo rawurldecode($argv[1]);' "$token")
        arguments+=(--header "X-XSRF-TOKEN: $token" --header 'Content-Type: application/json' --data "$json")
    fi
    curl "${arguments[@]}" "$@" "http://127.0.0.1:$LARADAR_PORT$path"
}

# figures <page> <component>: prints the props of an event page, with the figures that a browser asks for afterwards
figures() {
    web "/environments/$ENVIRONMENT/$1" '' --header "X-Inertia-Partial-Component: Events/$2" \
        --header 'X-Inertia-Partial-Data: summary,chart,table' | jq --exit-status .props
}

# shows <page> <component> <jq condition on the rows of its table>
shows() { figures "$1" "$2" | jq --exit-status ".table.rows | $3"; }

# recorded <jq condition on the rows of the Requests page>
recorded() { shows requests Requests "$1"; }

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
# forward <variable for its process id> <port> <host:port, or "hold" to accept connections and never answer> <description>
forward() {
    php8.4 "$SERVER/tests/EndToEnd/forward.php" "$2" "$3" >>"$WORK/forward.log" 2>&1 &
    # For the clean-up, until the caller's variable has it.
    FORWARDER_PID=$!
    printf -v "$1" '%s' "$FORWARDER_PID"
    FORWARDER_PID=
    wait_for 15 "$4" listening "$2"
}
# Killing a forwarder drops its open connections too.
stop_forwarder() {
    kill -KILL "$1"
    wait "$1" 2>/dev/null || true
    ! listening "$2" || fail "port $2 still answers"
}
CLICKHOUSE_ADDRESS=$(databases address clickhouse)
POSTGRES_ADDRESS=$(databases address postgres)
start_clickhouse() {
    forward CLICKHOUSE_PID $CLICKHOUSE_PORT "$CLICKHOUSE_ADDRESS" 'ClickHouse can be reached'
}
hang_clickhouse() {
    stop_clickhouse
    forward CLICKHOUSE_PID $CLICKHOUSE_PORT hold 'ClickHouse accepts connections, but never answers'
}
stop_clickhouse() {
    stop_forwarder "$CLICKHOUSE_PID" $CLICKHOUSE_PORT
    CLICKHOUSE_PID=
}
start_postgres() {
    forward POSTGRES_PID $POSTGRES_PORT "$POSTGRES_ADDRESS" 'PostgreSQL can be reached'
}
stop_postgres() {
    stop_forwarder "$POSTGRES_PID" $POSTGRES_PORT
    POSTGRES_PID=
}
start_clickhouse
start_postgres
databases create "$DATABASE" || fail 'could not create the databases'
HAS_DATABASE=yes
"${SETTINGS[@]}" php8.4 "$SERVER/tests/EndToEnd/target.php" "$DATABASE" || fail 'Laradar would use another database'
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
recorded '. == []' >/dev/null || fail 'the new environment is not empty'
ok 'logged in, created an environment and read its token'

stage 'A monitored app with cached configuration, and no watcher'
php8.4 "$COMPOSER" create-project --no-interaction --quiet 'laravel/laravel:^13' "$APP" >"$WORK/app-install.log" 2>&1 ||
    fail 'create-project'
(
    cd "$APP"
    php8.4 "$COMPOSER" config repositories.beacon path "$BEACON"
    php8.4 "$COMPOSER" require --no-interaction 'laradarapp/laradar-beacon:@dev'
) >>"$WORK/app-install.log" 2>&1 || fail 'could not install the beacon'
# As on a developer's machine: in every artisan command it puts a handler of its own around that of Laravel, which the
# beacon has to see through to record what a command, job or task throws.
grep -q 'CollisionServiceProvider' "$APP/bootstrap/cache/packages.php" || fail 'the app does not have Collision'
cat >>"$APP/routes/web.php" <<'PHP'

Route::get('/hello', fn () => 'hello');
Route::get('/items', fn () => 'items');
Route::get('/items/{item}', fn (string $item) => "item {$item}");
// Everything that can go wrong in one request, with a secret in each place where one must not be recorded.
Route::get('/trouble', function () {
    $secrets = config('trouble.secrets');
    $shop = Illuminate\Support\Facades\DB::connectUsing('shop', config('trouble.shop'));

    $shop->select('select pg_sleep(0.3), cast(? as text)', [$secrets['bound']]);

    try {
        $shop->select('select * from missing where card = ?', [$secrets['refused']]);
    } catch (Illuminate\Database\QueryException $exception) {
        report($exception);
    }

    try {
        Illuminate\Support\Facades\Http::get("http://127.0.0.1:1/{$secrets['path']}?token={$secrets['query']}");
    } catch (Illuminate\Http\Client\ConnectionException) {
    }

    Illuminate\Support\Facades\Log::warning('Payment is late', ['order' => 7, 'password' => $secrets['password']]);

    throw new RuntimeException('Order 7 failed');
});
// Signs in a user, and leaves three jobs for a worker.
Route::get('/checkout', function () {
    $secrets = config('trouble.secrets');

    Illuminate\Support\Facades\Auth::login(App\Models\User::forceCreate([
        'name' => 'Zoë', 'email' => 'zoe@example.com', 'password' => 'unused',
    ]));
    Illuminate\Support\Facades\Cache::get('catalogue');
    Illuminate\Support\Facades\Log::info('Order placed');
    App\Jobs\ShipOrder::dispatch($secrets['job']);
    Illuminate\Support\Facades\Mail::to("{$secrets['address']}@example.com")->queue(new App\Mail\OrderPlaced($secrets['subject']));
    Illuminate\Support\Facades\Notification::route('mail', "{$secrets['address']}@example.com")
        ->notify(new App\Notifications\OrderShipped($secrets['subject']));
    report(new DomainException('Stock is low'));

    return 'placed';
});
PHP
mkdir -p "$APP/app/Jobs" "$APP/app/Mail" "$APP/app/Notifications"
cat >"$APP/app/Jobs/ShipOrder.php" <<'PHP'
<?php

namespace App\Jobs;

class ShipOrder implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;

    public function __construct(private string $card) {}

    public function handle(): void
    {
        \Illuminate\Support\Facades\Log::info('Order shipped');
    }
}
PHP
cat >"$APP/app/Mail/OrderPlaced.php" <<'PHP'
<?php

namespace App\Mail;

class OrderPlaced extends \Illuminate\Mail\Mailable
{
    public function __construct(private string $about) {}

    public function build(): static
    {
        return $this->subject($this->about)->html($this->about);
    }
}
PHP
cat >"$APP/app/Notifications/OrderShipped.php" <<'PHP'
<?php

namespace App\Notifications;

class OrderShipped extends \Illuminate\Notifications\Notification implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Bus\Queueable;

    public function __construct(private string $about) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): \Illuminate\Notifications\Messages\MailMessage
    {
        return (new \Illuminate\Notifications\Messages\MailMessage)->subject($this->about)->line($this->about);
    }
}
PHP
cat >>"$APP/routes/console.php" <<'PHP'

Artisan::command('orders:export', fn (): int => 0);
Artisan::command('orders:refund {customer} {--token=}', fn (): int => 3);
Artisan::command('orders:prune', fn (): int => 0);
Artisan::command('orders:archive', fn (): int => 0);

Illuminate\Support\Facades\Schedule::command('orders:export')->everyMinute();
Illuminate\Support\Facades\Schedule::command('orders:refund', [
    config('trouble.secrets.argument'), '--token='.config('trouble.secrets.option'),
])->everyMinute();
Illuminate\Support\Facades\Schedule::command('orders:prune')->everyMinute()->when(false);
Illuminate\Support\Facades\Schedule::command('orders:archive')->everyMinute()->runInBackground();
PHP
SECRETS=$WORK/secrets
SECRET_NAMES=(bound refused path query password job address subject argument option)
for _ in "${SECRET_NAMES[@]}"; do php8.4 -r 'echo "secret", bin2hex(random_bytes(12)), "\n";'; done >"$SECRETS"
databases laravel "$DATABASE" >"$APP/config/shop.php"
php8.4 -r '
    $secrets = array_combine(array_slice($argv, 3), file($argv[1], FILE_IGNORE_NEW_LINES));
    echo "<?php return ", var_export(["shop" => require $argv[2], "secrets" => $secrets], true), ";\n";
' "$SECRETS" "$APP/config/shop.php" "${SECRET_NAMES[@]}" >"$APP/config/trouble.php"
rm "$APP/config/shop.php"
# With its default, the log, the application itself would write every address and subject into a log line.
php8.4 -r 'file_put_contents($argv[1], preg_replace("/^MAIL_MAILER=.*$/m", "MAIL_MAILER=array", file_get_contents($argv[1])));' "$APP/.env"
printf '\nLARADAR_ENABLED=true\n' >>"$APP/.env"
# The beacon keeps its log markers in the temporary directory. From here on it records these commands too.
app_artisan() { (cd "$APP" && TMPDIR=$WORK php8.4 artisan "$@"); }
app_artisan optimize >>"$WORK/app-install.log" 2>&1 || fail 'optimize'
[[ -f $APP/bootstrap/cache/config.php ]] || fail 'the configuration is not cached'
ok 'installed'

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
three_chunks() { [[ $(grep -l '"type":"request"' "$READY"/*.ndjson | wc -l) -eq 3 ]]; }
wait_for 5 'one chunk for each visit is in ready/' three_chunks

stage 'Confirmed while ClickHouse is down'
hang_clickhouse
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
stop_clickhouse
start_clickhouse
DRAINERS=0
# Each drainer has a log of its own.
start_drainer() {
    DRAINERS=$((DRAINERS + 1))
    "${LARADAR[@]}" laradar:drain >"$WORK/drain-$DRAINERS.log" 2>&1 &
    DRAINER_PID=$!
}
start_drainer
wait_for 30 'the three waiting requests are on the Requests page' \
    recorded 'map(.route) | sort == ["/hello", "/items", "/items/{item}"]'

started=$SECONDS
visit /items/7 'item 7'
wait_for 30 'a new request is on the Requests page' recorded 'map(.total) | add == 4'
elapsed=$((SECONDS - started))
recorded '.[0] | .method == "GET" and .route == "/items/{item}" and .total == 2 and .success == 2 and .average > 0' >/dev/null ||
    fail 'the new request is not shown as recorded'
ok "it took about $elapsed seconds, and shows GET /items/{item}, two successes and a duration"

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

# stored <expression> [<table>]: asks ClickHouse directly, because the pages show no executions
stored() { databases query "$DATABASE" "SELECT $1 FROM ${2:-request_events} WHERE environment_uuid = '$ENVIRONMENT'"; }
# Rows as well as distinct executions, or a request that is stored twice would go unnoticed.
stored_requests() { [[ $(stored "concat(count(), ' ', uniqExact(execution_id))") == "$1 $1" ]]; }

batch_waits() { [[ $(files "$BATCHES" '*.gz') -ge 1 ]]; }
probe_answers() {
    [[ $(curl --silent --output /dev/null --write-out '%{http_code}' --header "Authorization: Bearer $TOKEN" \
        "http://127.0.0.1:$LARADAR_PORT/api/v1/ingest") == "$1" ]]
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

stage 'ClickHouse stopped, and the drainer killed twice'
kill_drainer() {
    kill -KILL "$DRAINER_PID"
    wait "$DRAINER_PID" 2>/dev/null || true
    DRAINER_PID=
}
page_has_no_figures() {
    figures requests Requests | jq --exit-status '[has("summary", "chart", "table")] == [true, true, true] and [.summary, .chart, .table] == [null, null, null]'
}
banner() { web "/environments/$ENVIRONMENT/settings" | jq --exit-status ".props.pipeline | $1"; }
status_exits() {
    local code=0
    "${LARADAR[@]}" laradar:status >"$WORK/status.log" 2>&1 || code=$?
    [[ $code == "$1" ]] || fail "laradar:status exited with $code instead of $1: $(<"$WORK/status.log")"
    ok "laradar:status exits $1"
}
waits_for_clickhouse() { grep -q 'Could not drain the spool.*"drain_batch":null' "$WORK/drain-$DRAINERS.log"; }
batches_are_accepted() { [[ $(files "$SPOOL/incoming" '*.gz') -ge 1 ]]; }
EVENT_TABLES=(request_events query_events outgoing_request_events exception_events cache_events log_events
    queued_job_events job_attempt_events command_events scheduled_task_events mail_events notification_events)
# source_of <table>: what the summary calls its events
source_of() {
    case $1 in
        cache_events) echo cache_event ;;
        queued_job_events | job_attempt_events) echo job ;;
        *) echo "${1%_events}" ;;
    esac
}
# The rows of every type and their hourly summary, source by source, and all of them and the receipts of their batches.
# The source "user" holds the requests and exceptions of signed-in users a second time, so the receipts do not count
# it. They do count the details of a user, which have no summary. Only one execution has a user, because ClickHouse
# keeps one row for each.
everything_agrees() {
    local rows='' table
    for table in request_events exception_events; do
        rows+="SELECT 'user' AS source, countIf(user != '') AS stored, 0 AS summarised FROM $table WHERE environment_uuid = '$ENVIRONMENT' UNION ALL "
    done
    for table in "${EVENT_TABLES[@]}"; do
        rows+="SELECT '$(source_of "$table")' AS source, count() AS stored, 0 AS summarised FROM $table WHERE environment_uuid = '$ENVIRONMENT' UNION ALL "
    done
    rows+="SELECT source, 0, sum(events) FROM event_rollups WHERE environment_uuid = '$ENVIRONMENT' GROUP BY source"
    stored_requests "$1" && [[ $(databases query "$DATABASE" "
        SELECT countIf(a != b),
            sumIf(a, source != 'user') + (SELECT count() FROM user_details WHERE environment_uuid = '$ENVIRONMENT')
                = (SELECT sum(event_count) FROM ingest_receipts WHERE environment_uuid = '$ENVIRONMENT')
        FROM (SELECT source, sum(stored) AS a, sum(summarised) AS b FROM ($rows) GROUP BY source)
    ") == $'0\t1' ]]
}

banner '. == null' >/dev/null || fail 'the banner is shown before the outage'
status_exits 0
before=$(served)
start_traffic
sleep 2
stop_clickhouse
stopped=$SECONDS
page_has_no_figures >/dev/null || fail 'the Requests page does not say that its data is unavailable'
ok 'the Requests page opens, without figures'
status_exits 1

kill_drainer
start_drainer
wait_for 30 'the drainer was killed, and its successor waits for ClickHouse' waits_for_clickhouse
while ((SECONDS - stopped < CLICKHOUSE_OUTAGE_SECONDS)); do sleep 1; done
wait_for 30 'batches are still accepted' batches_are_accepted
if ((CLICKHOUSE_OUTAGE_SECONDS < 300)); then
    batch=$(find "$SPOOL/incoming" -type f -name '*.gz' | head -n 1)
    php8.4 -r 'exit(touch($argv[1], time() - 360) ? 0 : 1);' "$batch" || fail 'could not make a batch older'
fi
wait_for 60 'the banner is shown' banner '.behind != null'
ok "it says that stored events are $(banner '.behind' | tr -d '"') behind"
status_exits 1

start_clickhouse
returned=$SECONDS
# A sealed directory lives for a moment only, so this looks without a pause, and stops the drainer to look twice.
deadline=$((SECONDS + 60))
while :; do
    ((SECONDS < deadline)) || fail 'the drainer was never caught with a sealed batch'
    compgen -G "$SPOOL/sealed/*" >/dev/null || continue
    kill -STOP "$DRAINER_PID"
    sleep 0.1
    if sealed=$(compgen -G "$SPOOL/sealed/*"); then
        break
    fi
    kill -CONT "$DRAINER_PID"
done
kill_drainer
ok "the drainer was killed again, and left a sealed batch with: $(ls "$sealed" | sed "s/^${ENVIRONMENT}_.*\\././" | sort | uniq -c | xargs)"
start_drainer
sleep 2
stop_traffic

expected=$(served)
wait_for 90 "ClickHouse was away for $((returned - stopped)) seconds; rows, summary and receipts all say $expected" \
    everything_agrees "$expected"
ok "$((expected - before)) of them were made from just before to just after the stop"
wait_for 10 'the banner is gone' banner '. == null'
status_exits 0
[[ $(files "$SPOOL/quarantine" '*') == 0 ]] || fail 'something is in quarantine'
ok 'quarantine is empty'

stage 'A request that goes wrong'
# Prints the content of every file below a directory, with gzip opened.
contents() {
    find "$1" -type f -print0 | while IFS= read -r -d '' file; do
        if [[ $file == *.gz ]]; then gzip -dc "$file"; else cat "$file"; fi
    done
}
# without_secrets <text that must be there> <description> <command that prints what is stored...>
without_secrets() {
    local probe=$1 description=$2 found
    shift 2
    "$@" >"$WORK/searched"
    # Proves that the search looks at the right thing.
    grep -qF "$probe" "$WORK/searched" || fail "$description does not hold \"$probe\""
    found=$(grep -cF -f "$SECRETS" "$WORK/searched") || true
    [[ $found == 0 ]] || fail "$description holds a secret"
    ok "no secret is in $description"
}
every_table() {
    local table
    for table in "${EVENT_TABLES[@]}" event_rollups user_details ingest_receipts; do
        databases query "$DATABASE" "SELECT * FROM $table FORMAT JSONEachRow"
    done
}

# follow_through <text that must be there>: takes what waits in ready/ through each spool into ClickHouse, and
# searches every stop for secrets. The watcher is stopped, and nothing may be served meanwhile.
follow_through() {
    local expected
    without_secrets "$1" "the app's spool" contents "$APP/storage/laradar"
    kill_drainer
    stop_web
    start_watcher
    wait_for 30 'the batch waits on the app host' batch_waits
    without_secrets "$1" "the watcher's spool" contents "$APP/storage/laradar"
    start_web
    wait_for 60 "the batch is in Laradar's spool" delivered
    without_secrets "$1" "Laradar's spool" contents "$SPOOL"
    start_drainer
    expected=$(served)
    wait_for 60 "rows, summary and receipts of every type agree on $expected requests" everything_agrees "$expected"
    without_secrets "$1" 'any table of ClickHouse' every_table
}

stop_watcher
[[ $(curl --silent --output /dev/null --write-out '%{http_code}' --max-time 30 "http://127.0.0.1:$APP_PORT/trouble") == 500 ]] ||
    fail '/trouble did not answer 500'
echo /trouble >>"$WORK/served"
trouble_written() { grep -rqs 'Order 7 failed' "$READY"; }
wait_for 5 'the chunk is in ready/' trouble_written
follow_through 'Order 7 failed'

# on_page <description> <page> <component> <jq condition on the rows of its table>
on_page() {
    shows "$2" "$3" "$4" >/dev/null || {
        figures "$2" "$3" >"$WORK/page.json" || true
        fail "$1 is not on its page; see $WORK/page.json"
    }
    ok "$1 is on its page"
}
on_page 'the request' requests Requests 'any(.route == "/trouble" and .server_errors == 1 and .total == 1)'
on_page 'the slow query' queries Queries \
    'any(.connection == "shop" and .query == "select pg_sleep(0.3), cast(? as text)" and .total == 1 and .average >= 300000)'
on_page 'the failed call' outgoing-requests OutgoingRequests 'any(.host == "127.0.0.1" and .failed == 1 and .total == 1)'
on_page 'the exception' exceptions Exceptions \
    'any(.exception == "RuntimeException" and .message == "Order 7 failed" and .is_unhandled and .total == 1)'
on_page 'the failed query' exceptions Exceptions \
    'any(.exception == "Illuminate\\Database\\QueryException" and .message == "SQLSTATE[42P01] select * from missing where card = ?" and (.is_unhandled | not))'
on_page 'the log line' logs Logs \
    'any(.message == "Payment is late" and .level == "warning" and .execution_name == "GET /trouble" and .context == [{"key":"order","value":"7"},{"key":"password","value":"[redacted]"}])'
[[ $(stored 'count()' user_details) == 0 ]] || fail 'somebody signed in to the app'

stage 'Every kind of work'
stop_watcher
visit /checkout placed
app_artisan queue:work --stop-when-empty >"$WORK/worker.log" 2>&1 || fail 'queue:work'
# The scheduler exits normally although one of its tasks fails.
app_artisan schedule:run >"$WORK/schedule.log" 2>&1 || fail 'schedule:run'
ok 'the app served a signed-in user, a worker emptied its queue, and the scheduler ran once'
# in_ready <records> <text in each of them...>
in_ready() {
    local records=$1 found text
    shift
    found=$(cat "$READY"/*.ndjson)
    for text in "$@"; do found=$(grep -F "$text" <<<"$found"); done
    [[ $(grep -c . <<<"$found") == "$records" ]]
}
# The task in the background is over last.
wait_for 15 'four scheduled tasks are recorded' in_ready 4 '"type":"scheduled_task"'
wait_for 15 'and the commands of three of them' in_ready 3 '"type":"command"' '"name":"orders:'
follow_through 'orders:refund'

on_page 'the signed-in user' users Users \
    'length == 1 and (.[0] | .name == "Zoë" and .username == "zoe@example.com" and .total == 1 and .exceptions == 1)'
on_page 'the request' requests Requests 'any(.route == "/checkout" and .success == 1 and .total == 1)'
on_page 'the cache key' cache Cache 'any(.key == "catalogue" and .misses == 1)'
on_page 'the log line of a job' logs Logs \
    'any(.message == "Order shipped" and .execution_type == "job" and .execution_name == "App\\Jobs\\ShipOrder")'
on_page 'each job, as queued and as processed,' jobs Jobs 'length == 3 and
    (map(.job) | sort == ["App\\Jobs\\ShipOrder", "App\\Mail\\OrderPlaced", "App\\Notifications\\OrderShipped"])
    and all(.queue == "default" and .queued == 1 and .processed == 1 and .total == 1 and .average > 0)'
on_page 'each message' mail Mail \
    '(map(.mailable) | sort == ["App\\Mail\\OrderPlaced", "App\\Notifications\\OrderShipped"]) and all(.sent == 1)'
on_page 'the notification' notifications Notifications \
    'length == 1 and (.[0] | .notification == "App\\Notifications\\OrderShipped" and .channel == "mail" and .sent == 1)'
on_page 'each command, and neither the worker nor the scheduler,' commands Commands \
    'map(select(.command != "optimize") | [.command, .successful, .failed]) | sort
        == [["orders:archive", 1, 0], ["orders:export", 1, 0], ["orders:refund", 0, 1]]'
on_page 'each scheduled task, two of them without a duration,' scheduled-tasks ScheduledTasks \
    'map([.task, .processed, .skipped, .failed, .average != null]) | sort == [
        ["orders:archive", 1, 0, 0, false], ["orders:export", 1, 0, 0, true],
        ["orders:prune", 0, 1, 0, false], ["orders:refund", 0, 0, 1, true]]'

on_page 'the failure of a task' exceptions Exceptions \
    'map(select(.message == "Scheduled command [orders:refund] failed with exit code [3].")) | length == 1 and (.[0] | .is_unhandled and .total == 1)'

overview_agrees() {
    jq --exit-status --null-input \
        --argjson overview "$(figures overview Overview)" --argjson requests "$(figures requests Requests)" \
        --argjson exceptions "$(figures exceptions Exceptions)" --argjson jobs "$(figures jobs Jobs)" '
        ($overview.summary | [.requests, .exceptions, .jobs]) == [$requests.summary, $exceptions.summary, $jobs.summary]
        and $overview.summary.events == ([$requests, $exceptions, $jobs] | map(.summary.events) | add)
        and ([$requests, $exceptions, $jobs] | all(.summary.events > 0))
        and ($overview.table | (.jobs | length) == 3 and (.exceptions | length) > 0)
        and $overview.table.jobs - $jobs.table.rows == []
        and $overview.table.exceptions - $exceptions.table.rows == []'
}
# A second time only if an hour ends between two of these pages.
wait_for 15 'the overview has the same figures and rows as the pages' overview_agrees

trace=$(databases query "$DATABASE" "SELECT trace_id FROM request_events WHERE environment_uuid = '$ENVIRONMENT' AND path = '/checkout'")
[[ $trace =~ ^[0-9a-f-]{36}$ ]] || fail 'the request has no trace id'
for table in queued_job_events job_attempt_events; do
    [[ $(stored "concat(count(), ' ', countIf(trace_id = '$trace'))" $table) == '3 3' ]] ||
        fail "$table does not hold three rows with the trace id of the request"
done
ok 'the request, its three jobs and their attempts have one trace id'
grep -q 'Order placed' "$APP/storage/logs/laravel.log" && grep -q 'Order shipped' "$APP/storage/logs/laravel.log" ||
    fail "the app's log does not hold the lines of the request and its job"
! grep -qF "$trace" "$APP/storage/logs/laravel.log" || fail "the trace id is in the app's log"
ok "that id is not in the app's log"

stage 'A full spool'
printf 'LARADAR_SPOOL_MAX_FILES=5\nLARADAR_SPOOL_MAX_BYTES=1000000\n' >>"$APP/.env"
app_artisan optimize >>"$WORK/app-install.log" 2>&1 || fail 'optimize'
settings=$(app_artisan config:show laradar-beacon)
grep -Eq 'max_files .* 5 *$' <<<"$settings" && grep -Eq 'max_bytes .* 1000000 *$' <<<"$settings" ||
    fail 'the cached configuration does not have the new limits'
ok 'the limits from .env are in the cached configuration'
# These two commands were recorded as well.
wait_for 30 'the watcher emptied the spool' spool_empty
stop_watcher
spool_empty || fail 'the spool is not empty'
before=$(served)

# Lets the next request measure the spool again without waiting a minute.
age_usage() { touch -t 202001010000 "$APP/storage/laradar/usage"; }
age_usage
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
