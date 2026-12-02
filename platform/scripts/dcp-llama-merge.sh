#!/usr/bin/env bash
set -euo pipefail
FIRST="${1:?Usage: dcp-llama-merge.sh <first-split-file.gguf> [output.gguf]}"
[ -f "$FIRST" ] || { echo "First GGUF split file not found: $FIRST" >&2; exit 2; }
MODEL_DIR="${DCP_MODELS_DIR:?DCP terminal environment is missing DCP_MODELS_DIR}"
OUT="${2:-$MODEL_DIR/converted/$(basename "${FIRST%-00001-of-*}")-merged.gguf}"
mkdir -p "$(dirname "$OUT")"
llama-gguf-split --merge "$FIRST" "$OUT"
printf 'Merged GGUF: %s\n' "$OUT"
