#!/usr/bin/env bash
set -Eeuo pipefail
[ "$(uname -s)" = Linux ] || { echo 'This legacy cleanup is for Linux only.' >&2; exit 2; }
[ "${EUID:-$(id -u)}" -eq 0 ] || { echo 'Run this exact DCP cleanup command with sudo from the Ubuntu system terminal.' >&2; exit 3; }
USER_HOME="${1:-}"
[ -n "$USER_HOME" ] && [ -d "$USER_HOME" ] && [ "$USER_HOME" = "$(realpath "$USER_HOME")" ] || { echo 'A valid absolute user home path is required.' >&2; exit 4; }
OWNER="$(stat -c %U "$USER_HOME")"
[ "$OWNER" != root ] && [ "$(getent passwd "$OWNER" | cut -d: -f6)" = "$USER_HOME" ] || { echo 'Refusing to clean a home directory that is not owned by a normal local user.' >&2; exit 5; }
NODE_ROOT='/usr/local/lib/nodejs/node-v24.22.3-linux-x64'
if [ -d "$NODE_ROOT" ]; then
  NODE="$NODE_ROOT/bin/node"
  [ -x "$NODE" ] || { echo 'Found a Node directory at the legacy path but cannot verify its binary; refusing removal.' >&2; exit 6; }
  VERSION="$("$NODE" --version 2>/dev/null || true)"
  [ "$VERSION" = 'v24.22.3' ] || { echo "Legacy Node version is $VERSION, not the exact DCP legacy version; refusing removal." >&2; exit 7; }
  if pgrep -af -- "$NODE_ROOT/bin/node" | grep -v -E "pgrep|grep" >/dev/null; then echo 'A process is still using the legacy Node runtime; stop it before cleanup.' >&2; exit 8; fi
  rm -rf -- "$NODE_ROOT"
  echo 'Removed only the verified legacy Node.js 24.22.3 system runtime.'
else echo 'Legacy system Node runtime already absent.'; fi
# Remove only the stale, broken user shims previously pointing to the old /home/amr tree.
for tool in node npm npx corepack; do
  link="$USER_HOME/.local/bin/$tool"
  if [ -L "$link" ]; then
    target="$(readlink "$link")"
    case "$target" in
      /home/amr/.local/share/dcp/runtimes/node-v24.22.3/bin/*)
        [ ! -e "$link" ] || { echo "Refusing to remove a live user shim: $link" >&2; exit 9; }
        rm -- "$link"; echo "Removed stale user shim: $link";;
    esac
  fi
done
# Remove the cached DC package only when its manifest matches the exact old version.
for manifest in "$USER_HOME"/.npm/_npx/*/node_modules/@wonderwhy-er/desktop-commander/package.json; do
  [ -f "$manifest" ] || continue
  VERSION="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("version", ""))' "$manifest")"
  [ "$VERSION" = '0.3.4' ] || { echo "Leaving unrelated cached Desktop Commander version $VERSION at $manifest"; continue; }
  PACKAGE_DIR="$(dirname "$manifest")"
  rm -rf -- "$PACKAGE_DIR"
  echo "Removed only cached Desktop Commander 0.3.4 package: $PACKAGE_DIR"
  NODE_MODULES="$(dirname "$(dirname "$(dirname "$manifest")")")"
  BIN="$NODE_MODULES/.bin/desktop-commander"
  if [ -L "$BIN" ]; then TARGET="$(readlink "$BIN")"; case "$TARGET" in *'@wonderwhy-er/desktop-commander/'*) rm -- "$BIN"; echo 'Removed its stale npx launcher symlink.';; esac; fi
done
# Empty scope directories only; never recursively delete global package trees.
rmdir /usr/local/lib/node_modules/@wonderwhy-er 2>/dev/null || true
rmdir /usr/local/lib/node_modules/@deepseek-ai 2>/dev/null || true
rmdir /usr/local/lib/nodejs 2>/dev/null || true
# These are user data and pairing identity, not installations. Preserve them.
[ ! -d "$USER_HOME/.dsh" ] || echo 'Preserved DSH user home, credentials, profiles and sessions.'
[ ! -d "$USER_HOME/.desktop-commander-device" ] || echo 'Preserved Desktop Commander device identity and session.'
[ ! -d "$USER_HOME/Applications/DCP/platform/UserData" ] || echo 'Preserved all DCP UserData, keys, databases, logs and workspaces.'
printf 'SUCCESS: legacy allow-listed cleanup complete for %s. No other Node projects, DCP runtime, models or user data were targeted.\n' "$OWNER"
