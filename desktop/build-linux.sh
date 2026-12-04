#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT_DIR="$SCRIPT_DIR/build/bin"
mkdir -p "$OUT_DIR"

docker buildx build \
  --file "$SCRIPT_DIR/Dockerfile.linux" \
  --target export \
  --output "type=local,dest=$OUT_DIR" \
  "$SCRIPT_DIR"

echo "Linux binary built at: $OUT_DIR/CrewDevTaskManager-linux-amd64"
