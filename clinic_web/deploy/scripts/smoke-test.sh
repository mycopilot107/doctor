#!/usr/bin/env bash
#
# Production smoke test: HTTPS/TLS, security headers, health, legal pages,
# API auth behaviour, error pages, private paths and the Razorpay webhook.
# Read-only: it creates no data (the signed webhook uses an event the app
# ignores). Run after every deploy, from the server or any machine.
#
#   deploy/scripts/smoke-test.sh --url https://clinic.example.com \
#       [--health-token TOKEN] [--webhook-secret SECRET]
#
# Optional end-to-end API login (use a dedicated low-privilege test account):
#   SMOKE_LOGIN=qa@example.com SMOKE_PASSWORD=... deploy/scripts/smoke-test.sh --url ...
#
set -uo pipefail

URL=""
HEALTH_TOKEN="${HEALTH_TOKEN:-}"
WEBHOOK_SECRET="${RAZORPAY_WEBHOOK_SECRET:-}"
MIN_CERT_DAYS=14

while [[ $# -gt 0 ]]; do
    case "$1" in
        --url) URL="${2%/}"; shift 2 ;;
        --health-token) HEALTH_TOKEN="$2"; shift 2 ;;
        --webhook-secret) WEBHOOK_SECRET="$2"; shift 2 ;;
        --min-cert-days) MIN_CERT_DAYS="$2"; shift 2 ;;
        -h|--help) sed -n '2,14p' "$0"; exit 0 ;;
        *) echo "Unknown option: $1" >&2; exit 2 ;;
    esac
done

[[ "$URL" == https://* ]] || { echo "--url must be the https:// address of the site" >&2; exit 2; }
HOST="${URL#https://}"; HOST="${HOST%%/*}"

PASS=0; FAIL=0; WARN=0
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT

pass() { PASS=$((PASS + 1)); printf '  \033[32mPASS\033[0m %s\n' "$1"; }
fail() { FAIL=$((FAIL + 1)); printf '  \033[31mFAIL\033[0m %s\n' "$1"; }
warn() { WARN=$((WARN + 1)); printf '  \033[33mWARN\033[0m %s\n' "$1"; }

# req <method> <url> [curl args...] -> sets STATUS, body in $TMP/body, headers in $TMP/headers
req() {
    local method="$1" url="$2"; shift 2
    STATUS="$(curl -sS -o "$TMP/body" -D "$TMP/headers" -w '%{http_code}' --max-time 20 -X "$method" "$@" "$url" 2>"$TMP/err")" || STATUS="000"
}
expect_status() {
    # expect_status <label> <expected regex>
    if [[ "$STATUS" =~ ^($2)$ ]]; then pass "$1 ($STATUS)"; else fail "$1: expected $2, got $STATUS $(head -c 200 "$TMP/err")"; fi
}
header() { grep -i "^$1:" "$TMP/headers" | head -1 | cut -d' ' -f2- | tr -d '\r'; }

echo "Smoke testing $URL"

echo "HTTPS"
req GET "http://$HOST/login"
if [[ "$STATUS" == "301" && "$(header location)" == https://* ]]; then pass "HTTP redirects to HTTPS"; else fail "HTTP should 301 to https (got $STATUS)"; fi

req GET "$URL/up"
expect_status "Valid certificate and /up" "200"

expiry="$(echo | openssl s_client -servername "$HOST" -connect "$HOST:443" 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)"
if [[ -n "$expiry" ]]; then
    days=$(( ( $(date -d "$expiry" +%s) - $(date +%s) ) / 86400 ))
    if (( days >= MIN_CERT_DAYS )); then pass "Certificate valid for $days more days"; else fail "Certificate expires in $days days (renewal broken?)"; fi
else
    fail "Could not read the TLS certificate"
fi

if curl -sS -o /dev/null --max-time 10 --tls-max 1.1 "$URL/up" 2>/dev/null; then fail "TLS 1.0/1.1 accepted"; else pass "TLS 1.0/1.1 rejected"; fi

echo "Security headers"
req GET "$URL/login"
expect_status "Login page" "200"
[[ "$(header strict-transport-security)" == *max-age=* ]] && pass "HSTS" || fail "Strict-Transport-Security missing"
[[ "$(header x-content-type-options)" == nosniff ]] && pass "X-Content-Type-Options" || fail "X-Content-Type-Options missing"
[[ -n "$(header x-frame-options)" ]] && pass "X-Frame-Options" || fail "X-Frame-Options missing"
[[ -z "$(header x-powered-by)" ]] && pass "No X-Powered-By" || fail "X-Powered-By leaks the PHP version"
grep -qi '^set-cookie:.*secure' "$TMP/headers" && pass "Session cookie is Secure" || fail "Session cookie lacks the Secure flag (SESSION_SECURE_COOKIE)"

echo "Health"
if [[ -n "$HEALTH_TOKEN" ]]; then
    req GET "$URL/api/health" -H "X-Health-Token: $HEALTH_TOKEN" -H 'Accept: application/json'
    expect_status "/api/health" "200"
    [[ "$STATUS" == "200" ]] || sed 's/},/},\n/g' "$TMP/body" | grep -E '"(fail|warn)"' | sed 's/^/       /'
else
    warn "/api/health skipped (pass --health-token)"
fi
req GET "$URL/api/health"
expect_status "/api/health hidden without token" "404"

echo "Legal pages"
for page in privacy-policy terms data-retention; do
    req GET "$URL/$page"
    expect_status "/$page" "200"
    if grep -q '\[Registered office address\]\|\[Grievance Officer name\]\|\[City\]' "$TMP/body"; then
        fail "/$page still shows placeholders: set the LEGAL_* values in .env"
    fi
done

echo "API"
req POST "$URL/api/v1/auth/login" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    --data '{"login":"smoke-test@invalid.example","password":"wrong-password-1"}'
expect_status "Wrong credentials rejected" "422"

req GET "$URL/api/v1/auth/me" -H 'Accept: application/json'
expect_status "Unauthenticated API call" "401"

req GET "$URL/api/v1/patients" -H 'Accept: application/json' -H 'Authorization: Bearer 1|invalid'
expect_status "Invalid token" "401"

if [[ -n "${SMOKE_LOGIN:-}" && -n "${SMOKE_PASSWORD:-}" ]]; then
    payload="$(printf '{"login":"%s","password":"%s","device_name":"smoke-test"}' "$SMOKE_LOGIN" "$SMOKE_PASSWORD")"
    req POST "$URL/api/v1/auth/login" -H 'Accept: application/json' -H 'Content-Type: application/json' --data "$payload"
    expect_status "Test account login" "200"
    token="$(sed -n 's/.*"token":"\([^"]*\)".*/\1/p' "$TMP/body")"
    if [[ -n "$token" ]]; then
        req GET "$URL/api/v1/auth/me" -H 'Accept: application/json' -H "Authorization: Bearer $token"
        expect_status "Authenticated /auth/me" "200"
        req GET "$URL/api/v1/dashboard/summary" -H 'Accept: application/json' -H "Authorization: Bearer $token"
        expect_status "Dashboard API" "200|403"
        req POST "$URL/api/v1/auth/logout" -H 'Accept: application/json' -H "Authorization: Bearer $token"
        expect_status "Logout revokes token" "200|204"
        req GET "$URL/api/v1/auth/me" -H 'Accept: application/json' -H "Authorization: Bearer $token"
        expect_status "Revoked token rejected" "401"
    fi
else
    warn "End-to-end login skipped (set SMOKE_LOGIN and SMOKE_PASSWORD)"
fi

echo "Errors and private paths"
req GET "$URL/smoke-test-missing-page-$RANDOM"
expect_status "Unknown page" "404"
if grep -qiE 'whoops|stack trace|vendor/laravel|APP_KEY|Illuminate\\' "$TMP/body"; then fail "Error page leaks debug output (APP_DEBUG must be false)"; else pass "No debug output on errors"; fi

req GET "$URL/api/v1/smoke-test-missing" -H 'Accept: application/json'
if grep -q '"trace"\|"exception"' "$TMP/body"; then fail "API errors include stack traces"; else pass "API errors hide stack traces"; fi

for path in /.env /.git/config /composer.json /artisan /storage/logs/laravel.log /index.php.bak /phpinfo.php /storage/app/private; do
    req GET "$URL$path"
    expect_status "Blocked $path" "403|404"
done

echo "Razorpay webhook"
req POST "$URL/webhooks/razorpay" -H 'Content-Type: application/json' -H 'X-Razorpay-Signature: invalid' --data '{"event":"payment.captured"}'
expect_status "Invalid signature rejected" "400"

if [[ -n "$WEBHOOK_SECRET" ]]; then
    body='{"event":"smoke.test","payload":{}}'
    signature="$(printf '%s' "$body" | openssl dgst -sha256 -hmac "$WEBHOOK_SECRET" | sed 's/^.* //')"
    req POST "$URL/webhooks/razorpay" -H 'Content-Type: application/json' -H "X-Razorpay-Signature: $signature" --data "$body"
    expect_status "Correctly signed webhook accepted" "200"
else
    warn "Signed webhook skipped (pass --webhook-secret or RAZORPAY_WEBHOOK_SECRET)"
fi

echo
printf 'Result: %d passed, %d failed, %d warnings\n' "$PASS" "$FAIL" "$WARN"
[[ $FAIL -eq 0 ]]
