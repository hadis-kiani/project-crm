#!/usr/bin/env bash
# Start the local PHP server for the web installation wizard.
# SQLite is used for local development; production continues to use the cPanel wizard.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "PHP CLI was not found. Install PHP 8.1+ and try again." >&2
  echo "Debian/Ubuntu: sudo apt-get install php-cli php-sqlite3 php-mbstring" >&2
  exit 1
fi

if ! "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; then
  echo "PHP 8.1 or newer is required (found $($PHP_BIN -r 'echo PHP_VERSION;'))." >&2
  exit 1
fi

missing=()
for extension in pdo pdo_sqlite; do
  if ! "$PHP_BIN" -r "exit(extension_loaded('$extension') ? 0 : 1);"; then
    missing+=("$extension")
  fi
done
if ((${#missing[@]})); then
  echo "Missing required PHP extension(s): ${missing[*]}" >&2
  echo "Debian/Ubuntu: sudo apt-get install php-sqlite3 php-mbstring" >&2
  exit 1
fi

if [[ -f "$ROOT/app/config.local.php" ]]; then
  target='/login'
  echo "An existing local installation was detected."
else
  target='/install.php'
  echo "The web installation wizard will be available at $target"
  echo "Choose SQLite for local development and complete the admin account form."
fi

echo "Starting PHP development server on http://$HOST:$PORT$target"
echo "Press Ctrl+C to stop."
exec "$PHP_BIN" -S "$HOST:$PORT" -t "$ROOT" "$ROOT/scripts/dev-router.php"
