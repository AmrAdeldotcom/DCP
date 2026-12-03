# DCP Integration Readiness — OpenAI and Instinct

**Evidence date:** 2026-12-03
**Status:** local MCP verified; private ChatGPT tunnel prerequisites pending; public submission package and Instinct browser terminal remain in preparation.

## 1. OpenAI has two separate release tracks

### Private ChatGPT connection (first integration target)

Use the official OpenAI Secure MCP Tunnel to connect the DCP Local MCP server without exposing a public inbound endpoint:

```text
ChatGPT custom MCP app
  -> OpenAI-hosted Secure MCP Tunnel
  -> tunnel-client on Amrs-Mac-Pro (outbound HTTPS)
  -> http://127.0.0.1:60776/mcp
  -> DCP Local MCP / DCP Core
```

Official guide: https://developers.openai.com/api/docs/guides/secure-mcp-tunnels

Requirements:
- Create an OpenAI Platform tunnel and obtain its exact `tunnel_id`.
- Create a restricted Runtime API key with Tunnels Read + Use; keep it separate from the admin key used to manage tunnels.
- Associate the tunnel with both the Platform organization and the target ChatGPT workspace.
- Run `tunnel-client doctor` and keep `tunnel-client run` healthy during discovery and calls.
- In ChatGPT Web: Plugins -> + -> Add custom MCP server -> Connection: Tunnel -> select the tunnel -> configure auth -> Create as a plugin.
- Do not expose local MCP port 60776 or tunnel admin port 60779 to LAN/public interfaces.

**Workspace eligibility:** OpenAI Help Center currently lists ChatGPT Business and Enterprise/Edu for custom MCP connections and full MCP support. Pro supports custom MCP read/fetch only. Go is not listed as eligible. This user's current Go plan therefore cannot be treated as an eligible full-MCP ChatGPT test workspace. A supported Business or Enterprise/Edu workspace is required for the full ChatGPT private-plugin acceptance test.

Official plan and connection guidance: https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt

### Public OpenAI plugin directory (later publication)

Official submission guide: https://developers.openai.com/plugins/deploy/submission

- Submit a ZIP package containing the plugin manifest, MCP configuration and required review metadata.
- Public remote MCP submissions need a stable, publicly reachable HTTPS endpoint.
- Secure MCP Tunnel is for private connections and **does not support public plugin submission/distribution**.
- Complete publisher/business verification, positive and negative test cases, reviewer setup, video walkthrough and release notes.
- Submit for review; after approval the publisher chooses when to publish.
- The directory's MCP server updates and ChatGPT workspace custom-app tool snapshots have different update workflows. Workspace admins may need to refresh/review changed actions.

The private tunnel integration is the first functional test. Public listing is a separate packaging, review and publication milestone; neither is a prerequisite for starting private development on an eligible workspace.

### Desktop-only local MCP plugin (official local-execution route)

OpenAI documents a separate desktop-only plugin route for plugins that run a local stdio MCP server or require local execution:
https://developers.openai.com/plugins/deploy/desktop-only

- Desktop-only plugins run on the user's computer, show a Desktop only badge, install from the ChatGPT desktop app, and are usable only in threads running locally.
- Local MCP submissions are currently limited to approved partners. DiGiPL's submitting Platform organization must be allowlisted by OpenAI before submitting a local MCP package.
- The package uses a root `mcp.json` stdio server entry; local MCP configuration is excluded from ordinary ZIP submissions unless the organization is approved.
- This is the closest official product path to a native DCP Local plugin that launches a local MCP host, rather than forwarding through Cloud.
- DCP source already contains a stdio host at `platform/plugins/tools/mcp-host/server.php`; the integrated platform test suite verifies its DCP Core identity, full tool registry, terminal tool, memory tools and approval-required task creation. It is not yet packaged, allowlisted, installed or connected to ChatGPT.

The two official private/public routes therefore remain:
1. Private custom MCP through Secure MCP Tunnel on an eligible ChatGPT workspace.
2. Public desktop-only local MCP plugin after OpenAI partner allowlisting and desktop package review.

## 2. Verified DCP Local state

- Local DCP HTTP MCP endpoint: `127.0.0.1:60776/mcp`.
- Unauthenticated initialize request correctly returns HTTP 401.
- A temporary, read-only scoped token successfully completed MCP initialize and `tools/list` (HTTP 200); server identity: `DCP Core MCP`, version `1.0.1-beta.101`.
- Read-only profile exposed 20 tools, including `dcp_get_status`, `dcp_fs_read`, `dcp_fs_list` and browser status/snapshot tools. `dcp_terminal_execute` was absent as intended.
- A harmless `dcp_get_status` tool call returned successfully.
- The temporary token was revoked immediately after the smoke test.
- `tunnel-client` 0.0.21 is installed and its quickstart/doctor CLI is available.
- No Platform tunnel ID, Runtime API key, tunnel profile or active tunnel process exists yet. No credential was created or requested by this session.

The existing DCP Cloud Connector package (0.2.2) is a read-only Cloud connector. It is not the DCP Local terminal integration and must not be represented as such.

## 3. Instinct — supported boundary

Official product site: https://instinct.com/
Official Terms: https://instinct.com/terms
Official Privacy Policy: https://instinct.com/privacy-policy

The public Instinct site describes a personal assistant reached by text or call that can use a phone and computer. As of this evidence date, the public official site does not publish a third-party MCP endpoint, developer API or custom connector setup. Treat any claimed direct MCP/API connection as unverified until Instinct publishes or confirms it.

The official Terms (revised 2026-11-17) prohibit unauthorized automation software/bots and robot, crawler or scraper access to Instinct. DCP must not reverse-engineer Instinct, scrape its service, inject scripts into its account, or automate its private interface.

The supported DCP-side approach to evaluate is a normal, authenticated browser portal that Instinct may visit using its own supported browser capability, if the user's account and product experience permit it. This is a browser workflow, not a vendor-supported Instinct connector. It must be tested with the owner's real account before claiming compatibility.

## 4. Instinct terminal-channel design — required before implementation

Current external-agent portal is a read-only workspace prototype. It supports workspace.list/workspace.read only; it does not provide terminal execution. Its current encrypted Cloud DB mailbox is an advisor prototype and conflicts with the fixed architecture rule that Cloud stores metadata/signaling only. Do not deploy that mailbox prototype.

The terminal channel must reuse the target-side DCP Local PTY and direct WebRTC data channel, not store commands or terminal output in Cloud:
1. External agent is a distinct actor identity, not a fake physical device.
2. A fresh device-generated rotating PIN enrolls the agent; each new session requires owner approval.
3. Owner grants Terminal/Files Full Trust explicitly and separately from workspace read, Browser or AI scopes.
4. Agent browser establishes a direct WebRTC DataChannel to DCP Local. Cloud stores only bounded SDP offer/answer signaling metadata and session/audit metadata.
5. Terminal input/output travels peer-to-peer; DCP Local executes as the logged-in OS user and enforces the grant on every operation.
6. Session lease: 24-hour absolute expiry, one-hour idle expiry; heartbeat/polling alone does not extend idle expiry.
7. Revoke, target kill switch, session expiry or grant reduction must stop the PTY and invalidate the live channel.
8. Audit actor, target, capability, time, result and duration; never log command output or secrets into Cloud audit metadata.
9. Direct P2P is the only current transport. No TURN/relay fallback is deployed. Network restrictions/NAT may prevent connection; do not claim reliability until tested across separate networks and an approved encrypted relay exists.

The existing physical-device WebRTC terminal path already uses Cloud signaling only and the target's Terminal Full Trust check. External-agent identity/session authorization must be added independently; a physical-device pairing scope must never be silently reused for an external AI agent.

## 5. Acceptance gates

### OpenAI private plugin
- [x] Local MCP endpoint responds with bearer-token authentication.
- [x] Read-only token lists only the intended 20 tools.
- [x] Harmless local MCP status call succeeds.
- [x] Temporary test token revoked.
- [x] tunnel-client installed and CLI verified.
- [ ] Owner creates Platform tunnel and restricted Runtime API key in the secure Platform UI.
- [ ] Tunnel is associated with the intended ChatGPT workspace and Platform organization.
- [ ] Eligible Business or Enterprise/Edu workspace creates the private DCP Local plugin.
- [ ] ChatGPT discovers tools and completes a safe read test.
- [ ] Terminal execution is added only after explicit owner grant and end-to-end approval/revocation tests.

### Instinct
- [x] Official public product and terms reviewed.
- [x] Current DCP browser portal prototype and its read-only boundary inspected.
- [ ] Replace Cloud DB message mailbox with direct P2P signaling/DataChannel for agent operations.
- [ ] Add external-agent Terminal Full Trust grant and target-side enforcement.
- [ ] Run a real browser-session test with the owner's Instinct account; do not automate Instinct's private UI.
- [ ] Verify session expiry, idle timeout, revoke, kill switch and cross-network connectivity.

### Public directory
- [ ] Package the public MCP server and review metadata.
- [ ] Provide a stable public HTTPS endpoint separate from the private tunnel.
- [ ] Complete publisher verification, automated checks and OpenAI review.
- [ ] Publish only after approval and owner review.
