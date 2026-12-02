#!/bin/bash
set -Eeuo pipefail
export PATH=/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:/usr/sbin:/sbin
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLATFORM_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
USER_DATA_ROOT="${DCP_USER_DATA_DIR:-$PLATFORM_ROOT/UserData/macOS}"
LOG_DIR="$USER_DATA_ROOT/storage/logs"
mkdir -p "$LOG_DIR"
chmod 0700 "$USER_DATA_ROOT" "$USER_DATA_ROOT/storage" "$LOG_DIR"
exec >> "$LOG_DIR/local-ai-install.log" 2>&1
echo "[$(date -Is)] Installing llama.cpp"
"/usr/local/bin/brew" install llama.cpp
BIN="$("/usr/local/bin/brew" --prefix llama.cpp)/bin/llama-server"
test -x "$BIN"
echo "Installed llama-server: $BIN"
echo "[$(date -Is)] Installation completed successfully"
