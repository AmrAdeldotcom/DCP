#!/bin/bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PROJECT_ROOT="$(cd "$ROOT/.." && pwd)"
command -v cc >/dev/null || { echo 'Install build-essential first.' >&2; exit 1; }
command -v pkg-config >/dev/null || { echo 'Install pkg-config first.' >&2; exit 1; }
pkg-config --exists gtk+-3.0 webkit2gtk-4.1 || {
  echo 'Missing GTK3/WebKit2GTK 4.1 development packages.' >&2
  echo 'Debian/Kali/Ubuntu: sudo apt install build-essential pkg-config libgtk-3-dev libwebkit2gtk-4.1-dev' >&2
  exit 1
}
"$ROOT/scripts/install-runtime-linux.sh"
for required in "$PROJECT_ROOT/launchers/wrappers/linux/dcp-webview.c" "$ROOT/README.md" "$ROOT/INSTALL.md" "$ROOT/public/assets/dcp-logo.png"; do
  [[ -s "$required" ]] || { echo "Required Linux build input is missing: $required" >&2; exit 1; }
done

OUT="${DCP_DIST_DIR:-$PROJECT_ROOT/dist/linux}"
rm -rf "$OUT"
mkdir -p "$OUT/platform/UserData/Linux/data" "$OUT/platform/UserData/Linux/storage" "$OUT/Models/Linux"
mkdir -p "$OUT/platform"
touch "$OUT/platform/UserData/Linux/data/.keep" "$OUT/platform/UserData/Linux/storage/.keep"
for model_dir in gguf raw converted quantized adapters datasets checkpoints exports cache/huggingface cache/imatrix staging; do
  mkdir -p "$OUT/Models/Linux/$model_dir"
  touch "$OUT/Models/Linux/$model_dir/.keep"
done
cat > "$OUT/Models/Linux/README.txt" <<'MODELS'
All DCP-managed model files stay inside this installation. GGUF, raw source weights,
converted models, quantized outputs, LoRA adapters, datasets, checkpoints, exports,
Hugging Face cache and temporary staging are kept in separate subfolders.
MODELS
cat > "$OUT/platform/UserData/README.txt" <<'NOTICE'
DCP user data is device-local. Linux databases, encryption keys, logs, chat memory, user files and workspaces are stored under platform/UserData/Linux. Model weights are stored separately under Models/Linux. Never upload UserData.
NOTICE
cc "$PROJECT_ROOT/launchers/wrappers/linux/dcp-webview.c" -o "$OUT/DCP" $(pkg-config --cflags --libs gtk+-3.0 webkit2gtk-4.1)
chmod 0755 "$OUT/DCP"

for item in AI-AGENT-GUIDE.md app bin bootstrap config routes locales plugins public docs integrations scripts update; do
  [[ ! -e "$ROOT/$item" ]] || cp -R "$ROOT/$item" "$OUT/platform/"
done
cp "$ROOT/version.json" "$OUT/platform/version.json"
VERSION="${DCP_VERSION:-$(python3 -c 'import json,sys;print(json.load(open(sys.argv[1], encoding="utf-8"))["version"])' "$ROOT/version.json")}"
VERSION="${VERSION#v}"
if [[ "${GITHUB_REF_TYPE:-}" == "tag" ]]; then
  RELEASE_TAG="$GITHUB_REF_NAME"
else
  RELEASE_TAG="$(python3 -c 'import json,sys;print(json.load(open(sys.argv[1], encoding="utf-8")).get("releaseTag", ""))' "$ROOT/version.json")"
fi
python3 - "$OUT/platform/version.json" "$VERSION" "$RELEASE_TAG" <<'PY'
import json, re, sys
path, version, release_tag = sys.argv[1:]
channel = "alpha" if "-alpha" in version else ("beta" if "-beta" in version else "stable")
match = re.search(r"-(?:alpha|beta)\.(\d+)$", version)
fallback_build = match.group(1) if match else "1"
source = json.load(open(path, encoding="utf-8"))
revision = int(source.get("packageRevision", 1))
try:
    build = int(source.get("build", fallback_build))
except (TypeError, ValueError):
    build = int(fallback_build)
if build < 1:
    build = int(fallback_build)
with open(path, "w", encoding="utf-8") as f:
    json.dump({"version": version, "releaseTag": release_tag, "channel": channel, "build": build, "packageRevision": revision}, f, indent=2)
    f.write("\n")
PY
# Include runtime manifests/installers but never developer caches, built engines or virtual environments.
if [[ -d "$PROJECT_ROOT/dcp-env" ]]; then
  mkdir -p "$OUT/dcp-env"
  tar -C "$PROJECT_ROOT/dcp-env" \
    --exclude='./build' --exclude='./runtime' \
    --exclude='./engines/llama.cpp/source' --exclude='./engines/llama.cpp/linux-x64' \
    --exclude='./engines/llama.cpp/macos-*' --exclude='./engines/llama.cpp/windows-x64' \
    --exclude='./engines/ollama/linux-x64' --exclude='./engines/ollama/macos-*' \
    --exclude='./engines/ollama/windows-x64' \
    --exclude='./python/*/venv' --exclude='./python/*/.venv' \
    -cf - . | tar -C "$OUT/dcp-env" -xf -
fi
# Ship only the native, verified llama.cpp runtime for this target OS; PHP and
# other managed runtimes remain handled by the existing DCP bootstrapper.
if [[ -d "$PROJECT_ROOT/dcp-env/runtime/llama/linux-x64" ]]; then
  mkdir -p "$OUT/dcp-env/runtime/llama"
  cp -R "$PROJECT_ROOT/dcp-env/runtime/llama/linux-x64" "$OUT/dcp-env/runtime/llama/"
fi
# Never ship the developer machine SQLite database, encryption keys or local logs.
cp "$PROJECT_ROOT/README.md" "$OUT/platform/README-DCP.md"
cp "$ROOT/INSTALL.md" "$OUT/platform/INSTALL.md"
cp -R "$PROJECT_ROOT/Installers" "$OUT/Installers"
cp -R "$PROJECT_ROOT/llama.cpp" "$OUT/llama.cpp"
cp "$ROOT/public/assets/dcp-logo.png" "$OUT/DCP.png"

cat > "$OUT/Run-DCP.sh" <<'RUNNER'
#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"
mkdir -p "$ROOT/platform/UserData/Linux/data" "$ROOT/platform/UserData/Linux/storage"
for model_dir in gguf raw converted quantized adapters datasets checkpoints exports cache/huggingface cache/imatrix staging; do mkdir -p "$ROOT/Models/Linux/$model_dir"; done
chmod 0700 "$ROOT/platform/UserData" "$ROOT/platform/UserData/Linux" "$ROOT/platform/UserData/Linux/data" "$ROOT/platform/UserData/Linux/storage"
"$ROOT/platform/scripts/install-runtime-linux.sh"
PHP_BIN="${DCP_PHP_BIN:-php}"
"$PHP_BIN" "$ROOT/platform/scripts/verify-runtime.php"

# Signed update checks are fail-closed and never interrupt startup when offline.
# Applying an update requires an explicit local user confirmation.
UPDATE_LOG="$ROOT/platform/UserData/Linux/storage/logs/updater.log"
mkdir -p "$(dirname "$UPDATE_LOG")"
if [[ "${DCP_DISABLE_UPDATE_CHECK:-0}" != "1" ]]; then
  if UPDATE_RESULT="$("$PHP_BIN" "$ROOT/platform/scripts/update-linux.php" --check 2>>"$UPDATE_LOG")"; then
    if python3 -c 'import json,sys; raise SystemExit(0 if json.load(sys.stdin).get("available") else 1)' <<<"$UPDATE_RESULT"; then
      UPDATE_VERSION="$(python3 -c 'import json,sys; print(json.load(sys.stdin).get("version", "unknown"))' <<<"$UPDATE_RESULT")"
      UPDATE_STRATEGY="$(python3 -c 'import json,sys; print(json.load(sys.stdin).get("strategy", "full"))' <<<"$UPDATE_RESULT")"
      ACCEPT_UPDATE=0
      if command -v zenity >/dev/null 2>&1; then
        zenity --question --title="DCP update available" --text="DCP $UPDATE_VERSION is available ($UPDATE_STRATEGY update). Apply it now?" && ACCEPT_UPDATE=1 || true
      elif command -v kdialog >/dev/null 2>&1; then
        kdialog --title "DCP update available" --yesno "DCP $UPDATE_VERSION is available ($UPDATE_STRATEGY update). Apply it now?" && ACCEPT_UPDATE=1 || true
      elif [[ -t 0 ]]; then
        if read -r -p "DCP $UPDATE_VERSION is available ($UPDATE_STRATEGY update). Apply now? [y/N] " ANSWER; then
          [[ "$ANSWER" =~ ^[Yy]$ ]] && ACCEPT_UPDATE=1
        fi
      else
        echo "DCP update $UPDATE_VERSION is available; run: php platform/scripts/update-linux.php --apply" >>"$UPDATE_LOG"
      fi
      if [[ "$ACCEPT_UPDATE" == "1" ]]; then
        if "$PHP_BIN" "$ROOT/platform/scripts/update-linux.php" --apply >>"$UPDATE_LOG" 2>&1; then
          "$PHP_BIN" "$ROOT/platform/scripts/verify-runtime.php"
        else
          echo "DCP update failed safely; continuing with the installed package. See $UPDATE_LOG" >&2
        fi
      fi
    fi
  else
    if grep -Eqi 'interrupted DCP update|DCP must be closed before updating|update recovery' "$UPDATE_LOG"; then
      echo "DCP startup is blocked because an interrupted update needs recovery. Close every DCP window and run: php platform/scripts/update-linux.php --check" >&2
      exit 1
    fi
    echo "DCP update check failed; continuing offline with the installed package." >>"$UPDATE_LOG"
  fi
fi

"$ROOT/Install-DCP-Launcher.sh"
# Keep a single per-install background watcher alive while the user session is active.
WATCH_LOG="$ROOT/platform/UserData/Linux/storage/logs/updater.log"
WATCH_PID_FILE="$ROOT/platform/UserData/Linux/storage/update-watch.pid"
if [[ "${DCP_DISABLE_UPDATE_WATCH:-0}" != "1" ]]; then
  WATCH_PID="$(cat "$WATCH_PID_FILE" 2>/dev/null || true)"
  if [[ ! "$WATCH_PID" =~ ^[0-9]+$ ]] || ! kill -0 "$WATCH_PID" 2>/dev/null || ! ps -p "$WATCH_PID" -o args= | grep -Fq "$ROOT/platform/scripts/update-linux.php --watch"; then
    nohup "$PHP_BIN" "$ROOT/platform/scripts/update-linux.php" --watch >>"$WATCH_LOG" 2>&1 </dev/null &
    echo "$!" > "$WATCH_PID_FILE"
    chmod 0600 "$WATCH_PID_FILE"
  fi
fi
exec "$ROOT/DCP"
RUNNER
chmod 0755 "$OUT/Run-DCP.sh"

cat > "$OUT/Install-DCP-Launcher.sh" <<'INSTALLER'
#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
ICON_DIR="$HOME/.local/share/icons/hicolor/256x256/apps"
APP_DIR="$HOME/.local/share/applications"
mkdir -p "$ICON_DIR" "$APP_DIR"
install -m 0644 "$ROOT/DCP.png" "$ICON_DIR/dcp.png"
cat > "$APP_DIR/dcp.desktop" <<EOF
[Desktop Entry]
Version=1.0
Type=Application
Name=DCP
Comment=Desktop Connector Platform
Exec="$ROOT/Run-DCP.sh"
Icon=$ICON_DIR/dcp.png
Terminal=false
Categories=Development;Utility;
StartupNotify=true
EOF
chmod 0755 "$APP_DIR/dcp.desktop"
command -v update-desktop-database >/dev/null 2>&1 && update-desktop-database "$APP_DIR" || true
echo "DCP launcher installed. Find DCP in the Applications menu."
INSTALLER
chmod 0755 "$OUT/Install-DCP-Launcher.sh"

cat > "$OUT/DCP.desktop" <<'DESKTOP'
[Desktop Entry]
Version=1.0
Type=Application
Name=Install DCP Launcher
Comment=Install DCP into the Applications menu
Exec=/bin/bash -c 'DIR="$(dirname "$1")"; exec "$DIR/Install-DCP-Launcher.sh"' _ %k
Icon=application-x-executable
Terminal=true
Categories=Development;Utility;
DESKTOP
chmod 0644 "$OUT/DCP.desktop"

echo "Linux package ready: $OUT"
