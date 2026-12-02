# ChatGPT Secure MCP Tunnel for DCP Local

Status: integration path prepared; credentials and ChatGPT workspace connection pending. This path does not use Desktop Commander Remote and does not consume its 10,000-request quota.

## Purpose

Connect ChatGPT to the DCP Local MCP endpoint on the Mac without exposing DCP Local to the public internet:

```text
ChatGPT custom MCP app
        |
OpenAI-hosted Secure MCP Tunnel
        |
tunnel-client (outbound HTTPS on the Mac)
        |
http://127.0.0.1:60776/mcp
        |
DCP Local MCP server
        |
DCP Browser Bridge / local AI resource invocation
```

OpenAI Secure MCP Tunnel is an outbound-only client. It polls OpenAI for queued MCP work, forwards JSON-RPC to the local MCP server and returns the response through the same tunnel. No inbound LAN port or public DCP endpoint is needed. The tunnel is transport only; DCP MCP token scopes remain the authorization boundary.

Official references:
- https://developers.openai.com/api/docs/guides/secure-mcp-tunnels
- https://github.com/openai/tunnel-client
- https://github.com/openai/tunnel-client/blob/master/docs/configuration.md
- https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt

## Current DCP MCP target

- Local endpoint: `http://127.0.0.1:60776/mcp`
- Current DCP Core tool registry: 47 tools.
- Browser Bridge: 12 tools, independent `browser.read` and `browser.interact` scopes.
- Local AI resource invocation: `dcp_resource_invoke`, gated by `resource.invoke`.
- Suggested first ChatGPT token scopes: `platform.read,resource.discover,resource.invoke,browser.read,browser.interact`.
- Do not grant `terminal.execute`, `filesystem.write`, `filesystem.delete`, or broad cloud administration to the first ChatGPT plugin token. Add those later only after the user approves the exact scope.

## OpenAI prerequisites

1. Create an OpenAI Platform tunnel in Platform Tunnels management and copy its full `tunnel_id`.
2. Create a restricted Runtime API key for tunnel-client. The runtime key needs Tunnels Read + Use; it is not an admin key.
3. The target ChatGPT workspace must support custom MCP apps.

Plan support from current OpenAI Help Center documentation:
- ChatGPT Business and Enterprise/Edu support custom MCP connections with full MCP tools.
- ChatGPT Pro supports custom MCP connections with read/fetch permissions only.
- Go is not listed as supporting custom MCP connections. Therefore the current Go plan cannot be assumed to support this DCP write-capable plugin. A Business or Enterprise/Edu workspace is required for full browser interaction and Local AI invocation through custom MCP.
- Custom MCP connection setup is web-only. Business workspace admins/owners create and publish apps; Enterprise/Edu admins/owners can create/test, and admins control RBAC/publishing.

## Install tunnel-client on macOS

Use the supported Homebrew distribution (the direct ZIP release is not notarized on macOS):

```bash
brew install openai/tools/tunnel-client
tunnel-client --version
tunnel-client help quickstart
```

The Homebrew formula installs the supported tunnel-client and bundled cloudflared companion.

## Configure DCP Local

Run the prepared setup script from the DCP source root:

```bash
Installers/tunnels/setup-chatgpt-secure-mcp-tunnel.sh tunnel_<32-character-id>
```

The script:
- Prompts for the Runtime API key with hidden input if no protected key file exists.
- Stores the key in DCP UserData with mode 0600.
- Creates a DCP MCP bearer token with only `platform.read`, `resource.discover`, `resource.invoke`, `browser.read`, and `browser.interact`.
- Stores the DCP token in a separate mode-0600 file.
- Creates a tunnel-client YAML profile with `file:` references; no literal secrets are written into the YAML.
- Runs `tunnel-client doctor --profile-file ... --explain` if tunnel-client is installed.
- Does not start the tunnel runtime automatically.

The generated profile forwards the `Authorization` header from the protected DCP MCP token file to the local MCP server. The OpenAI Runtime API key and DCP MCP token are different credentials and must remain separate.

Start the runtime after `doctor` passes:

```bash
tunnel-client run --profile-file "$DCP_USER_DATA_DIR/storage/tunnel-client/dcp-local.yaml"
```

Keep it running while ChatGPT discovers and invokes tools. The local health/admin endpoint is loopback-only at `127.0.0.1:60779`.

## Connect in ChatGPT

In a supported Business or Enterprise/Edu workspace:
1. Open Plugins.
2. Select +, then Add custom MCP server.
3. Enter a name such as DCP Local.
4. Under Connection, choose Tunnel.
5. Select the matching tunnel or enter the exact `tunnel_id`.
6. Configure authentication as required by the workspace.
7. Review the risk warning and create the plugin.
8. Review discovered tools and test `dcp_browser_status`, then a safe Local AI resource invocation.

ChatGPT may ask for confirmation before write/modify actions based on app permissions and action context. DCP still enforces its own token scopes.

## Operational constraints

- The DCP Local PHP/MCP server must be running on the Mac.
- tunnel-client must remain running and healthy; check `tunnel-client doctor`, `/healthz`, `/readyz`, and the local `/ui`.
- Do not expose port 60776 or 60779 to LAN/public interfaces.
- Do not put Runtime API keys or DCP bearer tokens in shell arguments, YAML literals, screenshots, chat messages or logs. Use protected `file:` references.
- The tunnel-client process is independent of DCP Browser Bridge and DCP Cloud Agent Gateway. It is a ChatGPT transport adapter only.
- This does not replace the DCP Agent Gateway for Instinct or other browser agents.
- Tunnel creation, runtime-key creation, ChatGPT workspace linking, and publishing remain owner actions. No Platform tunnel or secret has been created by this document.
