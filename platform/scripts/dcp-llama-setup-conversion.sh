#!/usr/bin/env bash
set -euo pipefail
PROJECT_ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
VENV="${DCP_ENV_DIR:?DCP_ENV_DIR is missing}/python/convert-venv"
REQ="$PROJECT_ROOT/llama.cpp/requirements/requirements-convert_hf_to_gguf.txt"
[ -f "$REQ" ] || { echo "Upstream conversion requirements file is missing: $REQ" >&2; exit 2; }
python3 -m venv "$VENV"
"$VENV/bin/python" -m pip install --upgrade pip
"$VENV/bin/python" -m pip install -r "$REQ"
printf 'Conversion environment ready. DCP terminal will use: %s/bin/python\n' "$VENV"
