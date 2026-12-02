#!/usr/bin/env bash
set -euo pipefail
INPUT="${1:?Usage: dcp-llama-split.sh <model.gguf> [max-size, e.g. 4G]}"
SIZE="${2:-4G}"
[ -f "$INPUT" ] || { echo "Input GGUF not found: $INPUT" >&2; exit 2; }
MODEL_DIR="${DCP_MODELS_DIR:?DCP terminal environment is missing DCP_MODELS_DIR}"
OUT="$MODEL_DIR/staging/$(basename "${INPUT%.gguf}")-split.gguf"
mkdir -p "$(dirname "$OUT")"
llama-gguf-split --split --split-max-size "$SIZE" "$INPUT" "$OUT"
printf 'Split GGUF parts written with prefix: %s\n' "$OUT"
