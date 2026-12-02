#!/usr/bin/env bash
set -euo pipefail
INPUT="${1:?Usage: dcp-llama-quantize.sh <input.gguf> <Q4_K_M|Q5_K_M|Q8_0|...> [output-name.gguf]}"
TYPE="${2:?Quantization type is required}"
[ -f "$INPUT" ] || { echo "Input GGUF not found: $INPUT" >&2; exit 2; }
MODEL_DIR="${DCP_MODELS_DIR:?DCP terminal environment is missing DCP_MODELS_DIR}"
NAME="${3:-$(basename "${INPUT%.gguf}-${TYPE}.gguf")}"
[[ "$NAME" == *.gguf ]] || NAME="$NAME.gguf"
OUT="$MODEL_DIR/quantized/$NAME"
mkdir -p "$(dirname "$OUT")"
QUANT="$(command -v llama-quantize || true)"
[ -x "$QUANT" ] || { echo "Bundled llama-quantize is not on PATH. Restart the DCP terminal or reinstall the package." >&2; exit 3; }
ARGS=()
if [[ "${DCP_ALLOW_REQUANTIZE:-0}" == "1" ]]; then ARGS+=(--allow-requantize); fi
"$QUANT" "${ARGS[@]}" "$INPUT" "$OUT" "$TYPE" "${DCP_LLAMA_THREADS:-4}"
printf 'Quantized GGUF: %s\n' "$OUT"
