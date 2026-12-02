#!/usr/bin/env bash
set -Eeuo pipefail
umask 022
VERSION="${DCP_NODE_VERSION:-24.22.3}"
ROOT='/opt/DiGiPL/Node'
ARCH="$(uname -m)"
case "$ARCH" in x86_64|amd64) NODE_ARCH=x64;; aarch64|arm64) NODE_ARCH=arm64;; *) echo "Unsupported Node.js architecture: $ARCH" >&2; exit 2;; esac
OS="$(uname -s)"
case "$OS" in
 Linux)
  PLATFORM=linux; EXT=tar.xz
  LIBC="$(getconf GNU_LIBC_VERSION 2>/dev/null | awk '{print $2}' || true)"
  [ -n "$LIBC" ] || { echo 'Cannot determine glibc version.' >&2; exit 3; }
  MAJOR="${LIBC%%.*}"; MINOR="${LIBC#*.}"
  if [ "$MAJOR" -lt 2 ] || { [ "$MAJOR" -eq 2 ] && [ "${MINOR%%.*}" -lt 28 ]; }; then echo "Node.js 24 requires glibc 2.28+; found $LIBC" >&2; exit 3; fi
  ;;
 Darwin) PLATFORM=darwin; EXT=tar.gz;;
 *) echo "Unsupported OS: $OS" >&2; exit 2;;
esac
if [ "$(id -u)" -ne 0 ]; then echo "Run with sudo/admin approval: sudo /bin/bash $0" >&2; exit 2; fi
TARGET="$ROOT/node-v$VERSION-$PLATFORM-$NODE_ARCH"
if [ -x "$ROOT/current/bin/node" ]; then
 CURRENT="$("$ROOT/current/bin/node" --version 2>/dev/null || true)"
 if [ "$CURRENT" = "v$VERSION" ] && [ -x "$ROOT/current/bin/npm" ]; then
  mkdir -p /usr/local/bin
  for name in node npm npx; do
   DEST="$ROOT/current/bin/$name"; LINK="/usr/local/bin/dcp-$name"
   if [ -e "$LINK" ] && [ ! -L "$LINK" ]; then echo "Refusing to replace existing non-symlink $LINK" >&2; exit 6; fi
   if [ -L "$LINK" ]; then OLD="$(readlink "$LINK")"; case "$OLD" in "$ROOT"/*) ;; *) echo "Refusing to replace unrelated symlink $LINK -> $OLD" >&2; exit 6;; esac; fi
   ln -sfn "$DEST" "$LINK"
   SYSTEM_LINK="/usr/local/bin/$name"; if [ ! -e "$SYSTEM_LINK" ] && [ ! -L "$SYSTEM_LINK" ]; then ln -s "$DEST" "$SYSTEM_LINK"; else echo "Preserved existing system command: $SYSTEM_LINK"; fi
  done
  PATH="$ROOT/current/bin:$PATH" "$ROOT/current/bin/npm" --version
  echo "NODE_SYSTEM_INSTALL_PASS version=$CURRENT path=$ROOT/current/bin/node"
  exit 0
 fi
fi
for tool in curl tar sha256sum awk mktemp; do command -v "$tool" >/dev/null 2>&1 || { echo "Missing required tool: $tool" >&2; exit 3; }; done
[ "$PLATFORM" != darwin ] || command -v shasum >/dev/null 2>&1 || { echo 'Missing shasum'; exit 3; }
TMP="$(mktemp -d "${TMPDIR:-/tmp}/digipl-node.XXXXXX")"; trap 'rm -rf "$TMP"' EXIT
ARCHIVE="node-v$VERSION-$PLATFORM-$NODE_ARCH.$EXT"; BASE="https://nodejs.org/dist/v$VERSION"
curl --http1.1 -fL --retry 4 --retry-all-errors "$BASE/$ARCHIVE" -o "$TMP/$ARCHIVE"
curl --http1.1 -fsSL "$BASE/SHASUMS256.txt" -o "$TMP/SHASUMS256.txt"
EXPECTED="$(awk -v f="$ARCHIVE" '$2==f {print $1}' "$TMP/SHASUMS256.txt")"
[ -n "$EXPECTED" ] || { echo "Official SHA-256 manifest has no entry for $ARCHIVE" >&2; exit 4; }
if [ "$PLATFORM" = linux ]; then ACTUAL="$(sha256sum "$TMP/$ARCHIVE" | awk '{print $1}')"; else ACTUAL="$(shasum -a 256 "$TMP/$ARCHIVE" | awk '{print $1}')"; fi
[ "$EXPECTED" = "$ACTUAL" ] || { echo 'Node.js archive SHA-256 mismatch' >&2; exit 4; }
if [ "$EXT" = tar.xz ]; then tar -xJf "$TMP/$ARCHIVE" -C "$TMP"; else tar -xzf "$TMP/$ARCHIVE" -C "$TMP"; fi
SOURCE="$TMP/node-v$VERSION-$PLATFORM-$NODE_ARCH"
[ -x "$SOURCE/bin/node" ] && [ -x "$SOURCE/bin/npm" ] || { echo 'Node.js archive missing node/npm' >&2; exit 4; }
mkdir -p "$ROOT"
REUSE=0
if [ -e "$TARGET" ]; then
 if [ -L "$TARGET" ]; then echo "Refusing to reuse symlinked Node directory: $TARGET" >&2; exit 5; fi
 if [ -x "$TARGET/bin/node" ] && [ -x "$TARGET/bin/npm" ] && [ "$("$TARGET/bin/node" --version 2>/dev/null || true)" = "v$VERSION" ]; then REUSE=1; echo "Reusing existing verified Node runtime directory: $TARGET";
 else BACKUP="$ROOT/backups/$(basename "$TARGET").incomplete.$(date +%Y%m%d-%H%M%S)"; mkdir -p "$ROOT/backups"; mv "$TARGET" "$BACKUP"; echo "Preserved incomplete Node runtime at $BACKUP"; fi
fi
if [ "$REUSE" -eq 0 ]; then
 STAGED="$ROOT/.node-v$VERSION-$PLATFORM-$NODE_ARCH.new.$$"
 cp -R "$SOURCE" "$STAGED"
 "$STAGED/bin/node" --version | grep -Fx "v$VERSION" >/dev/null
 chown -R root:wheel "$STAGED" 2>/dev/null || chown -R root:root "$STAGED"
 find "$STAGED" -type d -exec chmod 755 {} +
 mv "$STAGED" "$TARGET"
fi
ln -sfn "$TARGET" "$ROOT/current.next"
mv -f "$ROOT/current.next" "$ROOT/current"
mkdir -p /usr/local/bin
for name in node npm npx; do
 DEST="$ROOT/current/bin/$name"
 LINK="/usr/local/bin/dcp-$name"
 if [ -e "$LINK" ] && [ ! -L "$LINK" ]; then echo "Refusing to replace existing non-symlink $LINK" >&2; exit 6; fi
 if [ -L "$LINK" ]; then OLD="$(readlink "$LINK")"; case "$OLD" in "$ROOT"/*) ;; *) echo "Refusing to replace unrelated symlink $LINK -> $OLD" >&2; exit 6;; esac; fi
 ln -sfn "$DEST" "$LINK"
 SYSTEM_LINK="/usr/local/bin/$name"
 if [ ! -e "$SYSTEM_LINK" ] && [ ! -L "$SYSTEM_LINK" ]; then ln -s "$DEST" "$SYSTEM_LINK"; else echo "Preserved existing system command: $SYSTEM_LINK"; fi
done
"$ROOT/current/bin/node" --version
"$ROOT/current/bin/npm" --version
echo "NODE_SYSTEM_INSTALL_PASS path=$ROOT/current/bin/node"
echo "Node.js is system-wide. Agent processes must run as the logged-in user, not root."
