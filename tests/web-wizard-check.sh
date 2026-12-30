#!/usr/bin/env bash
# End-to-end check of the web installer wizard using PHP's built-in server.
# Usage: tests/web-wizard-check.sh [port]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${1:-8099}"
BASE="http://127.0.0.1:${PORT}"
WORK="$(mktemp -d)"
SRV=""
cleanup() { [ -n "$SRV" ] && kill "$SRV" 2>/dev/null || true; rm -rf "$WORK"; }
trap cleanup EXIT

cp -a "$ROOT/." "$WORK/"
rm -rf "$WORK/.git"
cd "$WORK"

php -S 127.0.0.1:"$PORT" -t . >/dev/null 2>&1 &
SRV=$!

for _ in $(seq 1 40); do
  if curl -fsS -o /dev/null "$BASE/install.php" 2>/dev/null; then break; fi
  sleep 0.25
done

JAR="$WORK/cookies.txt"
rm -f "$JAR"

# ---- Step 1 page ----
HTML="$(curl -fsS -c "$JAR" "$BASE/install.php")"
echo "$HTML" | grep -q "نصب سامانه مدیریت کلینیک دامپزشکی" || { echo "step1 page missing title"; exit 1; }
TOKEN="$(echo "$HTML" | grep -o 'name="_token" value="[^"]*"' | head -n1 | sed 's/.*value="//;s/"$//')"
[ -n "$TOKEN" ] || { echo "csrf token not found on step1"; exit 1; }

# ---- Step 1 POST (SQLite) -> redirect to step 2 ----
CODE="$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" \
  -d "step=1&_token=${TOKEN}&driver=sqlite" "$BASE/install.php")"
[ "$CODE" = "302" ] || { echo "step1 POST expected 302, got $CODE"; exit 1; }

# ---- Step 2 page ----
HTML2="$(curl -fsS -b "$JAR" -c "$JAR" "$BASE/install.php?step=2")"
echo "$HTML2" | grep -q "حساب مدیر کلینیک" || { echo "step2 page missing admin section"; exit 1; }
TOKEN2="$(echo "$HTML2" | grep -o 'name="_token" value="[^"]*"' | head -n1 | sed 's/.*value="//;s/"$//')"
[ -n "$TOKEN2" ] || { echo "csrf token not found on step2"; exit 1; }

# ---- Step 2 POST (run install) ----
curl -fsS -b "$JAR" -c "$JAR" \
  -d "step=2&_token=${TOKEN2}&clinic_name=کلینیک وب&admin_name=مدیر وب&admin_mobile=09123456789&admin_password=WebPass1234" \
  "$BASE/install.php" -o "$WORK/done.html"
grep -q "نصب با موفقیت انجام شد" "$WORK/done.html" || { echo "install did not succeed"; exit 1; }
[ -f "$WORK/install.lock" ] || { echo "install.lock missing"; exit 1; }
[ -f "$WORK/app/config.local.php" ] || { echo "config missing"; exit 1; }

php tests/check-installed.php

# ---- Locked page after install ----
grep -q "سامانه قبلاً نصب شده است" <(curl -fsS "$BASE/install.php") || { echo "locked page missing"; exit 1; }

echo "web wizard OK"
