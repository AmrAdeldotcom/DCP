#!/usr/bin/env bash
set -Eeuo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
[ "$(uname -s)" = Linux ] || { echo 'This installer is for Linux; use install-macos.sh on macOS.' >&2; exit 2; }
exec /bin/bash "$HERE/install-unix.sh" "$@"
