#!/usr/bin/env bash
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
[[ "$(uname -s)" == Linux ]] || { echo 'This installer is for Linux only.' >&2; exit 2; }
[[ "$(uname -m)" == x86_64 ]] || { echo "DCP Linux currently supports x86_64 only (found $(uname -m))." >&2; exit 2; }
command -v apt-get >/dev/null 2>&1 || { echo 'DCP Linux installer currently requires Ubuntu/Debian with apt.' >&2; exit 2; }
FREE_KB="$(df -Pk "$HOME" | awk 'NR==2 {print $4}')"
(( FREE_KB >= 2097152 )) || { echo 'At least 2 GB free disk space is required.' >&2; exit 1; }
if [[ $EUID -eq 0 ]]; then SUDO=(); else command -v sudo >/dev/null 2>&1 || { echo 'sudo is required to install missing system dependencies.' >&2; exit 1; }; SUDO=(sudo); fi
has_php_runtime() { command -v php >/dev/null 2>&1 && php "$ROOT/platform/scripts/verify-runtime.php" >/dev/null 2>&1; }
NEED=()
command -v python3 >/dev/null 2>&1 || NEED+=(python3)
dpkg-query -W -f='${db:Status-Status}' python3-venv 2>/dev/null | grep -qx installed || NEED+=(python3-venv)
command -v git >/dev/null 2>&1 || NEED+=(git)
command -v curl >/dev/null 2>&1 || NEED+=(curl)
ldconfig -p 2>/dev/null | grep -q 'libgtk-3.so.0' || NEED+=(libgtk-3-0t64)
ldconfig -p 2>/dev/null | grep -q 'libwebkit2gtk-4.1' || NEED+=(libwebkit2gtk-4.1-0)
has_php_runtime || NEED+=(php-cli php-curl php-intl php-mbstring php-sqlite3 php-xml php-gd php-zip)
if ((${#NEED[@]})); then
  echo "Installing missing DCP runtime dependencies: ${NEED[*]}"
  "${SUDO[@]}" apt-get update
  "${SUDO[@]}" apt-get install -y "${NEED[@]}"
fi
command -v python3 >/dev/null && command -v curl >/dev/null || { echo 'Python 3/curl verification failed.' >&2; exit 1; }
php "$ROOT/platform/scripts/verify-runtime.php"
ldconfig -p 2>/dev/null | grep -q 'libwebkit2gtk-4.1' || { echo 'WebKit2GTK 4.1 runtime verification failed.' >&2; exit 1; }
ldconfig -p 2>/dev/null | grep -q 'libgtk-3.so.0' || { echo 'GTK3 runtime verification failed.' >&2; exit 1; }
exec "$ROOT/platform/Install-DCP-Online.sh"
