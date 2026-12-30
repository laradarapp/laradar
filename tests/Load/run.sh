#!/usr/bin/env bash
#
# Shows whether one install sustains 6,000 events a second, through ingest, the spool and one drainer into
# ClickHouse. The rule it passes by, and the last recorded result, are in README.md beside it. Run by hand:
#
#   bash tests/Load/run.sh            one minute to settle, then five minutes measured
#   bash tests/Load/run.sh 60         a trial: one minute to settle, then 60 seconds measured
#
# It needs PHP 8.4, the port below, and the PostgreSQL and ClickHouse servers of the server's .env file. On both
# it creates one database of its own, named laradar_load_..., and drops it afterwards.

set -euo pipefail

SERVER=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
MEASURED_SECONDS=${1:-300}
WEB_WORKERS=4
LARADAR_PORT=8793

DATABASE=laradar_load_$(date +%Y%m%d%H%M%S)_$$
HAS_DATABASE=
WORK=$(mktemp -d)
WEB_PID=
DRAINER_PID=
SENDER_PID=

# No free-space floor, so that a full disk of this machine does not fail the run. The users and passwords of both
# databases come from .env.
SETTINGS=(env DB_CONNECTION=pgsql DB_URL= DB_DATABASE="$DATABASE" CLICKHOUSE_DATABASE="$DATABASE"
    LARADAR_SPOOL_PATH="$WORK/spool" LARADAR_SPOOL_MIN_FREE_BYTES=0 LOG_CHANNEL=stderr)

ok() { printf '   ok: %s\n' "$1"; }
fail() {
    printf '   FAILED: %s\n' "$1" >&2
    exit 1
}
databases() { php8.4 "$SERVER/tests/EndToEnd/databases.php" "$@"; }
listening() { (exec 3<>"/dev/tcp/127.0.0.1/$LARADAR_PORT") 2>/dev/null; }

cleanup() {
    local status=$?
    set +e
    trap - EXIT INT TERM

    for pid in $SENDER_PID $WEB_PID $DRAINER_PID; do kill "$pid" 2>/dev/null; done
    for pid in $SENDER_PID $WEB_PID $DRAINER_PID; do wait "$pid" 2>/dev/null; done

    if [[ -n $HAS_DATABASE ]]; then
        if [[ $DATABASE == laradar_load_* ]] && databases drop "$DATABASE"; then
            ok "dropped $DATABASE"
        else
            printf '   FAILED: could not drop %s\n' "$DATABASE" >&2
            status=1
        fi
    fi
    if [[ -n $WEB_PID ]] && listening; then
        printf '   FAILED: something still listens on port %s\n' "$LARADAR_PORT" >&2
        status=1
    fi

    if ((status == 0)); then
        rm -rf "$WORK"
        printf '\nPASSED\n'
    else
        printf '\nFAILED. The logs are in %s\n' "$WORK" >&2
    fi
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

[[ $MEASURED_SECONDS =~ ^[1-9][0-9]*$ ]] && ((MEASURED_SECONDS >= 60 && MEASURED_SECONDS % 30 == 0)) ||
    fail 'measure at least 60 seconds, and a multiple of 30'
# With a cached configuration the settings above would be ignored, and the real databases used.
[[ ! -f $SERVER/bootstrap/cache/config.php ]] || fail 'the server has a cached configuration; run "php artisan config:clear"'
! listening || fail "port $LARADAR_PORT is already in use"

databases create "$DATABASE" || fail 'could not create the databases'
HAS_DATABASE=yes
"${SETTINGS[@]}" php8.4 "$SERVER/tests/EndToEnd/target.php" "$DATABASE" || fail 'Laradar would use another database'
"${SETTINGS[@]}" php8.4 "$SERVER/artisan" migrate --force >"$WORK/migrate.log" 2>&1 || fail 'migrate'
ok "created $DATABASE on ClickHouse $(databases query "$DATABASE" 'SELECT version()')"

"${SETTINGS[@]}" PHP_CLI_SERVER_WORKERS=$WEB_WORKERS php8.4 "$SERVER/artisan" serve --no-reload --port=$LARADAR_PORT \
    >"$WORK/web.log" 2>&1 &
WEB_PID=$!
"${SETTINGS[@]}" php8.4 "$SERVER/artisan" laradar:drain >"$WORK/drain.log" 2>&1 &
DRAINER_PID=$!
for _ in {1..30}; do listening && break || sleep 0.5; done
listening || fail 'Laradar is not serving'
ok "Laradar is serving with $WEB_WORKERS workers, and one drainer runs"

"${SETTINGS[@]}" php8.4 "$SERVER/tests/Load/send.php" "http://127.0.0.1:$LARADAR_PORT" "$MEASURED_SECONDS" &
SENDER_PID=$!
passed=0
wait "$SENDER_PID" || passed=$?
SENDER_PID=
kill -0 "$DRAINER_PID" 2>/dev/null || fail "the drainer ended early: $(<"$WORK/drain.log")"
((passed == 0)) || fail 'see above'
