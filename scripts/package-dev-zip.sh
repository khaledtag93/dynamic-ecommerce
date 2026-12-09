#!/usr/bin/env bash
set -euo pipefail
ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
OUTPUT_NAME="${1:-Flowra-dev.zip}"
[[ "$OUTPUT_NAME" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*\.zip$ ]] || { echo "Use a simple .zip filename." >&2; exit 1; }
OUTPUT="$ROOT_DIR/$OUTPUT_NAME"
[[ ! -e "$OUTPUT" && ! -L "$OUTPUT" ]] || { echo "Output already exists; choose a new filename." >&2; exit 1; }
SHA="$(git -C "$ROOT_DIR" rev-parse --verify 'HEAD^{commit}')"
TMP="$(mktemp "$ROOT_DIR/.flowra-source.XXXXXXXX")"
trap 'rm -f -- "$TMP"' EXIT
git -C "$ROOT_DIR" archive --format=zip --prefix=Flowra/ --output="$TMP" "$SHA"
# A hard link publishes the complete archive without overwriting an existing file.
ln -- "$TMP" "$OUTPUT"
echo "Created committed source archive: $OUTPUT ($SHA)"
echo "Uncommitted and untracked files are excluded. Not a licensed commercial release."
