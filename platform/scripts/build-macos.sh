#!/bin/bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
[[ -s "$ROOT/../AI-AGENT-GUIDE.md" ]] || { echo "Root AI-AGENT-GUIDE.md is required." >&2; exit 1; }
cp "$ROOT/../AI-AGENT-GUIDE.md" "$ROOT/AI-AGENT-GUIDE.md"
"$ROOT/scripts/install-runtime-macos.sh"
cd "$ROOT/.."
"$ROOT/../launchers/wrappers/build-macos.sh"
codesign --force --deep --sign - DCP.app
codesign --verify --deep --strict DCP.app
echo "macOS native app built for $(uname -m). Keep DCP.app beside platform/."
