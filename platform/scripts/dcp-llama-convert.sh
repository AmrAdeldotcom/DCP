#!/usr/bin/env bash
set -euo pipefail
PLATFORM_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PROJECT_ROOT="$(cd "$PLATFORM_ROOT/.." && pwd)"
LLAMA_SOURCE="$PROJECT_ROOT/llama.cpp"
RAW_DIR="${1:?Usage: dcp-llama-convert.sh <raw-model-directory> [output-name] [f16|bf16|f32]}"
NAME="${2:-$(basename "$RAW_DIR")}"; TYPE="${3:-f16}"
[ -d "$RAW_DIR" ] || { echo "Raw model directory not found: $RAW_DIR" >&2; exit 2; }
MODEL_DIR="${DCP_MODELS_DIR:?DCP terminal environment is missing DCP_MODELS_DIR}"
CONVERTER="$LLAMA_SOURCE/convert_hf_to_gguf.py"
PYTHON="${DCP_LLAMA_PYTHON:-python3}"
[ -f "$CONVERTER" ] || { echo "llama.cpp conversion source is missing: $CONVERTER" >&2; exit 3; }
OUT="$MODEL_DIR/converted/${NAME}.gguf"; mkdir -p "$(dirname "$OUT")"
"$PYTHON" "$CONVERTER" "$RAW_DIR" --outfile "$OUT" --outtype "$TYPE"
printf 'Converted GGUF: %s\n' "$OUT"
