#!/usr/bin/env bash
# Build a clean cPanel deployment ZIP (no docs/tests/git/secrets).
# Usage: scripts/package-cpanel.sh [output.zip]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/vet-crm-cpanel.zip}"
# Resolve to an absolute path now: the zip step below cd's into $STAGE, so a
# relative output path would land inside the temp staging dir and be deleted.
case "$OUT" in
  /*) ;;
  *) OUT="$PWD/${OUT#./}" ;;
esac
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# Deployable files only (see docs/00-architecture.md folder layout)
for item in index.php install.php cron.php .htaccess app assets database uploads storage cron; do
  cp -a "$ROOT/$item" "$STAGE/$item"
done
# Never ship local secrets/artifacts
rm -f "$STAGE/app/config.local.php" "$STAGE/install.lock" "$STAGE/storage/cron.lock"
find "$STAGE/storage" -name '*.sqlite*' -delete 2>/dev/null || true
find "$STAGE/storage/sessions" -type f -delete 2>/dev/null || true
find "$STAGE/storage/backups" -type f ! -name '.gitkeep' -delete 2>/dev/null || true
find "$STAGE/uploads/animals" -type f ! -name '.gitkeep' -delete 2>/dev/null || true

rm -f "$OUT"
if command -v zip >/dev/null 2>&1; then
  (cd "$STAGE" && zip -qr "$OUT" .)
else
  python3 - "$STAGE" "$OUT" <<'PY'
import os, sys, zipfile
stage, out = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for base, _dirs, files in os.walk(stage):
        for f in files:
            full = os.path.join(base, f)
            z.write(full, os.path.relpath(full, stage))
PY
fi
echo "Created: $OUT ($(du -h "$OUT" | cut -f1))"
echo "Upload in cPanel File Manager -> public_html -> Extract, then open /install.php"
