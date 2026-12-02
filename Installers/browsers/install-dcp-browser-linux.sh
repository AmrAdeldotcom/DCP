#!/usr/bin/env bash
set -euo pipefail
umask 077

DRY_RUN=0
WITH_DEPS=0
for arg in "$@"; do
  case "$arg" in
    --dry-run) DRY_RUN=1 ;;
    --with-deps) WITH_DEPS=1 ;;
    *) echo "Unknown option: $arg" >&2; exit 2 ;;
  esac
done

if [[ "${EUID}" -eq 0 ]]; then
  echo "Run as the DCP user, not root. The --with-deps option uses sudo only for OS libraries." >&2
  exit 2
fi

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
PLATFORM_DIR="${DCP_PLATFORM_DIR:-$REPO_ROOT/platform}"
BRIDGE_DIR="$PLATFORM_DIR/browser-bridge"

if [[ ! -f "$BRIDGE_DIR/package-lock.json" || ! -f "$BRIDGE_DIR/package.json" ]]; then
  echo "DCP Browser Bridge package is missing at $BRIDGE_DIR" >&2
  exit 3
fi

NODE_BIN="${DCP_BROWSER_NODE:-/opt/DiGiPL/Node/current/bin/node}"
if [[ ! -x "$NODE_BIN" ]]; then NODE_BIN="$(command -v node || true)"; fi
if [[ -z "$NODE_BIN" || ! -x "$NODE_BIN" ]]; then
  echo "Node.js 20+ is required. First run Installers/prerequisites/node/install-system-linux.sh with sudo." >&2
  exit 4
fi
NODE_MAJOR="$("$NODE_BIN" -p 'Number(process.versions.node.split(".")[0])')"
if [[ "$NODE_MAJOR" -lt 20 ]]; then
  echo "Node.js 20+ required; found $("$NODE_BIN" --version)" >&2
  exit 4
fi

PHP_BIN="${PHP_BIN:-$(command -v php || true)}"
if [[ -z "$PHP_BIN" ]]; then echo "PHP CLI is required to resolve DCP UserData." >&2; exit 5; fi
USER_DATA_DIR="${DCP_USER_DATA_DIR:-$("$PHP_BIN" -r '$c=require $argv[1]; echo $c["user_data"]??"";' "$PLATFORM_DIR/config/app.php")}"
if [[ -z "$USER_DATA_DIR" ]]; then echo "Unable to resolve DCP UserData. Set DCP_USER_DATA_DIR explicitly." >&2; exit 5; fi

BROWSER_CACHE="$USER_DATA_DIR/browser/browsers"
CLI="$BRIDGE_DIR/node_modules/playwright-core/cli.js"
NPM_BIN="$(dirname -- "$NODE_BIN")/npm"
if [[ ! -x "$NPM_BIN" ]]; then NPM_BIN="$(command -v npm || true)"; fi
if [[ -z "$NPM_BIN" || ! -x "$NPM_BIN" ]]; then echo "npm was not found next to Node.js." >&2; exit 6; fi

run() {
  if [[ "$DRY_RUN" -eq 1 ]]; then printf '+ '; printf '%q ' "$@"; printf '\n'; else "$@"; fi
}

echo "DCP platform: $PLATFORM_DIR"
echo "Node: $("$NODE_BIN" --version) ($NODE_BIN)"
echo "DCP browser cache: $BROWSER_CACHE"
if [[ "$DRY_RUN" -eq 0 ]]; then mkdir -p "$BROWSER_CACHE"; else echo "+ mkdir -p $BROWSER_CACHE"; fi

run "$NPM_BIN" ci --prefix "$BRIDGE_DIR" --ignore-scripts --no-audit --no-fund
if [[ "$DRY_RUN" -eq 0 && ! -f "$CLI" ]]; then
  echo "Playwright Core CLI was not installed." >&2
  exit 6
fi

run env PLAYWRIGHT_BROWSERS_PATH="$BROWSER_CACHE" "$NODE_BIN" "$CLI" install chromium

if [[ "$WITH_DEPS" -eq 1 ]]; then
  if [[ "$DRY_RUN" -eq 1 ]]; then
    echo "+ sudo env PLAYWRIGHT_BROWSERS_PATH=$BROWSER_CACHE $NODE_BIN $CLI install-deps chromium"
  else
    sudo env PLAYWRIGHT_BROWSERS_PATH="$BROWSER_CACHE" "$NODE_BIN" "$CLI" install-deps chromium
  fi
fi

if [[ "$DRY_RUN" -eq 0 ]]; then
  if ! compgen -G "$BROWSER_CACHE/chromium-*" >/dev/null; then
    echo "Chromium download completed without an expected chromium-* directory." >&2
    exit 7
  fi
  chmod 700 "$USER_DATA_DIR/browser" "$BROWSER_CACHE" 2>/dev/null || true
  echo "DCP_BROWSER_INSTALL_PASS cache=$BROWSER_CACHE"
  echo "DCP Browser Bridge will use system Chrome/Edge if available; otherwise it uses this managed Chromium."
  echo "To add Ubuntu shared-library dependencies later, rerun with --with-deps."
fi
