# DCP Connector — Platform readiness matrix

Status date: 2026-12-03. This document distinguishes provider-documented connection requirements from DCP implementation status. A successful custom connection is not the same as inclusion in a provider's curated directory or verified marketplace.

## OpenAI / ChatGPT

### Documented connection requirements

- A remote MCP server must be reachable from the public internet over HTTPS. ChatGPT custom MCP connections use the server URL and discover the server's tools.
- For authenticated MCP servers, implement the MCP OAuth authorization model: OAuth 2.1 authorization-code flow with PKCE `S256`, protected-resource metadata, authorization-server metadata, correct issuer/audience/expiry/scope validation, and refresh-token support.
- Advertise `offline_access` (or the provider-equivalent refresh capability) and issue refresh tokens. ChatGPT warns that without this, users may need to reauthenticate when the original access token expires.
- Support either Dynamic Client Registration (DCR) or Client ID Metadata Documents (CIMD), following the exact client-identification flow selected by ChatGPT. Do not assume ChatGPT always performs DCR.
- ChatGPT presents an OpenAI-managed client certificate for MCP connections; mTLS verification and/or OpenAI's published egress IP allowlisting can be added as defense in depth. Do not use machine-to-machine client credentials as the user authorization flow; ChatGPT's documented custom OAuth flow does not support that grant.
- Responses API clients use `server_url`; the legacy `connector_id` path is deprecated for models released after 2026-09-01.
- ChatGPT custom MCP connections and full MCP are available on Business and Enterprise/Edu web workspaces. Pro custom MCP access is limited to read/fetch; mobile custom MCP connections are not supported in the documented workflow.

### DCP status

- Public HTTPS domain: deployed (`https://dcp.digipl.com`).
- `/mcp`: placeholder only; returns HTTP 503 `mcp_not_enabled`.
- OAuth discovery, PKCE, DCR/CIMD, token exchange/refresh/revoke: not implemented.
- MCP tools and tool annotations: not implemented on the official host.
- OpenAI certificate/IP verification: not implemented.
- MCP Inspector and ChatGPT end-to-end tests: not run.

## Anthropic / Claude

### Documented connection requirements

- Claude custom connectors use a remote MCP server URL, including the exact path (for example `/mcp`).
- The server must be publicly reachable from Anthropic's cloud IP ranges on standard HTTPS port 443. A private VPN-only endpoint or a non-standard port is not sufficient for cloud connectors.
- OAuth client selection can use Claude's published identity, automatic registration, or a developer-registered OAuth client. If using your own OAuth client, register `https://claude.ai/api/mcp/auth_callback` as the redirect URI.
- The connector can be configured for sign-in now, sign-in when needed, or no sign-in. For DCP, user-specific device access must require sign-in and scoped consent.
- Custom remote MCP connectors are documented for Claude Free, Pro, Max, Ultra, Team and Enterprise, subject to plan-specific limits and workspace policy.

### DCP status

- Domain and standard HTTPS port: available.
- `/mcp` and OAuth callback flow: not implemented.
- Anthropic egress allowlist / client identity validation: not implemented.
- Claude custom connector test: not run.

## Google Gemini

### Gemini Apps — consumer Connected Apps

- A user can add a custom app by entering an MCP server URL in Gemini Connected Apps.
- The custom MCP server must follow the standard MCP specifications.
- If the server does not support Dynamic Client Registration, Gemini exposes an advanced configuration path for credentials.
- Current published consumer availability is limited by region, account type, activity settings and language. Google's help page currently states US-only eligibility for personal Google Accounts, English-only custom apps, and web-based setup. Do not promise availability to all DCP customers in Egypt or other regions.

### Gemini Enterprise — Business edition

- The custom MCP server must be publicly reachable over HTTPS.
- Streamable HTTP is supported; legacy SSE transport is not supported.
- OAuth 2.0 can be configured with a public identity provider. `offline_access` is a common scope where refresh tokens are needed.
- The server URL commonly ends with `/mcp`. Custom domains should not assume Google's automatic Cloud Run service-agent identity header; that behavior is documented for default `*.run.app` endpoints.

### Gemini API / Managed Agents

- Google's Managed Agents documentation describes direct remote MCP server integration. This is a developer API surface distinct from the Gemini consumer Connected Apps workflow.

### DCP status

- Public HTTPS domain: deployed.
- Streamable HTTP `/mcp`: not implemented.
- OAuth 2.0 authorization server and refresh tokens: not implemented.
- Gemini consumer/Enterprise/Managed Agents tests: not run.

## Shared DCP requirements before any public listing

1. Implement Streamable HTTP at `/mcp` with JSON-RPC, initialization/version negotiation, `tools/list`, `tools/call`, `ping`, structured errors and bounded request execution.
2. Implement OAuth 2.1/PKCE, metadata discovery, DCR and CIMD compatibility, refresh and revocation, strict issuer/audience/scope checks and tenant isolation.
3. Keep all filesystem/process execution inside DCP Local. Cloud stores only coordination metadata and short-lived encrypted request/result buffers; never store shell command plaintext, file contents, private keys or PTY output beyond the short result TTL.
4. Define per-tool safety annotations and schemas. Start read-only; require explicit grants and local confirmation for write/process actions.
5. Implement rate limiting, replay protection, nonce/TTL validation, device kill switch, audit retention and automated cleanup.
6. Publish reviewed Privacy Policy, Terms, support contact, setup documentation, architecture/security overview, at least three practical examples, branding assets and a controlled demo account with a pre-paired test device.
7. Test every tool with MCP Inspector and then independently with ChatGPT, Claude and Gemini surfaces that support custom MCP. Record the client/version, auth mode, redirect URI, transport and test results.
8. Treat curated-directory or verified-marketplace inclusion as a separate provider review process. Do not claim approval merely because a user can add a custom MCP URL.

## Current release boundary

The deployed Phase 1 Cloud portal supports accounts, device inventory, pairing requests, usage counters, CMS, the consent-only public map and the PIN-protected read-only browser workspace gateway. It does **not** expose a production MCP server, OAuth authorization server, arbitrary shell, remote PTY or web terminal. The `/instinct` browser fallback currently supports only owner-approved `workspace.read`.

## DC16 staging note — not yet a provider-ready release

The DC16 workspace adds a monthly usage-snapshot endpoint for account-linked devices and a dashboard aggregate across those devices. This is an operational portal feature, not an MCP capability. Its additive database migration and production deployment are still pending. It does not change the OAuth/MCP readiness status above.

The responsive device UI, nine core dashboard locales and file-cache/polling optimizations also do not satisfy provider authentication or marketplace review requirements. The current production host must not be described as an official OpenAI, Claude or Gemini marketplace connector until the shared DCP requirements above are implemented and tested.

## Provider-specific publication research — 2026-12-03

The current OpenAI public Plugins directory accepts a ZIP package with a portable plugin manifest and MCP configuration. Public remote MCP submissions require a stable HTTPS endpoint, successful domain verification, an automated tool scan and review. The directory is shared by ChatGPT and Codex. For authenticated tools, OpenAI expects OAuth 2.1 with PKCE S256, protected-resource metadata, OAuth discovery and correct resource/audience binding. CIMD is preferred when available; DCR remains supported. OpenAI strongly recommends an established identity provider rather than a custom OAuth implementation.

Anthropic's MCP connector supports remote HTTP MCP servers over Streamable HTTP or SSE and OAuth bearer tokens. The Messages API connector currently focuses on tool calls; it is not the same package/submission path as OpenAI's public plugin directory.

Google's Gen AI SDK and AI Studio support MCP definitions. Gemini CLI extensions use a separate gemini-extension.json manifest with structured settings, including secure handling of sensitive settings. A ChatGPT plugin ZIP is not a substitute for the Gemini extension package.

The shared DCP architecture should therefore be one provider-neutral remote MCP server, with provider-specific packages and setup. See AI-PLATFORM-INTEGRATION-ROADMAP.md for the required tools, scopes, OAuth design and release gates.

Official references:
- OpenAI plugin submission: https://developers.openai.com/plugins/deploy/submission
- OpenAI MCP authentication: https://developers.openai.com/plugins/build/auth
- OpenAI plugin packaging: https://developers.openai.com/plugins/build/plugins
- Anthropic MCP connector: https://docs.anthropic.com/en/docs/agents-and-tools/mcp-connector
- Google AI Studio MCP support: https://developers.googleblog.com/google-ai-studio-native-code-generation-agentic-tools-upgrade/
- Gemini CLI extension settings: https://developers.googleblog.com/en/making-gemini-cli-extensions-easier-to-use/

This is research and implementation planning only. DCP's /mcp endpoint remains disabled, OAuth 2.1 and PKCE are not implemented, and no public plugin submission has been made.

## Existing private ChatGPT package to reuse

A private Plugin Creator package already exists; do not create a duplicate:

- Name: dcp-chatgpt-connector
- Display name: DCP – Desktop Commander
- Version: 0.1.0
- Plugin ID: plugins_6b1031f4ced48191873de9e1d3c6073a
- Scope/discoverability: personal, private
- Current MCP URL: https://dcp.digipl.com (root URL, not yet confirmed as the MCP route)
- Current authentication declaration: bearer API key

This package is a private draft only. The Cloud /mcp route is currently disabled, so its connection cannot be considered operational. Before public OpenAI submission, update this existing plugin (do not duplicate it) to the confirmed /mcp endpoint and OAuth authentication. The current OpenAI submission portal does not provide an API-key connection flow for public MCP submissions, even though the manifest schema can describe API-key authentication. Keep all bearer tokens and OAuth client secrets out of the archive and source control.
