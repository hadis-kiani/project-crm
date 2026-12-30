#!/usr/bin/env bash
# End-to-end smoke test for the web installer and local application routes.
# Runs against a disposable copy; never writes config, lock, or DB in the repository.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
TMP="$(mktemp -d)"
STAGE="$TMP/app"
SERVER_PID=''

cleanup() {
  if [[ -n "$SERVER_PID" ]]; then
    kill "$SERVER_PID" >/dev/null 2>&1 || true
    wait "$SERVER_PID" >/dev/null 2>&1 || true
  fi
  rm -rf "$TMP"
}
trap cleanup EXIT INT TERM

for command_name in "$PHP_BIN" curl; do
  if ! command -v "$command_name" >/dev/null 2>&1; then
    echo "Required command not found: $command_name" >&2
    exit 1
  fi
done

mkdir -p "$STAGE/scripts"
for item in index.php install.php app assets database uploads storage; do
  cp -a "$ROOT/$item" "$STAGE/$item"
done
cp "$ROOT/scripts/dev-router.php" "$STAGE/scripts/dev-router.php"

# A smoke test must always start from a clean installation, even on a dev machine.
rm -f "$STAGE/app/config.local.php" "$STAGE/install.lock"
find "$STAGE/storage" -name '*.sqlite*' -delete 2>/dev/null || true
find "$STAGE/storage/sessions" -type f -delete 2>/dev/null || true
find "$STAGE/storage/backups" -type f ! -name '.gitkeep' -delete 2>/dev/null || true
find "$STAGE/uploads/animals" -type f ! -name '.gitkeep' -delete 2>/dev/null || true

PORT="$("$PHP_BIN" -r '
  $server = stream_socket_server("tcp://127.0.0.1:0", $errno, $error);
  if ($server === false) { fwrite(STDERR, $error); exit(1); }
  $name = stream_socket_get_name($server, false);
  echo substr(strrchr($name, ":"), 1);
')"
BASE_URL="http://127.0.0.1:$PORT"
"$PHP_BIN" -S "127.0.0.1:$PORT" -t "$STAGE" "$STAGE/scripts/dev-router.php" >"$TMP/server.log" 2>&1 &
SERVER_PID=$!

ready=0
for _attempt in {1..50}; do
  if curl -fsS "$BASE_URL/install.php" >"$TMP/install-get.html" 2>/dev/null; then
    ready=1
    break
  fi
  if ! kill -0 "$SERVER_PID" >/dev/null 2>&1; then
    break
  fi
  sleep 0.1
done
if [[ "$ready" -ne 1 ]]; then
  cat "$TMP/server.log" >&2
  echo "Installer did not start" >&2
  exit 1
fi

grep -q 'name="driver"' "$TMP/install-get.html"

curl -fsS -X POST "$BASE_URL/install.php" \
  --data-urlencode 'driver=sqlite' \
  --data-urlencode 'clinic_name=CI Test Clinic' \
  --data-urlencode 'admin_name=CI Admin' \
  --data-urlencode 'admin_mobile=09123456789' \
  --data-urlencode 'admin_password=test-password-123' \
  >"$TMP/install-post.html"

grep -q 'نصب با موفقیت انجام شد' "$TMP/install-post.html"
[[ -f "$STAGE/install.lock" ]]
[[ -f "$STAGE/app/config.local.php" ]]
[[ -f "$STAGE/storage/database.sqlite" ]]

"$PHP_BIN" -r '
  $config = require $argv[1];
  if (($config["db"]["driver"] ?? "") !== "sqlite") { exit(1); }
  $pdo = new PDO("sqlite:" . $argv[2]);
  $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE mobile = ?");
  $stmt->execute(["09123456789"]);
  $hash = $stmt->fetchColumn();
  if (!is_string($hash) || !password_verify("test-password-123", $hash)) { exit(1); }
  $settings = (int)$pdo->query("SELECT COUNT(*) FROM settings")->fetchColumn();
  if ($settings < 10) { exit(1); }
' "$STAGE/app/config.local.php" "$STAGE/storage/database.sqlite"

curl -fsS "$BASE_URL/install.php" >"$TMP/install-locked.html"
grep -q 'سامانه قبلاً نصب شده است' "$TMP/install-locked.html"
curl -fsS "$BASE_URL/login" >"$TMP/login.html"
grep -q 'name="mobile"' "$TMP/login.html"

# The development router must not expose files that .htaccess protects in cPanel.
status="$(curl -sS -o /dev/null -w '%{http_code}' "$BASE_URL/app/config.local.php")"
[[ "$status" == '404' ]]

echo "PASS  web installer, SQLite schema/admin, lock, login route, and sensitive-file guard"
