#!/usr/bin/env bash
set -Eeuo pipefail
[ "$(uname -s)" = Linux ] || { echo 'This prerequisite installer is for Linux only.' >&2; exit 2; }
command -v apt-get >/dev/null 2>&1 || { echo 'DCP Python prerequisites currently require Ubuntu/Debian apt.' >&2; exit 2; }
[ "${EUID:-$(id -u)}" -eq 0 ] || { echo 'Run this approved DCP prerequisite command with sudo so the OS can install python3-venv and git.' >&2; exit 3; }
command -v python3 >/dev/null 2>&1 || { echo 'Python 3 is missing. Install the DCP Linux base prerequisites first.' >&2; exit 4; }
python3 -c 'import sys; assert sys.version_info >= (3,10), "Python 3.10+ required"'
NEED=()
dpkg-query -W -f='${db:Status-Status}' python3-venv 2>/dev/null | grep -qx installed || NEED+=(python3-venv)
command -v git >/dev/null 2>&1 || NEED+=(git)
if ((${#NEED[@]})); then apt-get update; DEBIAN_FRONTEND=noninteractive apt-get install -y "${NEED[@]}"; fi
TMP="$(mktemp -d "${TMPDIR:-/tmp}/dcp-python-venv-check.XXXXXX")"; trap 'rm -rf "$TMP"' EXIT
python3 -m venv "$TMP/venv"
"$TMP/venv/bin/python" -m pip --version >/dev/null
command -v git >/dev/null 2>&1
printf 'SUCCESS: Python %s, venv/ensurepip and Git verified for the isolated DCP runtime only. External agents install and manage their own runtimes.\n' "$(python3 --version)"
