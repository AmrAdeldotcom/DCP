#!/usr/bin/env bash
set -Eeuo pipefail
umask 022
if [ "${1:-}" = '--preflight' ]; then
 AGENT="${2:-}"; OS="$(uname -s)"; ARCH="$(uname -m)"
 case "$AGENT" in desktop-commander) MIN_NODE=22.12.0;; deepseek-harness) MIN_NODE=24.9.0;; *) echo 'Usage: install-agent-system-unix.sh --preflight desktop-commander|deepseek-harness'; exit 2;; esac
 case "$OS:$ARCH" in Linux:x86_64|Linux:amd64|Linux:aarch64|Linux:arm64|Darwin:x86_64|Darwin:arm64) ;; *) echo "UNSUPPORTED_PLATFORM=$OS-$ARCH"; exit 4;; esac
 if [ "$OS" = Linux ]; then LIBC="$(getconf GNU_LIBC_VERSION 2>/dev/null | awk '{print $2}' || true)"; [ -n "$LIBC" ] || { echo GLIBC_UNKNOWN; exit 4; }; MAJOR="${LIBC%%.*}"; MINOR="${LIBC#*.}"; if [ "$MAJOR" -lt 2 ] || { [ "$MAJOR" -eq 2 ] && [ "${MINOR%%.*}" -lt 28 ]; }; then echo "UNSUPPORTED_GLIBC=$LIBC (Node.js 24 requires 2.28+)"; exit 4; fi; echo "GLIBC=$LIBC"; fi
 NODE="/opt/DiGiPL/Node/current/bin/node"; [ -x "$NODE" ] || NODE="$(command -v node 2>/dev/null || true)"; if [ -n "$NODE" ]; then NV="$("$NODE" --version 2>/dev/null | sed 's/^v//')"; echo "NODE_VERSION=$NV"; else echo 'SYSTEM_NODE_INSTALL_REQUIRED=yes'; fi
 echo "AGENT=$AGENT MINIMUM_NODE=$MIN_NODE GLOBAL_PREFIX=/opt/DiGiPL/Agents"; echo 'PREFLIGHT_OK'; exit 0
fi
AGENT="${1:-}"; LOG="${2:-}"; STATE="${3:-}"; PLATFORM_ROOT="${4:-}"; USER_HOME="${5:-}"; OWNER_UID="${6:-}"; OWNER_GID="${7:-}"
case "$AGENT" in
 desktop-commander) PACKAGE='@wonderwhy-er/desktop-commander@latest'; PACKAGE_NAME='@wonderwhy-er/desktop-commander'; BIN_NAME='desktop-commander'; MIN_NODE='22.12.0';;
 deepseek-harness) PACKAGE='@deepseek-ai/dsh@latest'; PACKAGE_NAME='@deepseek-ai/dsh'; BIN_NAME='dsh'; MIN_NODE='24.9.0';;
 *) echo 'Unsupported agent. Use desktop-commander or deepseek-harness.' >&2; exit 2;;
esac
[ -n "$LOG" ] && [ -n "$STATE" ] && [ -n "$PLATFORM_ROOT" ] && [ -n "$USER_HOME" ] || exit 2
[ "$(id -u)" -eq 0 ] || { echo 'This installer must be launched through the OS administrator approval prompt.' >&2; exit 3; }
OS="$(uname -s)"; case "$OS" in Linux|Darwin) ;; *) echo "Unsupported Unix OS: $OS" >&2; exit 2;; esac
ROOT='/opt/DiGiPL'; NODE_INSTALLERS="$PLATFORM_ROOT/../Installers/prerequisites/node"
NODE_ROOT="$ROOT/Node"; AGENT_ROOT="$ROOT/Agents"
mkdir -p "$ROOT" "$(dirname "$LOG")" "$(dirname "$STATE")"; chmod 0755 "$ROOT"; umask 022
exec > >(tee -a "$LOG") 2>&1
set_state(){ local status="$1" stage="$2" tmp="$STATE.tmp.$$"; printf '{"agent":"%s","status":"%s","stage":"%s","pid":%s,"updated_at":"%s"}\n' "$AGENT" "$status" "$stage" "$$" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$tmp"; chmod 0644 "$tmp"; if [ -n "$OWNER_UID" ] && [ -n "$OWNER_GID" ]; then chown "$OWNER_UID:$OWNER_GID" "$tmp" 2>/dev/null || true; fi; mv -f "$tmp" "$STATE"; }
trap 'fail "Installer process interrupted"' INT TERM
fail(){ set_state failed "$1"; echo "FAILED: $1" >&2; exit 1; }
install_link(){ local target="$1" link="$2" current; mkdir -p "$(dirname "$link")"; if [ -e "$link" ] && [ ! -L "$link" ]; then fail "Refusing to replace existing non-symlink command $link"; fi; if [ -L "$link" ]; then current="$(readlink "$link")"; case "$current" in "$ROOT"/*) ;; *) fail "Refusing to replace unrelated symlink $link -> $current";; esac; fi; ln -sfn "$target" "$link"; }
set_state running 'Checking system-wide Node.js prerequisite'
NODE="$NODE_ROOT/current/bin/node"; NPM="$NODE_ROOT/current/bin/npm"
if [ ! -x "$NODE" ] || [ ! -x "$NPM" ]; then
 SYSTEM_NODE=''; for candidate in /usr/local/bin/node /usr/bin/node /opt/homebrew/bin/node /opt/local/bin/node; do if [ -x "$candidate" ]; then SYSTEM_NODE="$candidate"; break; fi; done
 SYSTEM_NPM=""
 if [ -n "$SYSTEM_NODE" ]; then case "$SYSTEM_NODE" in "$USER_HOME"/*) SYSTEM_NODE="";; esac; fi
 if [ -n "$SYSTEM_NODE" ]; then SYSTEM_NPM="$(dirname "$SYSTEM_NODE")/npm"; if [ ! -x "$SYSTEM_NPM" ]; then for npm_candidate in /usr/local/bin/npm /usr/bin/npm /opt/homebrew/bin/npm /opt/local/bin/npm; do if [ -x "$npm_candidate" ]; then SYSTEM_NPM="$npm_candidate"; break; fi; done; fi; fi
 if [ -n "$SYSTEM_NODE" ] && [ -x "$SYSTEM_NPM" ]; then
  SYSTEM_VERSION="$("$SYSTEM_NODE" --version 2>/dev/null | sed 's/^v//' || true)"
  if "$SYSTEM_NODE" -e 'const [a,b,c]=process.argv[1].split(".").map(Number),[x,y,z]=process.argv[2].split(".").map(Number);process.exit((a>x||(a===x&&(b>y||(b===y&&c>=z))))?0:1)' "$SYSTEM_VERSION" "$MIN_NODE"; then NODE="$SYSTEM_NODE"; NPM="$SYSTEM_NPM"; fi
 fi
fi
if [ ! -x "$NODE" ] || [ ! -x "$NPM" ]; then
 case "$OS" in Linux) /bin/bash "$NODE_INSTALLERS/install-system-linux.sh";; Darwin) /bin/bash "$NODE_INSTALLERS/install-macos.sh";; esac
 NODE="$NODE_ROOT/current/bin/node"; NPM="$NODE_ROOT/current/bin/npm"
fi
[ -x "$NODE" ] && [ -x "$NPM" ] || fail 'System-wide Node.js/npm were not found after the official Node prerequisite installer.'
NODE_VERSION="$("$NODE" --version | sed 's/^v//')"
if ! "$NODE" -e 'const [a,b,c]=process.argv[1].split(".").map(Number),[x,y,z]=process.argv[2].split(".").map(Number);process.exit((a>x||(a===x&&(b>y||(b===y&&c>=z))))?0:1)' "$NODE_VERSION" "$MIN_NODE"; then fail "$AGENT requires Node.js >=$MIN_NODE; found $NODE_VERSION"; fi
NODE_HOME="$(dirname "$NODE")"
mkdir -p "$AGENT_ROOT"
set_state running "Installing official npm package $PACKAGE system-wide"
export PATH="$NODE_HOME:$AGENT_ROOT/bin:/usr/local/bin:/usr/bin:/bin"
if [ "$AGENT" = desktop-commander ]; then "$NPM" install --global --prefix "$AGENT_ROOT" --allow-scripts=@wonderwhy-er/desktop-commander,puppeteer --no-audit --no-fund "$PACKAGE"; else "$NPM" install --global --prefix "$AGENT_ROOT" --no-audit --no-fund "$PACKAGE"; fi
PKG_DIR="$AGENT_ROOT/lib/node_modules/$PACKAGE_NAME"; MANIFEST="$PKG_DIR/package.json"; BIN="$AGENT_ROOT/bin/$BIN_NAME"
[ -f "$MANIFEST" ] || fail "npm completed but package manifest is missing: $MANIFEST"
[ -x "$BIN" ] || fail "npm completed but global executable is missing: $BIN"
INSTALLED_NAME="$("$NODE" -p "require('$MANIFEST').name")"; INSTALLED_VERSION="$("$NODE" -p "require('$MANIFEST').version")"
[ "$INSTALLED_NAME" = "$PACKAGE_NAME" ] || fail "Unexpected package name: $INSTALLED_NAME"
[ -n "$INSTALLED_VERSION" ] || fail 'Installed package version is empty.'
chmod -R a+rX,go-w "$AGENT_ROOT"
install_link "$BIN" "/usr/local/bin/$BIN_NAME"
set_state complete "Installed $PACKAGE_NAME@$INSTALLED_VERSION globally at $PKG_DIR"
echo "SUCCESS: agent=$AGENT package=$PACKAGE_NAME version=$INSTALLED_VERSION"
echo "SYSTEM_NODE=$NODE ($NODE_VERSION)"
echo "GLOBAL_NPM_ROOT=$AGENT_ROOT/lib/node_modules"
echo "GLOBAL_COMMAND=/usr/local/bin/$BIN_NAME"
echo "AGENT_PROCESS_MUST_RUN_AS_LOGGED_IN_USER=true"
if [ -n "$OWNER_UID" ] && [ -n "$OWNER_GID" ]; then chown "$OWNER_UID:$OWNER_GID" "$LOG" "$STATE" 2>/dev/null || true; fi
