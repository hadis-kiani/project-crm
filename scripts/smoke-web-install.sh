#!/usr/bin/env bash
# End-to-end smoke test for the installer.
#
#   1) Web wizard (install.php) driven through PHP's built-in server with curl:
#      env -> database (test + next) -> clinic -> review -> install -> done,
#      then verifies the locked page and that the installed app serves /login.
#   2) CLI installer (scripts/install-cli.php) on a second clean copy, including
#      its refusal when install.lock already exists.
#
# Used by CI (.github/workflows/ci.yml). Can be run locally:
#   scripts/smoke-web-install.sh [php-binary]
#
# Requirements: php (built-in server), curl, tar, mktemp.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${1:-${PHP_BIN:-php}}"
PORT="${PORT:-$((20000 + RANDOM % 20000))}"
WORK="$(mktemp -d)"
SITE="$WORK/site"
SITE_CLI="$WORK/site-cli"
COOKIE="$WORK/cookies.txt"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -rf "$WORK"
}
trap cleanup EXIT

PASS=0
FAIL=0
pass() { PASS=$((PASS + 1)); echo "PASS  $1"; }
fail() { FAIL=$((FAIL + 1)); echo "FAIL  $1"; }

assert_has() { # assert_has <file> <needle> <name>
  if grep -qF -- "$2" "$1"; then pass "$3"; else fail "$3 (missing: $2)"; fi
}
assert_not_has() { # assert_not_has <file> <needle> <name>
  if grep -qF -- "$2" "$1"; then fail "$3 (unexpected: $2)"; else pass "$3"; fi
}
assert_status() { # assert_status <expected> <actual> <name>
  if [ "$1" = "$2" ]; then pass "$3"; else fail "$3 (expected HTTP $1, got $2)"; fi
}

# ---------------------------------------------------------------------------
# Fresh copies of the project (like a cPanel ZIP extraction)
# ---------------------------------------------------------------------------
mkdir -p "$SITE" "$SITE_CLI"
tar -C "$ROOT" --exclude=.git --exclude=.arena -cf - . | tar -C "$SITE" -xf -
cp -a "$SITE/." "$SITE_CLI/"

# Tiny router that mirrors the Apache .htaccess rewrite rules for `php -S`
cat > "$SITE/router.php" <<'PHP'
<?php
// Smoke-test router: serve existing files, send everything else to index.php.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
require __DIR__ . '/index.php';
PHP

# ---------------------------------------------------------------------------
# Start the built-in server
# ---------------------------------------------------------------------------
start_server() {
  PHP_CLI_SERVER_WORKERS=2 "$PHP_BIN" -S "127.0.0.1:$PORT" -t "$SITE" "$SITE/router.php" >"$WORK/server.log" 2>&1 &
  SERVER_PID=$!
  for _ in $(seq 1 50); do
    if curl -sS -o /dev/null "http://127.0.0.1:$PORT/install.php" 2>/dev/null; then return 0; fi
    sleep 0.2
  done
  return 1
}

if ! start_server; then
  echo "FAIL  PHP built-in server did not start (port $PORT)"
  cat "$WORK/server.log" || true
  exit 1
fi
pass "PHP built-in server started on 127.0.0.1:$PORT"

BASE="http://127.0.0.1:$PORT"

post_form() { # post_form <outfile> <key=value>...
  local out="$1"
  shift
  local args=()
  for pair in "$@"; do args+=("--data-urlencode" "$pair"); done
  curl -sS -c "$COOKIE" -b "$COOKIE" -o "$out" "${args[@]}" "$BASE/install.php"
}

# ---------------------------------------------------------------------------
# 1) Web wizard
# ---------------------------------------------------------------------------
curl -sS -c "$COOKIE" -b "$COOKIE" -o "$WORK/env.html" "$BASE/install.php"
assert_has "$WORK/env.html" 'data-step="env"' "GET /install.php renders the env step"
assert_has "$WORK/env.html" 'data-check="php_version"' "env step lists the PHP version check"
assert_has "$WORK/env.html" 'name="_token"' "CSRF token present in the env form"

TOKEN="$(grep -o 'name="_token" value="[^"]*"' "$WORK/env.html" | head -n1 | sed 's/.*value="//; s/"$//')"
if [ -n "$TOKEN" ]; then pass "CSRF token extracted"; else fail "CSRF token missing"; fi

# Wrong CSRF token must be rejected (and must not advance)
post_form "$WORK/bad-token.html" "step=env" "action=next" "_token=deadbeef"
assert_has "$WORK/bad-token.html" 'data-step="env"' "invalid CSRF token stays on the env step"
assert_has "$WORK/bad-token.html" 'alert-error' "invalid CSRF token shows an error"

# env -> database
post_form "$WORK/step-db.html" "step=env" "action=next" "_token=$TOKEN"
assert_has "$WORK/step-db.html" 'data-step="database"' "env step advances to the database step"
assert_has "$WORK/step-db.html" 'name="driver"' "database step renders the driver selector"

# database: test connection (SQLite, no external DB needed)
post_form "$WORK/step-db-test.html" "step=database" "action=test" "_token=$TOKEN" "driver=sqlite" "db_path=storage/database.sqlite"
assert_has "$WORK/step-db-test.html" 'data-banner="ok"' "database step: SQLite connection test succeeds"

# database -> clinic
post_form "$WORK/step-clinic.html" "step=database" "action=next" "_token=$TOKEN" "driver=sqlite"
assert_has "$WORK/step-clinic.html" 'data-step="clinic"' "database step advances to the clinic step"

# clinic -> review
post_form "$WORK/step-review.html" \
  "step=clinic" "action=next" "_token=$TOKEN" \
  "clinic_name=کلینیک تست" "admin_name=مدیر تست" "admin_mobile=09123456789" \
  "admin_password=SmokePass123!" "admin_password_confirm=SmokePass123!"
assert_has "$WORK/step-review.html" 'data-step="review"' "clinic step advances to the review step"
assert_has "$WORK/step-review.html" 'نصب و راه‌اندازی' "review step shows the install button"
assert_not_has "$WORK/step-review.html" 'SmokePass123!' "password is never rendered on the review page"

# review -> install -> done
post_form "$WORK/done.html" "step=review" "action=install" "_token=$TOKEN"
assert_has "$WORK/done.html" 'data-step="done"' "review step installs and renders the done page"
assert_has "$WORK/done.html" 'data-cron-token' "done page shows the cron token"
if grep -q 'data-cron-token>[a-f0-9]\{32\}<' "$WORK/done.html"; then
  pass "cron token is 32 hex chars"
else
  fail "cron token is not 32 hex chars"
fi

if [ -f "$SITE/app/config.local.php" ]; then pass "wizard wrote app/config.local.php"; else fail "app/config.local.php missing"; fi
if [ -f "$SITE/install.lock" ]; then pass "wizard wrote install.lock"; else fail "install.lock missing"; fi
if [ -f "$SITE/storage/database.sqlite" ]; then pass "wizard created storage/database.sqlite"; else fail "sqlite database missing"; fi

# Fresh session sees the locked page; the installing session still sees the done page
curl -sS -o "$WORK/locked.html" "$BASE/install.php"
assert_has "$WORK/locked.html" 'data-step="locked"' "fresh visit after install shows the locked page"
curl -sS -c "$COOKIE" -b "$COOKIE" -o "$WORK/done-again.html" "$BASE/install.php"
assert_has "$WORK/done-again.html" 'data-step="done"' "installing session refresh shows the done page"

# Installed app: /login renders with the installed clinic name, / redirects to it
STATUS="$(curl -sS -o "$WORK/login.html" -w '%{http_code}' "$BASE/login")"
assert_status 200 "$STATUS" "GET /login returns 200 after install"
assert_has "$WORK/login.html" 'name="mobile"' "login page renders the login form"
assert_has "$WORK/login.html" 'کلینیک تست' "login page uses the installed clinic name"
STATUS="$(curl -sS -o /dev/null -w '%{http_code}' "$BASE/")"
assert_status 302 "$STATUS" "GET / redirects to /login"

# ---------------------------------------------------------------------------
# 2) CLI installer on a second clean copy
# ---------------------------------------------------------------------------
"$PHP_BIN" "$ROOT/scripts/install-cli.php" --root="$SITE_CLI" --json \
  --clinic="کلینیک CLI" --admin-name="مدیر CLI" --admin-mobile=09120000002 --admin-password="CliPass12345" \
  > "$WORK/cli.json" 2> "$WORK/cli.err" || true
assert_has "$WORK/cli.json" '"ok":true' "CLI installer reports ok:true"
assert_has "$WORK/cli.json" '"driver":"sqlite"' "CLI installer uses the sqlite driver"
if [ -f "$SITE_CLI/app/config.local.php" ] && [ -f "$SITE_CLI/install.lock" ]; then
  pass "CLI installer wrote config.local.php + install.lock"
else
  fail "CLI installer did not write config/lock"
fi

# Second run without --force must fail (exit 2) and must not overwrite the config
if "$PHP_BIN" "$ROOT/scripts/install-cli.php" --root="$SITE_CLI" \
     --admin-name="دیگر" --admin-mobile=09120000003 --admin-password="AnotherPass123" >/dev/null 2>&1; then
  fail "CLI installer should refuse when install.lock exists"
else
  pass "CLI installer refuses when install.lock exists"
fi

# Missing required options must fail with exit 1
if "$PHP_BIN" "$ROOT/scripts/install-cli.php" --admin-name="فقط نام" >/dev/null 2>&1; then
  fail "CLI installer should require admin options"
else
  pass "CLI installer requires admin options"
fi

# ---------------------------------------------------------------------------
# Summary
# ---------------------------------------------------------------------------
echo
echo "$PASS passed, $FAIL failed"
if [ "$FAIL" -gt 0 ]; then
  echo "--- server log (tail) ---"
  tail -n 20 "$WORK/server.log" || true
  exit 1
fi
exit 0