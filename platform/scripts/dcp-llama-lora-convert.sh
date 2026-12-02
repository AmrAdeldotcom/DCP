#!/usr/bin/env bash
set -euo pipefail
PLATFORM_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PROJECT_ROOT="$(cd "$PLATFORM_ROOT/.." && pwd)"
LLAMA_SOURCE="$PROJECT_ROOT/llama.cpp"
MODEL_DIR="${DCP_MODELS_DIR:?Open the integrated DCP Terminal first; DCP_MODELS_DIR is missing.}"
CONVERTER="$LLAMA_SOURCE/convert_lora_to_gguf.py"
[ -f "$CONVERTER" ] || { echo "Upstream LoRA converter is missing from this DCP package." >&2; exit 2; }
mkdir -p "$MODEL_DIR/adapters"
PYTHON="${DCP_LLAMA_PYTHON:-python3}"
echo "Running upstream LoRA-to-GGUF converter. Pass its supported arguments after this command."
exec "$PYTHON" "$CONVERTER" "$@"
