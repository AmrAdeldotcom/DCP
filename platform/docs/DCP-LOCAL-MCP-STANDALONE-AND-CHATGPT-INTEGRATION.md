# DCP Local — Standalone MCP and ChatGPT Integration

Status: implementation in progress; local Mac MCP-to-llama.cpp invocation verified. This document distinguishes local proof from remote/tunnel deployment.

## Owner objective
DCP Local must be a first-party, standalone DCP capability broker. It must not depend on Desktop Commander Remote (DC) and must not consume DC's account request quota. DCP Local must expose scoped DCP operations and locally hosted AI models to authorized MCP clients. A future ChatGPT app/plugin should be able to reach the user's machine without DC.

## Current implementation facts
- DCP Core MCP already exists as a first-party MCP server with STDIO and HTTP transport.
- HTTP endpoint: `POST /mcp`, currently loopback-only on the DCP local service (default app API port 60776).
- Authentication: owner-created MCP bearer tokens; only SHA-256 token hashes are stored in the DCP database. Token management currently uses `platform/bin/mcp-token.php` and `mcp-token-revoke.php`.
- The local MCP endpoint increments the DCP Local usage analytics counter (`service=dcp-local`); it does not call DesktopCommanderUsageService and has no DC quota dependency.
- The DCP Local runtime remains usable when DC is absent. DC can remain an optional execution connector, not a prerequisite for DCP Core MCP.
- Token capabilities are granular. Added resource scopes: `resource.discover`, `resource.invoke`, `resource.manage`, `resource.share`. Resource invocation resolves provider credentials only through the owner's encrypted local provider vault.
- Added a separate `terminal.safe-read` scope mapped to `terminal.read`; reading an existing interactive terminal session does not require the broad `terminal.execute` grant.
- MCP schema validation now accepts JSON booleans as booleans (and rejects strings masquerading as booleans).
- DCP Local MCP status now reports the bundled llama.cpp runtime rather than probing Ollama, which is not the primary DCP Local inference runtime.

## Verified on the Mac — 2026-12-02
- DCP Local app/API health was restored by launching the canonical DCP app.
- Bundled llama.cpp started through DCP Local's `POST /api/local-ai/start` flow. It selected `gemma3:1b` and returned a loopback endpoint on an available port; provider record `prv_44e082c7a5b399fb` was synchronized. The model is the existing local GGUF file, not a downloaded replacement.
- Registered owner-local resource `res_b3e1fbbe04a0ccafdb7a2cd4`, named `Mac Local AI — Gemma 3 1B`, with `invoke` operation and secret reference `provider:prv_44e082c7a5b399fb`. No API key or credential material was copied into resource metadata.
- Direct DcpResourceInvocationService invocation completed and returned `RESOURCE_DIRECT_OK`.
- Authenticated DCP Core MCP HTTP initialize/tools/list and a resource invocation completed and returned `RESOURCE_MCP_OK`. The short-lived test MCP bearer token was revoked after the test.
- Full PHP test suite passed after the resource-scope, boolean-schema, terminal-read-scope and MCP status changes; exact latest run is recorded in MemoryVault session-011.
- Mac-to-Ubuntu SSH key authentication works with the explicit lab key path. The configured SSH alias did not select the same key successfully. A temporary reverse SSH tunnel was not opened; the development environment blocked that tunnel operation. Therefore Ubuntu-to-Mac MCP/local-AI E2E remains unverified and is an owner-assisted next test.
- Current local AI resource is registered in DCP Local for continued testing; no provider secret is exposed.

## Token scope model
Use the minimum scope set needed for each client:
- Read DCP status: `platform.read`
- Discover owner resources: `resource.discover`
- Invoke a selected AI resource: `resource.invoke`
- Register/change resource inventory: `resource.manage`
- Grant/revoke resource sharing: `resource.share`
- Read terminal session output: `terminal.safe-read` (mapped to `terminal.read`)
- Start/write/stop terminal sessions or execute commands: `terminal.execute`
- Filesystem read/write/delete scopes remain separate.

Do not give `resource.manage`, `resource.share`, `terminal.execute` or filesystem write scopes to an agent merely to let it chat with a local model. Do not include a reusable bearer token in a URL or commit it to the repository. Revoke test tokens.

## ChatGPT-specific integration path (optional adapter)
OpenAI provides Secure MCP Tunnel for connecting a private local MCP server to supported OpenAI products:
- Run the official `tunnel-client` inside the same trusted machine/network as DCP Local.
- The client makes outbound HTTPS connections to OpenAI; DCP's local MCP endpoint remains loopback/private and no inbound firewall port is required.
- Requires a Platform `tunnel_id`, a restricted runtime API key, and the MCP server reachable locally by HTTP or stdio.
- Configure the tunnel client to reach DCP Local's loopback `/mcp` endpoint and use a dedicated DCP bearer token with only the necessary scopes.
- The tunnel is a transport adapter for OpenAI products only. It does not replace the DCP Agent Gateway and does not provide a generic connection for Instinct or arbitrary AI agents.
- Documented default limits: 600 MCP requests/minute per tunnel ID and calling application ID, 10 MiB serialized request/response envelope, and 120-second request deadline. This is not DC's 10,000-request quota, but is still rate-limited and requires Platform organization permissions.
- Official docs: https://developers.openai.com/api/docs/guides/secure-mcp-tunnels and https://developers.openai.com/api/docs/guides/custom-mcp-server.

### ChatGPT plan/workspace limitation
Current OpenAI Help Center documentation says custom MCP server connections and full MCP support on ChatGPT web are available for Business and Enterprise/Edu; Pro can connect with read/fetch permissions only. Go is not listed as supporting private custom MCP server connections. Therefore do not promise a usable private write-capable DCP ChatGPT plugin on the owner's current Go plan. Build and verify DCP's MCP server independently, and keep the OpenAI tunnel adapter optional until the target workspace supports custom MCP apps.
Official availability page: https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt.

Secure MCP Tunnel is for private testing/connection to supported OpenAI products; it does not itself satisfy public plugin submission/distribution. A public plugin requires a stable publicly reachable HTTPS MCP endpoint/proxy, appropriate authentication (including OAuth 2.1 where user auth is needed), and submission/review. Do not deploy a public proxy or Cloud relay without owner approval.

## Generic Agent / Instinct path (DCP-owned)
- Instinct and other browser-capable agents must use DCP Agent Gateway, not the OpenAI tunnel.
- The stable invite URL is only a locator. Agent presents a fresh device PIN, receives explicit owner approval, becomes a distinct `external_ai_agent` principal and receives session-scoped capabilities.
- DCP Local remains the target-side authorization point. The external agent's Browser, Local AI, Terminal, and Task/Agent scopes are independent and runtime-revocable.
- Use DCP's authenticated outbound session and P2P/relay design. No raw public MCP port, no unauthenticated localhost endpoint, and no public CDP debugging port.
- Cloud is signaling/control plane only unless separately deployed encrypted relay is independently verified.

## Next verification gates
1. Verify the MCP HTTP token generator's default scopes in an isolated temporary UserData profile; ensure default grants do not include full terminal execution or write.
2. Verify live `dcp_get_status` returns correct llama.cpp installed/online/model fields.
3. On Ubuntu, install only approved DCP Local prerequisites; do not use DC as the runtime transport.
4. Establish the approved DCP Local outbound session from Ubuntu to the Mac; then call `dcp_resource_discover` and `dcp_resource_invoke` from Ubuntu against the Mac-owned local model and verify correlated results.
5. Validate the official OpenAI Secure MCP Tunnel adapter only if the owner has Platform tunnel permissions and a ChatGPT workspace that supports custom MCP.
6. Keep Cloud deployment, API secrets, public proxy, relay, commits and releases behind explicit owner approval.


## OpenAI Secure MCP Tunnel upstream review (2026-12-02)
- Official upstream repository: https://github.com/openai/tunnel-client; Apache-2.0 license.
- Latest public release observed during this review: v0.0.21 (2026-11-14). Release archives cover macOS, Linux and Windows amd64/arm64. Verify release checksums/provenance and inspect exact release documentation before installation.
- macOS supported installation is the official Homebrew tap: `brew install openai/tools/tunnel-client`. Directly downloaded macOS ZIPs are not notarized; do not bypass Gatekeeper with xattr/spctl/Open Anyway.
- The tunnel client is a separate optional OpenAI transport; it does not call Desktop Commander Remote and does not consume the DC connector's 10,000-request allowance. It does have its own documented rate/size/deadline limits above.
- For this DCP integration the MCP server uses static bearer tokens, so configure the tunnel client with OAuth discovery disabled as documented by upstream (after validating exact config schema for the selected version). Do not put token material in argv, repository files or MemoryVault.
- No tunnel-client binary was installed, no Platform tunnel was created, and no OpenAI runtime key was created. The owner must supply/authorize Platform tunnel and ChatGPT workspace access before this optional adapter can be connected.


## DCP Browser Bridge local integration — 2026-12-02
- Added `platform/browser-bridge/server.js` and pinned `playwright-core@1.65.2` (Apache-2.0) in a private Node package. No Chromium binary downloaded; uses installed Google Chrome.
- Added `app/Services/DcpBrowserBridgeService.php`. DCP Local starts the Node adapter on demand and persists an encrypted internal bridge token plus PID/profile metadata in `UserData/<OS>/storage/runtime/dcp-browser-bridge.json`. Node binds only to loopback port 60778. A parent-PID watchdog and authenticated shutdown endpoint stop the adapter with DCP lifecycle. No raw CDP port is exposed.
- DCP Core MCP now exposes 12 Browser tools: `dcp_browser_status`, `launch`, `tabs`, `navigate`, `snapshot`, `click`, `fill`, `type`, `press`, `screenshot`, `close`, `shutdown`. Token scopes are independent `browser.read` and `browser.interact`; read-only tokens cannot see/call interaction tools.
- Added loopback port 60778 to `config/ports.json` as on-demand. Added native MCP image content handling for screenshots.
- Browser security: isolated DCP-managed Chrome profile, HTTP/HTTPS only, private/local destinations blocked by default, query/hash stripped from returned URLs, all textbox values hidden in accessibility snapshots, known credential/verification/payment fields masked in screenshots, password/OTP/payment fields blocked from agent fill/type, downloads disabled, no arbitrary JS/eval tool, no public CDP endpoint.
- Mac E2E through DCP MCP HTTP passed across separate requests: status -> launch -> status running -> navigate example.com HTTP 200 -> accessibility snapshot -> screenshot native image block (PNG) -> tabs -> close -> shutdown. Encrypted state file was removed and port 60778 released after shutdown.
- Separate local STDIO prototype tested accessible fill/click and blocked a password-type field. The one-time-code field is blocked in source by autocomplete and sensitive-name checks; its runtime attempt was not completed due sensitive-input tool guard. Snapshot redaction and screenshot capture were exercised.
- Dedicated profile created at `UserData/macOS/browser/profiles/agent-default` (about 8.5 MB). It is empty of owner account sessions; no Muse.ai/WordPress login or credential entry was performed.
- Latest full platform suite after Browser Bridge integration: PASS, exit 0, runtime 13.58 seconds. Full suite log is `/tmp/dcp-task014-browser-suite.log` on the Mac; copy into MemoryVault session record.
- Browser Bridge is local Mac MVP only. Ubuntu/Windows Node+Chromium prerequisites, installer wiring, remote Agent Gateway/browser sessions, runtime grant sync/revoke, owner OTP handoff, uploads/downloads, OCR and standalone DiGiPL Chromium remain pending.


## ChatGPT Secure MCP Tunnel preparation — 2026-12-02
- Installed official OpenAI `tunnel-client` through Homebrew on the Mac, version `0.0.21`; also installed its Homebrew-managed cloudflared companion. Verified CLI version, quickstart help, sample profiles, doctor help and `--profile-file` support. Tunnel runtime was NOT started.
- Added `Installers/tunnels/setup-chatgpt-secure-mcp-tunnel.sh` and `platform/docs/CHATGPT-SECURE-MCP-TUNNEL.md`. The setup script prompts for OpenAI Runtime API key using hidden input, stores it as a mode-0600 local file, generates a separate DCP MCP token with least-privilege scopes `platform.read,resource.discover,resource.invoke,browser.read,browser.interact`, stores it separately mode 0600, and generates a tunnel-client profile using `file:` references. It does not start the tunnel.
- Profile forwards tunnel-client to `http://127.0.0.1:60776/mcp` with DCP bearer token from protected file; local health/admin bind is 127.0.0.1:60779. No public DCP listener or DC dependency.
- No OpenAI Platform tunnel ID, Runtime API key, DCP ChatGPT token or tunnel profile was created. Owner must create the Platform tunnel and restricted Runtime key, then run setup script. The script has bash syntax check PASS only; doctor cannot be run until real credentials exist.
- Current OpenAI Help Center docs: Business and Enterprise/Edu support full custom MCP tools; Pro supports read/fetch only; Go is not listed as supporting custom MCP. User currently has Go, so a write-capable ChatGPT plugin requires Business or Enterprise/Edu workspace. This does not block DCP Local MCP use by other MCP clients/Codex.
- ChatGPT tunnel is a separate adapter from the generic DCP Agent Gateway for Instinct/other browser agents. It is intended to remove Desktop Commander Remote quota dependency for ChatGPT access.
