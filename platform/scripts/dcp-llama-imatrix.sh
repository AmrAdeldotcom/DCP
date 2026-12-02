#!/usr/bin/env bash
set -euo pipefail
MODEL="${1:?Usage: dcp-llama-imatrix.sh <model.gguf> <calibration.txt> [output.imatrix]}"
CORPUS="${2:?Calibration text corpus is required}"
[ -f "$MODEL" ] && [ -f "$CORPUS" ] || { echo "Model or calibration corpus file not found." >&2; exit 2; }
MODEL_DIR="${DCP_MODELS_DIR:?DCP terminal environment is missing DCP_MODELS_DIR}"
OUT="${3:-$MODEL_DIR/cache/imatrix/$(basename "${MODEL%.gguf}").imatrix}"
mkdir -p "$(dirname "$OUT")"
llama-imatrix -m "$MODEL" -f "$CORPUS" -o "$OUT" -t "${DCP_LLAMA_THREADS:-4}"
printf 'Importance matrix: %s\n' "$OUT"
