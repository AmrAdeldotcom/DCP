#!/usr/bin/env bash
set -euo pipefail

# Use llama.app's official Linux installer. It installs the unified `llama` CLI
# and its matching server runtime; do not fetch a partial llama.cpp release archive.
curl --fail --location --retry 3 --retry-delay 2 https://llama.app/install.sh | sh

LLAMA_BIN="$(command -v llama || true)"
if [[ -z "$LLAMA_BIN" && -x "$HOME/.local/bin/llama" ]]; then LLAMA_BIN="$HOME/.local/bin/llama"; fi
if [[ -z "$LLAMA_BIN" && -x "$HOME/.llama-app/llama" ]]; then LLAMA_BIN="$HOME/.llama-app/llama"; fi
if [[ -z "$LLAMA_BIN" || ! -x "$LLAMA_BIN" ]]; then
  echo "The official llama.app installer completed without an executable llama command in the expected user paths." >&2
  exit 2
fi
"$LLAMA_BIN" --version
"$LLAMA_BIN" serve --help >/dev/null
printf 'Verified unified llama CLI: %s\n' "$LLAMA_BIN"
printf 'Start the built-in local Web UI with: llama serve\n'
