#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST="${ROOT}/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "${STAGE}"' EXIT

mkdir -p "${DIST}" "${STAGE}/quietpulse-analytics"

rsync -a \
  --exclude='.git/' \
  --exclude='.gitignore' \
  --exclude='README.md' \
  --exclude='CHANGELOG.md' \
  --exclude='SECURITY.md' \
  --exclude='DESIGN.md' \
  --exclude='AGENTS.md' \
  --exclude='wordpress-org-assets/' \
  --exclude='scripts/' \
  --exclude='dist/' \
  "${ROOT}/" "${STAGE}/quietpulse-analytics/"

ZIP_PATH="${DIST}/quietpulse-analytics.zip"
rm -f "${ZIP_PATH}"

python3 - "${STAGE}" "${ZIP_PATH}" <<'PY'
import pathlib, sys, zipfile

stage = pathlib.Path(sys.argv[1])
out_zip = pathlib.Path(sys.argv[2])
pkg = stage / "quietpulse-analytics"

with zipfile.ZipFile(out_zip, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
    for path in sorted(pkg.rglob("*")):
        if path.is_file():
            zf.write(path, path.relative_to(stage).as_posix())

print(f"Built {out_zip} ({out_zip.stat().st_size:,} bytes)")
with zipfile.ZipFile(out_zip, "r") as zf:
    names = zf.namelist()
    print(f"Files: {len(names)}")
    for n in names[:5]:
        print("  ", n)
    print("   ...")
    for n in names[-3:]:
        print("  ", n)
PY
