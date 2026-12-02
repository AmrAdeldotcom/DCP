#!/bin/bash
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
[[ "$(uname -s)" == Darwin ]] || { echo 'This installer is for macOS only.' >&2; exit 2; }
VERSION="$(sw_vers -productVersion)"; MAJOR="${VERSION%%.*}"
[[ "$MAJOR" =~ ^[0-9]+$ ]] && (( MAJOR >= 12 )) || { echo "DCP requires macOS 12 or later (found $VERSION)." >&2; exit 2; }
case "$(uname -m)" in arm64|x86_64) ;; *) echo "Unsupported macOS architecture: $(uname -m)" >&2; exit 2;; esac
FREE_KB="$(df -Pk "$HOME" | awk 'NR==2 {print $4}')"
(( FREE_KB >= 2097152 )) || { echo 'At least 2 GB free disk space is required.' >&2; exit 1; }
command -v curl >/dev/null || { echo 'curl is required.' >&2; exit 1; }
# WebKit is provided by macOS; never install a foreign WebView runtime.
[[ -d /System/Library/Frameworks/WebKit.framework ]] || { echo 'The native macOS WebKit framework is unavailable.' >&2; exit 1; }
# Provision only missing runtimes, using the user's existing Homebrew installation.
if ! command -v brew >/dev/null 2>&1; then
  if ! command -v python3 >/dev/null 2>&1 || ! command -v php >/dev/null 2>&1; then
    echo 'Python 3 and PHP 8.2+ are required. Install Homebrew, then rerun this installer; DCP will not install a package manager automatically.' >&2
    exit 1
  fi
else
  command -v python3 >/dev/null 2>&1 || brew install python
  if ! command -v php >/dev/null 2>&1 || ! php "$ROOT/platform/scripts/verify-runtime.php" >/dev/null 2>&1; then brew install php; fi
fi
command -v python3 >/dev/null 2>&1 || { echo 'Python 3 verification failed.' >&2; exit 1; }
command -v php >/dev/null 2>&1 && php "$ROOT/platform/scripts/verify-runtime.php" >/dev/null || { echo 'PHP 8.2+ with required extensions is missing.' >&2; exit 1; }
exec "$ROOT/platform/Install-DCP-Online.sh"
