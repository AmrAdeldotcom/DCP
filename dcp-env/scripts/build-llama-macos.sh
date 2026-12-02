#!/usr/bin/env bash
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SOURCE="${DCP_LLAMA_SOURCE:-$PROJECT_ROOT/llama.cpp}"
ARCH="${DCP_MACOS_ARCH:-$(uname -m)}"
JOBS="${DCP_BUILD_JOBS:-$(sysctl -n hw.ncpu 2>/dev/null || echo 4)}"
case "$ARCH" in
  x86_64|x64) ARCH=x86_64; RUNTIME_NAME=macos-x64 ;;
  arm64|aarch64) ARCH=arm64; RUNTIME_NAME=macos-arm64 ;;
  *) echo "Unsupported macOS target architecture: $ARCH" >&2; exit 2 ;;
esac
BUILD="${DCP_BUILD_DIR:-$PROJECT_ROOT/dcp-env/build/llama-$RUNTIME_NAME}"
RUNTIME="$PROJECT_ROOT/dcp-env/runtime/llama/$RUNTIME_NAME"
[ -f "$SOURCE/CMakeLists.txt" ] || { echo "llama.cpp source tree is missing: $SOURCE" >&2; exit 3; }
mkdir -p "$BUILD" "$RUNTIME"
ARGS=(
  -DCMAKE_BUILD_TYPE=Release
  -DCMAKE_INSTALL_PREFIX="$RUNTIME"
  -DCMAKE_OSX_ARCHITECTURES="$ARCH"
  -DCMAKE_OSX_DEPLOYMENT_TARGET=12.0
  -DCMAKE_INSTALL_RPATH='@loader_path'
  -DCMAKE_BUILD_WITH_INSTALL_RPATH=ON
  -DBUILD_SHARED_LIBS=ON
  -DGGML_BACKEND_DL=ON
  -DGGML_CPU_ALL_VARIANTS=ON
  -DGGML_NATIVE=OFF
  -DGGML_METAL=ON
  -DGGML_METAL_EMBED_LIBRARY=ON
  -DGGML_CUDA=OFF
  -DGGML_VULKAN=OFF
  -DGGML_BLAS=ON
  -DLLAMA_BUILD_TESTS=OFF
  -DLLAMA_BUILD_TOOLS=ON
  -DLLAMA_BUILD_EXAMPLES=ON
  -DLLAMA_BUILD_SERVER=ON
  -DLLAMA_BUILD_APP=OFF
  -DLLAMA_BUILD_UI=OFF
  -DLLAMA_BUILD_COMMON=ON
  -DLLAMA_BUILD_MTMD=ON
)
if [[ -n "${OPENSSL_ROOT_DIR:-}" ]]; then ARGS+=("-DOPENSSL_ROOT_DIR=$OPENSSL_ROOT_DIR" -DOPENSSL_USE_STATIC_LIBS=TRUE); fi
cmake -S "$SOURCE" -B "$BUILD" "${ARGS[@]}"
cmake --build "$BUILD" --config Release --parallel "$JOBS"
cmake --install "$BUILD"
mkdir -p "$RUNTIME"
cp "$SOURCE/LICENSE" "$RUNTIME/LICENSE"
if [[ -n "${OPENSSL_LICENSE_FILE:-}" && -f "$OPENSSL_LICENSE_FILE" ]]; then cp "$OPENSSL_LICENSE_FILE" "$RUNTIME/OpenSSL-LICENSE.txt"; fi
test -x "$RUNTIME/bin/llama-server"
test -x "$RUNTIME/bin/llama-cli"
file "$RUNTIME/bin/llama-server"
"$RUNTIME/bin/llama-server" --version
printf 'Installed llama.cpp runtime: %s\n' "$RUNTIME"
