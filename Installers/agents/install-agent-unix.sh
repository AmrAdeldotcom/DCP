#!/usr/bin/env bash
set -Eeuo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
SOURCE_ROOT="$(cd "$HERE/../.." && pwd)"
AGENT="${1:-}"; LOG="${2:-}"; STATE="${3:-}"
USER_HOME="${4:-${HOME:-}}"
[ -n "$AGENT" ] || { echo 'Usage: install-agent-unix.sh desktop-commander|deepseek-harness [log] [state] [home]' >&2; exit 2; }
DIR="${HOME:-/tmp}/.cache/dcp/agent-install"
mkdir -p "$DIR"
[ -n "$LOG" ] || LOG="$DIR/$AGENT.log"
[ -n "$STATE" ] || STATE="$DIR/$AGENT.state"
exec /bin/bash "$HERE/install-agent-system-unix.sh" "$AGENT" "$LOG" "$STATE" "$SOURCE_ROOT/platform" "$USER_HOME" "$(id -u)" "$(id -g)"
