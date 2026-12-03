#!/usr/bin/env bash
set -euo pipefail
umask 077

ROTATE_TOKEN=0
TUNNEL_ID=""
for arg in "$@"; do
  case "$arg" in
    --rotate-token) ROTATE_TOKEN=1 ;;
    tunnel_*) TUNNEL_ID="$arg" ;;
    *) echo "Usage: $0 [tunnel_id] [--rotate-token]" >&2; exit 2 ;;
  esac
done

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
PLATFORM_DIR="${DCP_PLATFORM_DIR:-$REPO_ROOT/platform}"
PHP_BIN="${PHP_BIN:-$(command -v php || true)}"
if [[ -z "$PHP_BIN" ]]; then echo "PHP CLI is required." >&2; exit 2; fi
if [[ ! -f "$PLATFORM_DIR/bin/mcp-token.php" ]]; then echo "DCP MCP token generator not found under $PLATFORM_DIR." >&2; exit 2; fi

USER_DATA_DIR="${DCP_USER_DATA_DIR:-$("$PHP_BIN" -r '$c=require $argv[1]; echo $c["user_data"]??"";' "$PLATFORM_DIR/config/app.php")}"
STORAGE_DIR="${DCP_STORAGE_DIR:-$("$PHP_BIN" -r '$c=require $argv[1]; echo $c["storage"]??"";' "$PLATFORM_DIR/config/app.php")}"
if [[ -z "$USER_DATA_DIR" || -z "$STORAGE_DIR" ]]; then echo "Unable to resolve DCP UserData/storage paths." >&2; exit 2; fi

if [[ -z "$TUNNEL_ID" ]]; then
  read -r -p "OpenAI Platform tunnel ID: " TUNNEL_ID
fi
if [[ ! "$TUNNEL_ID" =~ ^tunnel_([a-z0-9]{32}|[a-z0-9]{4}_[a-z0-9]{32})$ ]]; then
  echo "Invalid tunnel ID format. Copy the complete tunnel_... ID from OpenAI Platform." >&2
  exit 2
fi

SECRET_DIR="$STORAGE_DIR/secrets"
PROFILE_DIR="$STORAGE_DIR/tunnel-client"
LOG_DIR="$STORAGE_DIR/logs"
RUNTIME_DIR="$STORAGE_DIR/runtime"
mkdir -p "$SECRET_DIR" "$PROFILE_DIR" "$LOG_DIR" "$RUNTIME_DIR"
chmod 700 "$SECRET_DIR" "$PROFILE_DIR" "$RUNTIME_DIR"

RUNTIME_KEY_FILE="$SECRET_DIR/openai-tunnel-runtime.key"
MCP_TOKEN_FILE="$SECRET_DIR/openai-mcp-token"
MCP_TOKEN_ID_FILE="$SECRET_DIR/openai-mcp-token.id"
TUNNEL_ID_FILE="$PROFILE_DIR/tunnel-id"
PROFILE_FILE="$PROFILE_DIR/dcp-local.yaml"

if [[ ! -s "$RUNTIME_KEY_FILE" ]]; then
  printf "OpenAI Runtime API key (input hidden): "
  IFS= read -r -s RUNTIME_KEY
  printf '\n'
  if [[ -z "$RUNTIME_KEY" ]]; then echo "Runtime API key cannot be empty." >&2; exit 3; fi
  printf '%s' "$RUNTIME_KEY" > "$RUNTIME_KEY_FILE"
  unset RUNTIME_KEY
  chmod 600 "$RUNTIME_KEY_FILE"
else
  echo "Reusing existing protected Runtime API key file: $RUNTIME_KEY_FILE"
fi

if [[ "$ROTATE_TOKEN" -eq 1 && -s "$MCP_TOKEN_ID_FILE" ]]; then
  OLD_ID="$(cat "$MCP_TOKEN_ID_FILE")"
  "$PHP_BIN" "$PLATFORM_DIR/bin/mcp-token-revoke.php" "$OLD_ID" >/dev/null
  rm -f "$MCP_TOKEN_FILE" "$MCP_TOKEN_ID_FILE"
fi

if [[ ! -s "$MCP_TOKEN_FILE" || ! -s "$MCP_TOKEN_ID_FILE" ]]; then
  MCP_SCOPES="${DCP_MCP_SCOPES:-platform.read,terminal.safe-read,filesystem.read,resource.discover,resource.invoke,memory.read,browser.read}"
  TOKEN_OUTPUT="$("$PHP_BIN" "$PLATFORM_DIR/bin/mcp-token.php" "ChatGPT Secure MCP Tunnel" "$MCP_SCOPES")"
  TOKEN_ID="$(printf '%s\n' "$TOKEN_OUTPUT" | sed -n 's/^ID: *//p' | head -n 1)"
  MCP_TOKEN="$(printf '%s\n' "$TOKEN_OUTPUT" | sed -n 's/^Bearer token: *//p' | head -n 1)"
  unset TOKEN_OUTPUT
  if [[ -z "$TOKEN_ID" || -z "$MCP_TOKEN" ]]; then echo "DCP MCP token generation failed." >&2; exit 4; fi
  printf '%s' "$MCP_TOKEN" > "$MCP_TOKEN_FILE"
  printf '%s' "$TOKEN_ID" > "$MCP_TOKEN_ID_FILE"
  unset MCP_TOKEN
  chmod 600 "$MCP_TOKEN_FILE" "$MCP_TOKEN_ID_FILE"
else
  echo "Reusing existing DCP MCP token (ID $(cat "$MCP_TOKEN_ID_FILE"))."
fi

printf '%s\n' "$TUNNEL_ID" > "$TUNNEL_ID_FILE"
chmod 600 "$TUNNEL_ID_FILE"

if [[ -f "$PROFILE_FILE" ]]; then
  cp -p "$PROFILE_FILE" "$PROFILE_FILE.backup.$(date +%Y%m%d%H%M%S)"
fi

cat > "$PROFILE_FILE" <<EOF
config_version: 1
control_plane:
  tunnel_id: $TUNNEL_ID
  api_key: file:$RUNTIME_KEY_FILE
health:
  listen_addr: 127.0.0.1:60779
  url_file: $RUNTIME_DIR/tunnel-client-health-url
log:
  level: info
  format: json
  file: $LOG_DIR/tunnel-client.log
admin_ui:
  open_browser: false
mcp:
  server_urls:
    - channel: main
      url: http://127.0.0.1:60776/mcp
  extra_headers:
    Authorization: file:$MCP_TOKEN_FILE
  startup_wait_timeout: 60s
  max_concurrent_requests: 10
EOF
chmod 600 "$PROFILE_FILE"

echo "DCP ChatGPT Secure MCP Tunnel profile created."
echo "Profile: $PROFILE_FILE"
echo "Runtime key: protected file (not printed)"
echo "DCP MCP token: protected file (not printed); newly created with the selected scopes or reused unchanged."
echo "Local MCP target: http://127.0.0.1:60776/mcp"
echo "No tunnel runtime was started."

if command -v tunnel-client >/dev/null 2>&1; then
  echo "Running tunnel-client doctor..."
  MCP_OAUTH_DISCOVERY=disabled tunnel-client doctor --profile-file "$PROFILE_FILE" --explain
  echo "When doctor passes, start with:"
  echo "  MCP_OAUTH_DISCOVERY=disabled tunnel-client run --profile-file '$PROFILE_FILE'"
else
  echo "Install tunnel-client with: brew install openai/tools/tunnel-client"
  echo "Then validate with: tunnel-client doctor --profile-file '$PROFILE_FILE' --explain"
fi

echo "After the runtime is ready, create the ChatGPT custom MCP app using Connection: Tunnel and this tunnel ID."
