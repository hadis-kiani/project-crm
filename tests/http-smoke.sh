#!/usr/bin/env bash
# HTTP smoke test for the install wizard + login + cron endpoints.
#
# Copies the project to a temp dir (clean: no config.local.php / install.lock),
# starts PHP's built-in server with scripts/dev-router.php (emulates .htaccess),
# then walks the 4-step wizard with curl:
#   1) requirements -> 2) SQLite database -> 3) admin -> 4) done (lock written)
# and finally checks the locked wizard, admin login, dashboard and cron endpoint.
#
# Usage: bash tests/http-smoke.sh
#   PHP_BIN=/path/to/php bash tests/http-smoke.sh   (custom PHP binary, e.g. in sandboxes)
#   SMOKE_SRC=/path/to/extracted-zip bash tests/http-smoke.sh   (test a release artifact instead of the repo)
#   KEEP=1 bash tests/http-smoke.sh                  (keep temp dir + server log for debugging)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SRC="${SMOKE_SRC:-$ROOT}"
PHP_BIN="${PHP_BIN:-php}"
command -v "$PHP_BIN" >/dev/null 2>&1 || { echo "SKIP: php binary '$PHP_BIN' not found"; exit 0; }
command -v curl >/dev/null 2>&1 || { echo "SKIP: curl not found"; exit 0; }

WORK="$(mktemp -d "${TMPDIR:-/tmp}/vet-crm-smoke.XXXXXX")"
PORT=$(( 18000 + (RANDOM % 4000) ))
BASE="http://127.0.0.1:$PORT"
JAR="$WORK/cookies.txt"
SERVER_PID=""
FAIL=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
  if [ -n "${KEEP:-}" ]; then
    echo "kept: $WORK (server log: $WORK/server.log)"
  else
    rm -rf "$WORK"
  fi
}
trap cleanup EXIT

pass() { echo "PASS  $1"; }
fail() { echo "FAIL  $1"; FAIL=1; }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

# --- fresh copy of the project (no local config, no lock, no sqlite files) ---
tar -cf - --exclude-vcs --exclude=.github --exclude=config.local.php --exclude=install.lock \
    --exclude='./storage/*.sqlite' --exclude='./storage/*.sqlite-*' --exclude='./storage/sessions' \
    --exclude='./storage/backups/*' --exclude='./uploads/animals/20*' --exclude='*.zip' -C "$SRC" . \
  | tar -xf - -C "$WORK"
mkdir -p "$WORK/storage/sessions" "$WORK/storage/backups"
rm -f "$WORK/app/config.local.php" "$WORK/install.lock"
# The release ZIP intentionally ships without scripts/; borrow the dev router from the repo.
if [ ! -f "$WORK/scripts/dev-router.php" ]; then
  mkdir -p "$WORK/scripts"
  cp "$ROOT/scripts/dev-router.php" "$WORK/scripts/dev-router.php"
fi
echo "Source: $SRC"

# --- start built-in server ---
"$PHP_BIN" -d session.save_path="$WORK/storage/sessions" -d display_errors=0 \
  -S "127.0.0.1:$PORT" -t "$WORK" "$WORK/scripts/dev-router.php" > "$WORK/server.log" 2>&1 &
SERVER_PID=$!

READY=0
for _ in $(seq 1 60); do
  CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "$BASE/install.php" || true)"
  if [ "$CODE" = "200" ]; then READY=1; break; fi
  sleep 0.25
done
if [ "$READY" != "1" ]; then
  echo "FAIL  server did not start on $BASE"
  cat "$WORK/server.log" 2>/dev/null || true
  exit 1
fi

token_from() { { grep -oE 'name="_token" value="[a-f0-9]{64}"' "$1" || true; } | head -1 | { grep -oE '[a-f0-9]{64}' || true; }; }

# --- Step 1: requirements ---
rm -f "$JAR"
curl -sS --max-time 15 -c "$JAR" -b "$JAR" "$BASE/install.php" -o "$WORK/s1.html"
TOKEN="$(token_from "$WORK/s1.html")"
check "wizard step 1 renders requirements"      '[ -n "$TOKEN" ] && grep -q "بررسی پیش‌نیازهای سرور" "$WORK/s1.html"'
check "wizard step 1 has no blocking requirement" '! grep -q "❌" "$WORK/s1.html"'

# --- Step 2: database (SQLite) ---
curl -sS --max-time 15 -c "$JAR" -b "$JAR" --data-urlencode "_token=$TOKEN" --data-urlencode "action=next_requirements" \
  "$BASE/install.php" -o "$WORK/s2.html"
check "wizard advances to database step" 'grep -q "اتصال به دیتابیس" "$WORK/s2.html"'

curl -sS --max-time 15 -c "$JAR" -b "$JAR" --data-urlencode "_token=$TOKEN" --data-urlencode "action=test_db" \
  --data-urlencode "driver=sqlite" "$BASE/install.php" -o "$WORK/s2b.html"
check "database connection test succeeds" 'grep -q "اتصال به دیتابیس موفق بود" "$WORK/s2b.html"'

curl -sS --max-time 15 -c "$JAR" -b "$JAR" --data-urlencode "_token=$TOKEN" --data-urlencode "action=next_database" \
  --data-urlencode "driver=sqlite" "$BASE/install.php" -o "$WORK/s3.html"
check "wizard advances to admin step" 'grep -q "حساب مدیر" "$WORK/s3.html"'

# --- Step 3: admin + install ---
curl -sS --max-time 20 -c "$JAR" -b "$JAR" --data-urlencode "_token=$TOKEN" --data-urlencode "action=install" \
  --data-urlencode "clinic_name=کلینیک آزمایشی" --data-urlencode "clinic_phone=02155555555" \
  --data-urlencode "admin_name=مدیر آزمایش" --data-urlencode "admin_mobile=09121234567" \
  --data-urlencode "admin_password=admin1234" --data-urlencode "admin_password_confirm=admin1234" \
  "$BASE/install.php" -o "$WORK/s4.html"
check "install completes"                     'grep -q "نصب با موفقیت انجام شد" "$WORK/s4.html"'
check "install.lock created"                  '[ -f "$WORK/install.lock" ]'
check "config.local.php written"              '[ -f "$WORK/app/config.local.php" ]'
check "sqlite database created"               '[ -f "$WORK/storage/database.sqlite" ]'
check "cron commands + token shown"           'grep -q "cron.php?token=" "$WORK/s4.html"'

# --- Locked wizard blocks a fresh visitor ---
rm -f "$WORK/jar2.txt"
curl -sS --max-time 15 -c "$WORK/jar2.txt" -b "$WORK/jar2.txt" "$BASE/install.php" -o "$WORK/locked.html"
check "locked wizard refuses fresh session" 'grep -q "قبلاً نصب شده است" "$WORK/locked.html"'
check "locked wizard shows no form"         '! grep -q "name=\"admin_password\"" "$WORK/locked.html"'

# --- Login with the created admin account ---
curl -sS --max-time 15 -c "$WORK/jar2.txt" -b "$WORK/jar2.txt" "$BASE/login" -o "$WORK/login.html"
LTOKEN="$(token_from "$WORK/login.html")"
check "login page renders" '[ -n "$LTOKEN" ] && grep -q "ورود" "$WORK/login.html"'

curl -sS --max-time 15 -c "$WORK/jar2.txt" -b "$WORK/jar2.txt" -D "$WORK/login.headers" \
  --data-urlencode "_token=$LTOKEN" --data-urlencode "mobile=09121234567" --data-urlencode "password=admin1234" \
  "$BASE/login" -o "$WORK/login-post.html"
check "admin login redirects to dashboard" 'grep -qiE "^HTTP/[0-9.]+ 302" "$WORK/login.headers" && grep -qi "^Location: /dashboard" "$WORK/login.headers"'

curl -sS --max-time 15 -c "$WORK/jar2.txt" -b "$WORK/jar2.txt" "$BASE/dashboard" -o "$WORK/dashboard.html"
check "dashboard shows clinic name after login" 'grep -q "کلینیک آزمایشی" "$WORK/dashboard.html" && grep -q "داشبورد" "$WORK/dashboard.html"'

# --- Cron web endpoint with the wizard-issued token ---
CRON_TOKEN="$({ grep -oE 'cron\.php\?token=[a-f0-9]{32}' "$WORK/s4.html" || true; } | head -1 | cut -d= -f2)"
check "cron token present in step 4" '[ -n "$CRON_TOKEN" ]'
CODE_BAD="$(curl -s -o "$WORK/cron-bad.txt" -w '%{http_code}' --max-time 15 "$BASE/cron.php?token=deadbeef&task=recheck" || true)"
check "cron rejects wrong token (403)" '[ "$CODE_BAD" = "403" ]'
CODE_OK="$(curl -s -o "$WORK/cron-ok.txt" -w '%{http_code}' --max-time 15 "$BASE/cron.php?token=$CRON_TOKEN&task=recheck" || true)"
check "cron accepts wizard token" '[ "$CODE_OK" = "200" ] && grep -q "recheck ok" "$WORK/cron-ok.txt"'

# --- Sensitive paths are denied (dev-router emulates .htaccess) ---
for p in /app/config.local.php /storage/database.sqlite /database/schema.mysql.sql /install.lock; do
  CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$BASE$p" || true)"
  check "denied by router: $p (403)" '[ "$CODE" = "403" ]'
done

if [ -n "$FAIL" ]; then
  echo
  echo "--- server log (tail) ---"
  tail -30 "$WORK/server.log" || true
  echo "FAILED"
  exit 1
fi
echo
echo "HTTP smoke test passed."
