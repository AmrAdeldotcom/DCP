#!/usr/bin/env bash
set -euo pipefail
BIN="$(command -v llama-finetune || true)"
[ -x "$BIN" ] || { echo "llama-finetune is not included in this platform runtime. Use the bundled llama.cpp training examples and inspect llama.cpp/examples/training." >&2; exit 3; }
echo "Running upstream llama.cpp fine-tuning utility. Training support is architecture- and dataset-dependent."
exec "$BIN" "$@"
