#!/usr/bin/env bash
set -Eeuo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
[ "$(uname -s)" = Darwin ] || { echo 'This installer is for macOS; use install-system-linux.sh on Linux.' >&2; exit 2; }
exec /bin/bash "$HERE/install-unix.sh" "$@"
