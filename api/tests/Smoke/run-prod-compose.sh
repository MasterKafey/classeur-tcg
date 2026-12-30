#!/usr/bin/env bash
# Smoke test of compose.prod.yaml: generates a throwaway .env.prod, starts the stack on port 8099 under its own
# project name, runs the image smoke test, checks the worker and the migrations, then removes everything.
# Usage (from anywhere): api/tests/Smoke/run-prod-compose.sh [down]
#   down                 only removes a stack left up by KEEP_UP=1
# Optional environment (used by CI to chain a Playwright run on the same stack):
#   KEEP_UP=1            leave the stack and .env.prod.smoke.tmp in place (run "down" afterwards)
#   SKIP_BACKUP=1        skip the backup round trip (scripts/backup.sh: dump, drop, restore)
#   COMPOSE_EXTRA_FILE   additional compose file (e.g. compose.prod.ci.yaml, adds Mailpit)
#   SMOKE_MAILER_DSN     MAILER_DSN of the stack (default null://null)
#   CATALOG_SOURCE, MAGIC_CATALOG_SOURCE, POKEMON_CATALOG_SOURCE, CYBERPUNK_CATALOG_SOURCE, PRICE_SOURCE  override the sources of .env.prod.dist (e.g. fixture)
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

# Throwaway configuration: .env.prod.dist with random secrets, HTTP only on $PORT, set up like the documented
# reverse-proxy mode (ports bound to 127.0.0.1, the gateway of the stack network trusted). Its own subnet, so that it
# never collides with a real stack on the same host.
SUBNET_PREFIX=172.30.43
sed \
	-e "s|^SERVER_NAME=.*|SERVER_NAME=:80|" \
	-e "s|^HTTP_PORT=.*|HTTP_PORT=$PORT|" \
	-e "s|^HTTPS_PORT=.*|HTTPS_PORT=8498|" \
	-e "s|^HTTP_BIND=.*|HTTP_BIND=127.0.0.1|" \
	-e "s|^HTTPS_BIND=.*|HTTPS_BIND=127.0.0.1|" \
	-e "s|^PROD_SUBNET=.*|PROD_SUBNET=$SUBNET_PREFIX.0/24|" \
	-e "s|^TRUSTED_PROXIES=.*|TRUSTED_PROXIES=$SUBNET_PREFIX.1|" \
	-e "s|^APP_SECRET=.*|APP_SECRET=$(rand 32)|" \
	-e "s|replace-me-with-48-random-hex-characters|$DB_PASSWORD|g" \
	-e "s|^MAILER_DSN=.*|MAILER_DSN=${SMOKE_MAILER_DSN:-null://null}|" \
	-e "s|^CATALOG_SOURCE=.*|CATALOG_SOURCE=${CATALOG_SOURCE:-ygoprodeck}|" \
	-e "s|^MAGIC_CATALOG_SOURCE=.*|MAGIC_CATALOG_SOURCE=${MAGIC_CATALOG_SOURCE:-scryfall}|" \
	-e "s|^POKEMON_CATALOG_SOURCE=.*|POKEMON_CATALOG_SOURCE=${POKEMON_CATALOG_SOURCE:-tcgdex}|" \
	-e "s|^CYBERPUNK_CATALOG_SOURCE=.*|CYBERPUNK_CATALOG_SOURCE=${CYBERPUNK_CATALOG_SOURCE:-deckodex}|" \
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

# A placeholder of .env.prod.dist left in place: the container refuses to start, naming the variable.
if out="$("${COMPOSE[@]}" run --rm --no-deps -T -e APP_SECRET=replace-me-with-64-random-hex-characters php true 2>&1)"; then
	fail "placeholder APP_SECRET was not refused: $out"
elif printf '%s' "$out" | grep -q 'Refusing to start: APP_SECRET'; then
	pass 'placeholder APP_SECRET is refused at startup'
else
	fail "placeholder APP_SECRET: unexpected failure: $out"
fi

# The session cookie is always Secure in production, whatever the proxy says.
"${COMPOSE[@]}" exec -T php php bin/console debug:container --parameter=session.storage.options --format=json 2>/dev/null \
	| tr -d ' \n' | grep -q '"cookie_secure":true' \
	&& pass 'session cookie is Secure in prod' || fail 'session cookie_secure is not true in prod'

# Through a trusted proxy (here curl through the published port, which reaches php from the gateway of the stack
# network, like a proxy on the host), the limiters see the forwarded client address: the key of the reset IP limiter.
code="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 -X POST "http://localhost:$PORT/api/auth/password-reset/request" \
	-H 'Content-Type: application/json' -H 'X-Forwarded-For: 203.0.113.7' -H 'X-Forwarded-Proto: https' \
	-d '{"email":"nobody@classeur.example"}')"
[ "$code" = 202 ] && pass 'forwarded password-reset request -> 202' || fail "forwarded password-reset request -> expected 202, got $code"
seen="$("${COMPOSE[@]}" exec -T database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -tA -c "SELECT COUNT(*) FROM cache_items WHERE position(convert_to('"'reset:203.0.113.7'"', '"'UTF8'"') in item_data) > 0"' | tr -d '\r')"
[ "$seen" = 1 ] && pass 'limiter keyed on the forwarded client address' || fail "limiter not keyed on the forwarded client address (rows: '$seen')"

# The long-lived connections of the FrankenPHP workers (sessions, limiter cache, LOCK_DSN advisory locks) survive a
# restart of PostgreSQL: wrong credentials still give 401, not 500.
if "${COMPOSE[@]}" restart database >/dev/null 2>&1 && "${COMPOSE[@]}" up -d --wait database >/dev/null 2>&1; then
	code="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 15 -X POST "http://localhost:$PORT/api/auth/login" \
		-H 'Content-Type: application/json' -d '{"email":"nobody@classeur.example","password":"wrong-password"}')"
	[ "$code" = 401 ] && pass 'login with wrong credentials after a database restart -> 401' \
		|| fail "login with wrong credentials after a database restart -> expected 401, got $code"
else
	fail 'restart of the database'
fi

# Backup round trip: dump, drop and recreate the database, restore, then the application answers again.
if [ "${SKIP_BACKUP:-0}" != 1 ]; then
	backup_dir="$(mktemp -d)"
	backup() { COMPOSE_ENV_FILE="$ENV_FILE" COMPOSE_PROJECT="$PROJECT" bash "$ROOT/scripts/backup.sh" "$@"; }
	"${COMPOSE[@]}" exec -T database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "CREATE TABLE smoke_marker AS SELECT 42 AS answer"' >/dev/null
	if dump="$(backup "$backup_dir")" && [ -s "$dump" ]; then
		pass "backup written ($(basename "$dump"))"
		# Personal data: readable by its owner only (file modes mean nothing on a Windows host).
		if [ "$(uname -s)" = Linux ]; then
			mode="$(stat -c %a "$dump")"
			[ "$mode" = 600 ] && pass 'backup is readable by its owner only (600)' || fail "backup mode is $mode, expected 600"
		fi
		"${COMPOSE[@]}" stop php worker >/dev/null
		"${COMPOSE[@]}" exec -T database sh -c 'dropdb --force -U "$POSTGRES_USER" "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB"' 			&& pass 'database dropped and recreated' || fail 'drop and recreate of the database'
		backup restore "$dump" && pass 'backup restored' || fail 'restore'
		"${COMPOSE[@]}" start php worker >/dev/null
		marker="$("${COMPOSE[@]}" exec -T database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -tA -c "SELECT answer FROM smoke_marker"' | tr -d '')"
		[ "$marker" = 42 ] && pass 'restored database holds the data written before the dump' || fail "marker table after restore: '$marker'"
		ok=0
		for _ in $(seq 1 30); do
			if [ "$(curl -sS -o /dev/null -w '%{http_code}' --max-time 5 "http://localhost:$PORT/api/health" 2>/dev/null)" = 200 ]; then ok=1; break; fi
			sleep 2
		done
		[ "$ok" = 1 ] && pass '/api/health answers 200 after restore' || fail '/api/health does not answer 200 after restore'
		"${COMPOSE[@]}" exec -T php php bin/console doctrine:migrations:up-to-date 			&& pass 'migrations are up to date after restore' || fail 'migrations are not up to date after restore'
	else
		fail 'backup.sh did not produce a dump'
	fi
	rm -rf "$backup_dir"
fi

if [ "$failures" -eq 0 ]; then
	echo 'All compose checks passed'
else
	echo "$failures check(s) failed" >&2
	exit 1
fi
