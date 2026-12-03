# DCP AI Platform Integration Roadmap

Status (2026-12-03): the DC17 source implementation of OAuth 2.1 + PKCE and read-only Streamable HTTP Remote MCP is complete and contract-tested on the private development branch. No marketplace submission has been made, and production activation remains blocked by the Hostinger quota-recovery and fresh-backup gates.

## Executive decision

Build one standards-based remote MCP server on DCP Cloud, then package and register it separately for each AI host. Do not build one proprietary connector per model. The shared MCP contract gives ChatGPT, Claude and Gemini a common tool surface; each provider still has its own authentication, package, review and distribution process.

The MCP server must remain a coordination interface. It must not become a cloud terminal or file-execution proxy. Device-local execution and final device authorization stay in DCP Local.

## Provider requirements

### OpenAI — ChatGPT and Codex plugin directory

The current public Plugins directory accepts a ZIP package that can include a portable root plugin.json, mcp.json, skills/ and assets. A public plugin can include a remote MCP server; the directory is shared by ChatGPT and Codex.

Required release work:

1. A stable public HTTPS MCP endpoint, proposed as https://dcp.digipl.com/mcp.
2. OAuth 2.1 authorization-code flow with PKCE S256 for account-specific tools.
3. Protected-resource metadata at /.well-known/oauth-protected-resource.
4. OAuth authorization-server discovery metadata at /.well-known/oauth-authorization-server (or OIDC discovery).
5. Echo the exact resource parameter through authorization and token exchange; issue tokens whose audience/resource is DCP Cloud.
6. Prefer CIMD when supported; provide DCR if selected/needed. Advertise accepted token endpoint auth methods accurately.
7. Host the exact OpenAI domain-verification challenge token at /.well-known/openai-apps-challenge when the submission portal requests it.
8. Connect and scan the server, resolve automated findings, submit the package for review, and publish only after approval.

OpenAI explicitly recommends an established identity provider rather than implementing authorization from scratch. Evaluate Auth0 or an equivalent provider before writing a custom OAuth server. ChatGPT uses OAuth to identify and authorize the user; the OpenAI-managed mTLS client certificate is optional transport-level client identification and does not replace user OAuth.

Official references:
- https://developers.openai.com/plugins/build/mcp-server
- https://developers.openai.com/plugins/build/auth
- https://developers.openai.com/plugins/build/plugins
- https://developers.openai.com/plugins/deploy/submission

### Anthropic — Claude

Anthropic's MCP connector supports remote HTTP MCP servers using Streamable HTTP and SSE, with OAuth bearer-token support. The Messages API connector currently focuses on tool calling; it does not expose the entire MCP feature set. Claude clients and API connector usage have their own configuration and access requirements.

DCP should expose the same MCP tools and OAuth access tokens to Claude-compatible clients. Keep tool descriptions and JSON schemas provider-neutral. Do not claim a public Claude marketplace listing until an official directory/submission path is confirmed for the specific Claude product surface.

Official reference:
- https://docs.anthropic.com/en/docs/agents-and-tools/mcp-connector

### Google — Gemini and Gemini CLI

The Google Gen AI SDK supports MCP definitions, and Google AI Studio documents native MCP support. Gemini CLI extensions use a provider-specific gemini-extension.json manifest with structured settings. Sensitive settings can be stored in the operating-system keychain by the CLI.

DCP should provide a Gemini CLI extension package that points to the same remote MCP server and asks for the DCP account endpoint/authorization configuration. Do not assume the OpenAI plugin ZIP is a Gemini marketplace package; provider packaging and distribution are separate.

Official references:
- https://developers.googleblog.com/google-ai-studio-native-code-generation-agentic-tools-upgrade/
- https://developers.googleblog.com/en/making-gemini-cli-extensions-easier-to-use/

## DCP MCP tool catalogue

Start read-only, then add carefully scoped account-management tools:

| Tool | Scope | Behavior |
|---|---|---|
| dcp_get_account | dcp:account:read | Return the signed-in DCP account summary |
| dcp_list_devices | dcp:devices:read | List only devices linked to the authorized account |
| dcp_get_device_status | dcp:devices:read | Return recent activity state and last meaningful device event |
| dcp_list_connections | dcp:connections:read | List active pairings and scopes |
| dcp_get_operations | dcp:operations:read | Return current-month aggregate across linked devices |
| dcp_create_invitation | dcp:invites:create | Create a one-time device invitation; never approve the pairing |
| dcp_revoke_device | dcp:devices:revoke | Revoke a linked device after user confirmation |

Never expose terminal execution, arbitrary shell, file browsing, device secrets, raw IP addresses, private pairing PINs, or final owner approval as cloud MCP tools. Device-local approval remains mandatory.

## Authorization design

Preferred: an established identity provider that supports OAuth 2.1, PKCE S256, CIMD and/or DCR, discovery metadata, refresh tokens, and resource/audience binding. The existing DCP account system remains the product account source; the identity-provider integration must map the OAuth subject to one DCP user ID and must not silently merge accounts by email alone.

Required token checks at the MCP resource server:

- Signature and trusted issuer.
- Exact DCP Cloud audience/resource.
- Expiration and not-before.
- Explicit scopes for each tool.
- User/account status and revocation.
- Rate limits by user, OAuth client and tool.
- Audit record for every state-changing tool.

Use short-lived access tokens and refresh-token rotation/revocation. The OAuth flow must request offline access when the provider requires it for refresh tokens. The MCP server must return a standards-compliant 401 challenge pointing to protected-resource metadata when authorization is missing or invalid.

## PHP/Hostinger implementation boundary

Keep the DCP Cloud application PHP/MySQL. Do not add a Node runtime requirement to the shared-hosting Cloud. The remote MCP endpoint should be implemented as a PHP front-controller route with Streamable HTTP support, strict JSON-RPC validation, request-size limits, timeouts and per-user rate limits.

The file cache introduced in DC16 applies only to anonymous public HTML and public map data. Never cache OAuth responses, bearer tokens, MCP tool results, user-specific data or state-changing requests.

The OAuth identity provider may be an external managed service. Its use must be approved and configured before implementation; do not place client secrets in the public plugin ZIP or in Git.

## Package layout after MCP and OAuth pass tests

    dcp-ai-plugin/
      plugin.json
      mcp.json
      skills/
        dcp-platform/
          SKILL.md
      assets/
        dcp-logo.svg

OpenAI's package should use the portable Agent Plugins manifest and remote Streamable HTTP configuration. A separate Gemini CLI extension package should use its own manifest/settings. Claude should connect to the same remote MCP endpoint through its supported MCP connector/client configuration.

## Release gates

1. Finish DC16 Cloud performance, account-wide usage, mobile UI, documentation and production migration/deployment.
2. Select and configure the OAuth identity provider; define the DCP-to-IdP user mapping and consent scopes.
3. Implement and test protected-resource metadata, OAuth discovery, authorization code + PKCE, refresh/revoke, and resource/audience checks.
4. Implement MCP initialize, tools/list, tools/call, Streamable HTTP session behavior and per-tool authorization.
5. Test with MCP Inspector and provider-specific connection flows. Test revoked users, expired tokens, wrong audience, missing scopes, replayed codes, and account unlinking.
6. Build the OpenAI plugin ZIP, verify the domain, connect and scan tools, resolve findings, submit for review and wait for approval.
7. Build and test the Gemini CLI extension; validate Claude MCP connector access separately.

## Current verified status — DC17 (2026-12-03)

### Implemented and contract-tested in the DC17 source branch

- OAuth 2.1 authorization-code flow with PKCE S256, DCR, exact redirect URI and resource-audience validation.
- Opaque access and refresh tokens stored only as keyed hashes; access-token expiry, refresh rotation, reuse-family revocation and consent revocation.
- Protected-resource and authorization-server discovery metadata.
- Streamable HTTP MCP initialize, tools/list and tools/call with per-tool OAuth scope checks.
- Five read-only Cloud metadata tools. No terminal, shell, local filesystem, process, service or local-AI execution tool is exposed.
- Owner consent UI, owner-admin integration revocation and verified-email requirement.
- Apache rewrite allowlist for OAuth discovery endpoints before the generic dot-path deny rule.

Verification evidence: focused OAuth/MCP contract 14/14; full Cloud contract suite PASS; 80 PHP files linted; mobile public UX 7/7; DiGiPL Design System integration 7/7; official DiGiPL-DS quality linter 18 HTML files, 0 errors and 0 warnings.

### Production status — not enabled

The implementation is not deployed to Hostinger. The last read-only production checks returned HTTP 403 for both OAuth discovery metadata URLs and HTTP 404 for /mcp. The live project root does not yet contain the OAuth/MCP controllers or migrations 003–005.

Production deployment is blocked until all of the following are true:

1. Hostinger confirms recovery of the MySQL max_connections_per_hour=500 quota.
2. A fresh full project archive and full database dump are created and independently verified by checksum and archive-integrity checks.
3. The release file list, stable private APP_KEY, owner-admin identity and rollback plan are reviewed.
4. Migrations 003, 004 and 005 are applied additively in ascending order after the verified backup.
5. Production metadata, DCR, consent, PKCE, refresh/reuse revocation, MCP initialization, tool discovery and authenticated/unauthenticated calls pass live tests.

Do not run repeated production database probes, apply migrations or deploy while the quota and backup gates are unresolved.

### Security and execution boundary

The first Remote MCP release is intentionally read-only and exposes Cloud account metadata only. DCP Local remains the execution and final-authorization authority on the target device. The legacy Cloud remote-terminal request path stores command text in Cloud and is excluded from external MCP until replaced by target-device-encrypted delivery, local permission checks, explicit approval and signed results.

Do not advertise mTLS: the current implementation does not validate OpenAI-managed client certificates at the hosting layer.

### ChatGPT, Claude and Gemini connection status

The private DCP ChatGPT connector package is version 0.2.2 and uses OAuth 2.1/DCR with https://dcp.digipl.com/mcp. It is private, read-only and not connected to a live production endpoint. Current OpenAI guidance lists Business and Enterprise/Edu for custom MCP; Pro supports read/fetch-only custom MCP where enabled; Go is not listed as eligible. Custom MCP connections are web-only. Confirm the actual account/workspace entitlement before scheduling owner connection steps.

Claude and Gemini can use the same provider-neutral MCP contract after production is enabled, but each client requires its own connection and acceptance tests. No public marketplace submission has been made.

## Existing private ChatGPT package to reuse

A private Plugin Creator package already exists; do not create a duplicate:

- Name: dcp-chatgpt-connector
- Display name: DCP Cloud Connector
- Version: 0.2.2
- Plugin ID: plugins_6b1031f4ced48191873de9e1d3c6073a
- Release ID: pluginrel_6b11aee70380819198a916284d78571b
- Scope/discoverability: personal, private
- MCP URL: https://dcp.digipl.com/mcp
- Authentication: OAuth 2.1 authorization code + PKCE S256 with DCR
- Advertised capabilities: read-only Cloud metadata

This package is a private, updated connector release, but it is not operational until the production /mcp endpoint is deployed and live OAuth/MCP tests pass. Reuse this package rather than creating a duplicate. Keep all bearer tokens and OAuth client secrets out of the archive and source control.
