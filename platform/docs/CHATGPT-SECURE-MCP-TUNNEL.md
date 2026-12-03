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
- Current DCP Core full-profile tool registry: 56 tools.
- Browser Bridge: 12 tools, independent `browser.read` and `browser.interact` scopes.
- Local AI resource invocation: `dcp_resource_invoke`, gated by `resource.invoke`.
- Default first ChatGPT token scopes are read-first: `platform.read,terminal.safe-read,filesystem.read,resource.discover,resource.invoke,memory.read,browser.read`.
- The default excludes browser interaction, terminal execution, filesystem write/delete, process termination, pairing administration and connection signaling. Add only the exact extra scope after owner approval, using `DCP_MCP_SCOPES` when running the setup script.

## OpenAI prerequisites

1. Create an OpenAI Platform tunnel in Platform Tunnels management and copy its full `tunnel_id`. Associate it with both the Platform organization and the target ChatGPT workspace; a tunnel attached only to a Platform organization may not appear in the ChatGPT connector picker.
2. Create a restricted Runtime API key for tunnel-client with Tunnels Read + Use. This is the long-lived daemon key, not an admin key.
3. Tunnel creation/editing requires Tunnels Read + Manage and a separate Platform admin key. Use that admin key only for tunnel management; never put it in the long-lived runtime profile.
4. The target ChatGPT workspace must support custom MCP apps and grant the operator permission to create/use them.

Plan support from current OpenAI Help Center documentation:
- The current OpenAI Help Center lists ChatGPT Business and Enterprise/Edu for custom MCP server connections and full MCP support. Go is not listed as eligible. Do not infer eligibility from Platform tunnel access; ChatGPT workspace access is a separate permission gate.
- The owner’s current Go plan is not eligible for the documented ChatGPT custom MCP connection path. Use a Business or Enterprise/Edu workspace, with its admin/owner enabling custom MCP apps, before treating the ChatGPT integration as available.
- Custom MCP connection setup is web-only (not available for setup from ChatGPT mobile). Business workspace admins/owners create and publish apps; Enterprise/Edu admins/owners can create/test, and admins control RBAC/publishing.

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
- Creates a DCP MCP bearer token using `DCP_MCP_SCOPES` (or the safe read-first default: `platform.read,terminal.safe-read,filesystem.read,resource.discover,resource.invoke,memory.read,browser.read`).
- Stores the DCP token in a separate mode-0600 file.
- Creates a tunnel-client YAML profile with `file:` references; no literal secrets are written into the YAML.
- Runs `tunnel-client doctor --profile-file ... --explain` if tunnel-client is installed.
- Does not start the tunnel runtime automatically.

The generated profile forwards the `Authorization` header from the protected DCP MCP token file to the local MCP server. The OpenAI Runtime API key and DCP MCP token are different credentials and must remain separate.

Start the runtime after `doctor` passes:

```bash
MCP_OAUTH_DISCOVERY=disabled tunnel-client run --profile-file "$DCP_USER_DATA_DIR/storage/tunnel-client/dcp-local.yaml"
```

Keep it running while ChatGPT discovers and invokes tools. The local health/admin endpoint is loopback-only at `127.0.0.1:60779`.

## Connect in ChatGPT

In a supported Business or Enterprise/Edu workspace that is associated with the Platform organization owning the tunnel:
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
- Tunnel creation, runtime-key creation, ChatGPT workspace association, and publishing remain owner actions. No Platform tunnel or secret has been created by this document.
- Current tunnel-client CLI distinguishes runtime credentials (Tunnels Read + Use) from tunnel-management credentials (Tunnels Read + Manage plus Platform admin-key permission). Keep these keys separate.


## Session 049 runtime update — 2026-12-03

- Confirmed `tunnel-client` 0.0.21 is installed at `/usr/local/bin/tunnel-client`; the DCP Local HTTP MCP service is listening only on `127.0.0.1:60776`.
- The setup script now defaults to a read-first DCP token and explicitly disables OAuth discovery for the static bearer-token MCP target. `DCP_MCP_SCOPES` allows the owner to deliberately select additional scopes; dangerous write/execute/cloud-admin scopes are not in the default.
- No Platform tunnel ID or restricted Runtime API key exists in DCP UserData yet. Do not start a fake/demo tunnel or create credentials without the owner’s Platform authorization.
- ChatGPT tunnel connection remains pending until the owner provisions a tunnel ID and a Runtime API key with Tunnels Read + Use, and the target ChatGPT workspace supports custom MCP apps.


## Session 050 CLI and eligibility verification — 2026-12-03

- Local tunnel-client version: 0.0.21.
- Verified tunnel-client help quickstart, doctor --help, run --help, init --help, and admin tunnels create/get --help directly from the installed binary.
- The current CLI supports YAML api_key: file:..., MCP extra_headers with file references, MCP_OAUTH_DISCOVERY=disabled, doctor --profile-file, and run --profile-file.
- Tunnel creation requires an admin key and at least one organization or workspace ID. The target ChatGPT workspace must be attached to the tunnel; runtime operators need Tunnels Read + Use. Tunnel managers need Tunnels Read + Manage.
- OpenAI Help Center currently lists Business and Enterprise/Edu for ChatGPT custom MCP connections; Go is not listed as eligible.
- No tunnel was created, no runtime key was requested, and no tunnel process was started. The DCP Local token remains scoped and separate from the Platform runtime key.
