#!/usr/bin/env bash
# Smoke test of the production image (API + SPA behind one Caddy).
# Usage: tests/Smoke/prod-image.sh <base-url>   e.g. http://localhost:8099
set -uo pipefail

BASE_URL="${1:?usage: $0 <base-url>}"
BASE_URL="${BASE_URL%/}"
failures=0

fail() {
	echo "FAIL: $1" >&2
	failures=$((failures + 1))
}

pass() {
	echo "ok:   $1"
}

# fetch <path>: sets STATUS, HEADERS (lowercased) and BODY.
fetch() {
	local raw
	raw="$(curl -sS -i --max-time 15 "$BASE_URL$1" | tr -d '\000')" || { STATUS=000; HEADERS=''; BODY=''; return; }
	raw="${raw//$'\r'/}"
	# curl -i may print several header blocks (1xx); keep the last one.
	STATUS="$(printf '%s' "$raw" | grep -m1 -E '^HTTP/' | awk '{print $2}')"
	HEADERS="$(printf '%s' "$raw" | sed -n '1,/^$/p' | tr 'A-Z' 'a-z')"
	BODY="$(printf '%s' "$raw" | sed '1,/^$/d')"
}

expect_status() {
	[ "$STATUS" = "$2" ] && pass "$1 -> $2" || fail "$1 -> expected $2, got $STATUS"
}

expect_header() {
	if printf '%s\n' "$HEADERS" | grep -qF "$(printf '%s' "$2" | tr 'A-Z' 'a-z')"; then
		pass "$1 has header $2"
	else
		fail "$1 is missing header: $2"
	fi
}

fetch /
expect_status / 200
case "$BODY" in *'<div id="root">'*) pass '/ serves the SPA' ;; *) fail '/ does not contain <div id="root">' ;; esac
expect_header / 'Content-Security-Policy:'
expect_header / 'X-Content-Type-Options: nosniff'
expect_header / 'Referrer-Policy: strict-origin-when-cross-origin'
expect_header / 'Permissions-Policy:'
expect_header / 'Cache-Control: no-cache'
ROOT_BODY="$BODY"

fetch /classeur/00000000-0000-7000-8000-000000000000
expect_status '/classeur/<uuid>' 200
[ "$BODY" = "$ROOT_BODY" ] && pass 'client route falls back to index.html' || fail 'client route does not serve the same HTML as /'

fetch /api/health
expect_status /api/health 200
case "$HEADERS" in *'content-type: application/json'*) pass '/api/health is JSON' ;; *) fail '/api/health is not application/json' ;; esac

fetch /api/does-not-exist
expect_status /api/does-not-exist 404
case "$HEADERS" in *'content-type: application/problem+json'*) pass '404 is application/problem+json' ;; *) fail '404 is not application/problem+json' ;; esac

# Hashed assets are immutable.
asset="$(printf '%s' "$ROOT_BODY" | grep -oE '/assets/[^"]+\.js' | head -1)"
if [ -n "$asset" ]; then
	fetch "$asset"
	expect_status "$asset" 200
	expect_header "$asset" 'Cache-Control: public, max-age=31536000, immutable'
else
	fail 'no /assets/*.js referenced by index.html'
fi

if [ "$failures" -gt 0 ]; then
	echo "$failures check(s) failed" >&2
	exit 1
fi
echo 'All checks passed'
