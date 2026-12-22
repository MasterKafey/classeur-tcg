#!/usr/bin/env bash
# Smoke test of compose.prod.yaml: generates a throwaway .env.prod, starts the stack on port 8099 under its own
# project name, runs the image smoke test, checks the worker and the migrations, then removes everything.
# Usage (from anywhere): api/tests/Smoke/run-prod-compose.sh [down]
#   down                 only removes a stack left up by KEEP_UP=1
# Optional environment (used by CI to chain a Playwright run on the same stack):
#   KEEP_UP=1            leave the stack and .env.prod.smoke.tmp in place (run "down" afterwards)
#   COMPOSE_EXTRA_FILE   additional compose file (e.g. compose.prod.ci.yaml, adds Mailpit)
#   SMOKE_MAILER_DSN     MAILER_DSN of the stack (default null://null)
#   CATALOG_SOURCE, MAGIC_CATALOG_SOURCE, PRICE_SOURCE  override the sources of .env.prod.dist (e.g. fixture)
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$ROOT"

PROJECT=classeur-prod-smoke
PORT=8099
ENV_FILE="$ROOT/.env.prod.smoke.tmp"
COMPOSE=(docker compose -f compose.prod.yaml)
[ -n "${COMPOSE_EXTRA_FILE:-}" ] && COMPOSE+=(-f "$COMPOSE_EXTRA_FILE")
COMPOSE+=(--env-file "$ENV_FILE" -p "$PROJECT")

cleanup() {
	"${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1
	rm -f "$ENV_FILE"
}
if [ "${KEEP_UP:-0}" != 1 ]; then trap cleanup EXIT; fi

rand() { head -c "$1" /dev/urandom | od -An -tx1 | tr -d ' \n'; }
DB_PASSWORD="$(rand 24)"

# Throwaway configuration: .env.prod.dist with random secrets, HTTP only on $PORT.
sed \
	-e "s|^SERVER_NAME=.*|SERVER_NAME=:80|" \
	-e "s|^HTTP_PORT=.*|HTTP_PORT=$PORT|" \
	-e "s|^HTTPS_PORT=.*|HTTPS_PORT=8498|" \
	-e "s|^APP_SECRET=.*|APP_SECRET=$(rand 32)|" \
	-e "s|replace-me-with-48-random-hex-characters|$DB_PASSWORD|g" \
	-e "s|^MAILER_DSN=.*|MAILER_DSN=${SMOKE_MAILER_DSN:-null://null}|" \
	-e "s|^CATALOG_SOURCE=.*|CATALOG_SOURCE=${CATALOG_SOURCE:-ygoprodeck}|" \
	-e "s|^MAGIC_CATALOG_SOURCE=.*|MAGIC_CATALOG_SOURCE=${MAGIC_CATALOG_SOURCE:-scryfall}|" \
	-e "s|^PRICE_SOURCE=.*|PRICE_SOURCE=${PRICE_SOURCE:-cardmarket}|" \
	-e "s|^APP_WEB_URL=.*|APP_WEB_URL=http://localhost:$PORT|" \
	.env.prod.dist >"$ENV_FILE"

if [ "${1:-}" = down ]; then
	cleanup
	exit 0
fi

failures=0
fail() { echo "FAIL: $1" >&2; failures=$((failures + 1)); }
pass() { echo "ok:   $1"; }

if ! "${COMPOSE[@]}" up --build --wait; then
	"${COMPOSE[@]}" logs --tail=50 >&2
	echo 'FAIL: compose up --wait' >&2
	exit 1
fi

bash "$ROOT/api/tests/Smoke/prod-image.sh" "http://localhost:$PORT" || fail 'prod-image.sh'

if "${COMPOSE[@]}" ps worker | grep -qE 'running|Up'; then pass 'worker is running'; else fail 'worker is not running'; fi

# The migrations were applied by php at startup, not by the worker.
"${COMPOSE[@]}" exec -T php php bin/console doctrine:migrations:up-to-date \
	&& pass 'migrations are up to date' || fail 'migrations are not up to date'

# The login throttling needs the shared lock (LOCK_DSN) and the cache table: wrong credentials give 401, not 500.
code="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 -X POST "http://localhost:$PORT/api/auth/login" \
	-H 'Content-Type: application/json' -d '{"email":"nobody@classeur.example","password":"wrong-password"}')"
[ "$code" = 401 ] && pass 'login with wrong credentials -> 401' || fail "login with wrong credentials -> expected 401, got $code"

if [ "$failures" -eq 0 ]; then
	echo 'All compose checks passed'
else
	echo "$failures check(s) failed" >&2
	exit 1
fi
