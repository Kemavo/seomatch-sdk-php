#!/usr/bin/env bash
#
# End-to-end test under PHP's built-in server, with the bundled autoloader only (no Composer):
#  1. tests/e2e/endpoint.php, called with curl exactly as SeoMatch calls it; the events it records are checked;
#  2. the drop-in example (examples/drop-in) with its skeleton handler answers every call;
#  3. bin/seomatch.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"

KEY="$(php "$ROOT/tests/e2e/body.php" KEY)"
WRONG_KEY='00000000-0000-4000-8000-0000000000ff'
ENDPOINT="http://127.0.0.1:8080/seomatch"
DROP_IN="http://127.0.0.1:8081/seomatch"

PIDS=()
cleanup() {
    local status=$?
    for pid in "${PIDS[@]}"; do kill "$pid" 2>/dev/null || true; done
    if [ "$status" -ne 0 ]; then
        echo "--- endpoint log"; cat "$WORK/endpoint.log" "$WORK/server.log" 2>/dev/null || true
        echo "--- drop-in log"; cat "$WORK/drop-in.log" 2>/dev/null || true
    fi
    rm -rf "$WORK"
}
trap cleanup EXIT

SEOMATCH_E2E_DIR="$WORK" SEOMATCH_API_KEY="$KEY" \
    php -S 127.0.0.1:8080 "$ROOT/tests/e2e/endpoint.php" > "$WORK/endpoint.log" 2>&1 &
PIDS+=($!)
SEOMATCH_AUTOLOAD="$ROOT/autoload.php" SEOMATCH_API_KEY="$KEY" \
    php -S 127.0.0.1:8081 "$ROOT/examples/drop-in/seomatch-api.php" > "$WORK/drop-in.log" 2>&1 &
PIDS+=($!)

for _ in $(seq 1 50); do
    if curl -fsS -o /dev/null "$ENDPOINT/api" 2>/dev/null && curl -fsS -o /dev/null "$DROP_IN/api" 2>/dev/null; then break; fi
    sleep 0.2
done

fail() { echo "FAIL: $*" >&2; exit 1; }
body() { php "$ROOT/tests/e2e/body.php" "$1"; }

# request <expected status> <method> <url> [curl arguments...]
# Leaves the response body in $WORK/body.
request() {
    local expected="$1" method="$2" url="$3"
    shift 3
    local status
    status="$(curl -sS -o "$WORK/body" -w '%{http_code}' -X "$method" "$@" "$url")"
    if [ "$status" != "$expected" ]; then
        fail "$method $url answered $status, expected $expected: $(cat "$WORK/body")"
    fi
    echo "ok  $status $method ${url#http://127.0.0.1:}"
}

# SeoMatch runs the connection test (GET /api with the key) before every call, then sends the call with a JSON
# body; a publish without content has no body and no content type.
call() {
    local base="$1" method="$2" path="$3" json="${4-}"
    request 200 GET "$base/api" -H "X-Api-Key: $KEY"
    if [ -n "$json" ]; then
        request 200 "$method" "$base$path" -H "X-Api-Key: $KEY" -H 'Content-Type: application/json; charset=utf-8' --data-binary "$json"
    else
        request 200 "$method" "$base$path" -H "X-Api-Key: $KEY" -H 'Content-Type:' --data-binary ''
    fi
}

image() {
    local base="$1" id="$2"
    request 200 POST "$base/api/articles/$id/images?name=$(body IMAGE_NAME)&type=Header" \
        -H "X-Api-Key: $KEY" -H 'Content-Type: application/octet-stream' --data-binary "@$WORK/cover.png"
}

json_field() { php -r '$d = json_decode((string) file_get_contents($argv[1]), true); echo is_array($d) && isset($d[$argv[2]]) && is_scalar($d[$argv[2]]) ? $d[$argv[2]] : "";' "$WORK/body" "$1"; }

body png > "$WORK/cover.png"

echo "== ping"
request 200 GET "$ENDPOINT/api"
[ "$(cat "$WORK/body")" = '{"status":"ok"}' ] || fail "anonymous ping: $(cat "$WORK/body")"
request 200 GET "$ENDPOINT/api" -H "X-Api-Key: $(echo "$KEY" | tr 'a-f' 'A-F')"
[ "$(json_field name)" = 'seomatch-sdk-php' ] || fail "ping with the key: $(cat "$WORK/body")"
request 401 GET "$ENDPOINT/api" -H "X-Api-Key: $WRONG_KEY"

echo "== article 1: draft, then a publish without a body (older SeoMatch versions)"
call "$ENDPOINT" POST /api/articles "$(body CREATE)"
[ "$(json_field id)" = e2e-1 ] || fail "create: $(cat "$WORK/body")"
[ "$(json_field url)" = https://shop.example.com/blog/e2e-1 ] || fail "create url: $(cat "$WORK/body")"
call "$ENDPOINT" PUT /api/articles/e2e-1/culture "$(body CULTURE)"
call "$ENDPOINT" PUT /api/articles/e2e-1/title "$(body TITLE)"
call "$ENDPOINT" PUT /api/articles/e2e-1/description "$(body DESCRIPTION)"
call "$ENDPOINT" PUT /api/articles/e2e-1/draft-content "$(body DRAFT)"
call "$ENDPOINT" PUT /api/articles/e2e-1/flags "$(body FLAGS)"
image "$ENDPOINT" e2e-1
call "$ENDPOINT" POST /api/articles/e2e-1/publish
call "$ENDPOINT" PUT /api/articles/e2e-1/status "$(body STATUS_SHOW)"
call "$ENDPOINT" PUT /api/articles/e2e-1/published-date "$(body PUBLISHED_DATE)"
# SeoMatch may send an event again.
call "$ENDPOINT" PUT /api/articles/e2e-1/title "$(body TITLE)"
call "$ENDPOINT" PUT /api/articles/e2e-1/status "$(body STATUS_SHOW)"

echo "== article 2: sent again by a current SeoMatch version"
call "$ENDPOINT" POST /api/articles "$(body CREATE)"
[ "$(json_field id)" = e2e-2 ] || fail "create: $(cat "$WORK/body")"
call "$ENDPOINT" PUT /api/articles/e2e-2/title "$(body TITLE)"
call "$ENDPOINT" PUT /api/articles/e2e-2/description "$(body DESCRIPTION)"
call "$ENDPOINT" POST /api/articles/e2e-2/publish "$(body PUBLISH_WITH_CONTENT)"
image "$ENDPOINT" e2e-2
call "$ENDPOINT" PUT /api/articles/e2e-2/status "$(body STATUS_SHOW)"

echo "== errors"
request 401 POST "$ENDPOINT/api/articles" -H 'Content-Type: application/json' --data-binary "$(body CREATE)"
request 401 POST "$ENDPOINT/api/articles" -H "X-Api-Key: $WRONG_KEY" --data-binary "$(body CREATE)"
request 401 PUT "$ENDPOINT/api/articles/e2e-1/title" --data-binary "$(body TITLE)"
request 404 GET "$ENDPOINT/api/articles/e2e-1" -H "X-Api-Key: $KEY"
request 404 PUT "$ENDPOINT/api/articles/no-such-article/title" -H "X-Api-Key: $KEY" --data-binary "$(body TITLE)"
request 405 GET "$ENDPOINT/api/articles/e2e-1/title" -H "X-Api-Key: $KEY"
request 400 PUT "$ENDPOINT/api/articles/e2e-1/status" -H "X-Api-Key: $KEY" --data-binary '"Bogus"'
request 400 PUT "$ENDPOINT/api/articles/e2e-1/title" -H "X-Api-Key: $KEY" --data-binary '{not json'
request 400 POST "$ENDPOINT/api/articles/e2e-1/images?name=not-a-guid&type=Header" -H "X-Api-Key: $KEY" --data-binary "@$WORK/cover.png"
request 415 POST "$ENDPOINT/api/articles/e2e-1/images?type=Header" -H "X-Api-Key: $KEY" --data-binary '<svg xmlns="http://www.w3.org/2000/svg"/>'
head -c 2000000 /dev/zero | tr '\0' 'a' > "$WORK/large.txt"
request 413 PUT "$ENDPOINT/api/articles/e2e-1/draft-content" -H "X-Api-Key: $KEY" --data-binary "@$WORK/large.txt"
if grep -qi "$KEY" "$WORK/endpoint.log" "$WORK/server.log"; then fail "the API key appears in a log"; fi

echo "== events"
php "$ROOT/tests/e2e/assert-events.php" "$WORK/events.jsonl"

echo "== the drop-in example"
request 200 GET "$DROP_IN/api" -H "X-Api-Key: $KEY"
[ "$(json_field name)" = 'seomatch-sdk-php' ] || fail "drop-in ping: $(cat "$WORK/body")"
request 401 GET "$DROP_IN/api" -H "X-Api-Key: $WRONG_KEY"
call "$DROP_IN" POST /api/articles "$(body CREATE)"
ID="$(json_field id)"
[[ "$ID" =~ ^[0-9a-f]{16}$ ]] || fail "drop-in create: $(cat "$WORK/body")"
[ "$(json_field url)" = "https://example.com/blog/$ID" ] || fail "drop-in url: $(cat "$WORK/body")"
call "$DROP_IN" PUT "/api/articles/$ID/culture" "$(body CULTURE)"
call "$DROP_IN" PUT "/api/articles/$ID/title" "$(body TITLE)"
call "$DROP_IN" PUT "/api/articles/$ID/description" "$(body DESCRIPTION)"
call "$DROP_IN" PUT "/api/articles/$ID/permission" '"Public"'
call "$DROP_IN" PUT "/api/articles/$ID/draft-content" "$(body DRAFT)"
call "$DROP_IN" PUT "/api/articles/$ID/flags" "$(body FLAGS)"
image "$DROP_IN" "$ID"
call "$DROP_IN" POST "/api/articles/$ID/publish"
call "$DROP_IN" POST "/api/articles/$ID/publish" "$(body PUBLISH_WITH_CONTENT)"
call "$DROP_IN" PUT "/api/articles/$ID/status" "$(body STATUS_SHOW)"
call "$DROP_IN" PUT "/api/articles/$ID/published-date" "$(body PUBLISHED_DATE)"
call "$DROP_IN" PUT "/api/articles/$ID/expires-date" "$(body PUBLISHED_DATE)"

echo "== bin/seomatch"
php "$ROOT/bin/seomatch" key | grep -Eq '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$' || fail "seomatch key"
php "$ROOT/bin/seomatch" help | grep -q 'seomatch key' || fail "seomatch help"
if php "$ROOT/bin/seomatch" nonsense 2>/dev/null; then fail "seomatch accepted an unknown command"; fi
echo "ok  bin/seomatch"

echo "All end-to-end checks passed."
