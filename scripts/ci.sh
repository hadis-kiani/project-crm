#!/usr/bin/env bash
# Local equivalent of .github/workflows/ci.yml.
# Usage: bash scripts/ci.sh [output.zip]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CALLER_DIR="$PWD"
PHP_BIN="${PHP_BIN:-php}"
export PHP_BIN
OUT="${1:-$ROOT/vet-crm-cpanel.zip}"
cd "$ROOT"

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "PHP CLI was not found; install PHP 8.1+ first." >&2
  exit 1
fi
if ! "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; then
  echo "PHP 8.1 or newer is required." >&2
  exit 1
fi
if ! "$PHP_BIN" -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);'; then
  echo "The pdo_sqlite extension is required for tests and the installer smoke test." >&2
  exit 1
fi
if ! command -v curl >/dev/null 2>&1; then
  echo "curl is required for the installer smoke test." >&2
  exit 1
fi

printf '\n==> PHP syntax check\n'
count=0
while IFS= read -r -d '' file; do
  "$PHP_BIN" -l "$file" >/dev/null
  count=$((count + 1))
done < <(find . -path './.git' -prune -o -path './vendor' -prune -o -path './node_modules' -prune -o -name '*.php' -print0)
printf 'Linted %d PHP files.\n' "$count"

printf '\n==> Automated tests\n'
"$PHP_BIN" tests/run.php

printf '\n==> Installer smoke test\n'
bash tests/installer-smoke.sh

printf '\n==> cPanel package\n'
# package-cpanel.sh expects an absolute output path when called from another directory.
if [[ "$OUT" != /* ]]; then
  OUT="$CALLER_DIR/$OUT"
fi
bash scripts/package-cpanel.sh "$OUT"
[[ -s "$OUT" ]]
printf '\nCI checks passed. Package: %s\n' "$OUT"
