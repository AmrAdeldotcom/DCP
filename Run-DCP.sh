#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
case "$(uname -s)" in
  Darwin) open "$ROOT/DCP.app" ;;
  Linux) exec "$ROOT/dist/linux/Run-DCP.sh" "$@" ;;
  *) echo 'Use Run-DCP.bat on Windows.' >&2; exit 2 ;;
esac
