# DCP Cloud Remote MCP and OAuth 2.1

## Current release boundary

The DC17 branch implements the OAuth 2.1 authorization-code flow with PKCE S256, dynamic client registration (DCR), opaque bearer access tokens, refresh-token rotation, resource-audience checks, revocation and the initial read-only MCP tool surface.

This code is not yet deployed. The first release exposes Cloud account metadata only. It does not expose local file access, file writes, process control, terminal execution or service management. DCP Local remains the only execution authority. The legacy remote-terminal request path stores command text in Cloud and is explicitly excluded from external MCP until replaced with target-device-encrypted payloads, verified local approval and signed result delivery.

## Discovery and transport

- MCP resource: `https://dcp.digipl.com/mcp`
- Protected resource metadata: `https://dcp.digipl.com/.well-known/oauth-protected-resource/mcp`
- Authorization server metadata: `https://dcp.digipl.com/.well-known/oauth-authorization-server`
- Authorization: `/oauth/authorize`
- Token: `/oauth/token`
- Dynamic client registration: `/oauth/register`
- Revocation: `/oauth/revoke`
- MCP transport: Streamable HTTP JSON-RPC over POST; OPTIONS is supported for browser preflight.

The issuer is `https://dcp.digipl.com`. The resource audience is the exact MCP URL above. Both root and path-specific protected-resource metadata URLs are served for client compatibility.

## Authorization flow

1. The MCP client discovers the protected resource and authorization server metadata.
2. The client registers with DCR. Only public clients using `token_endpoint_auth_method=none` are accepted.
3. Redirect URIs must be HTTPS and belong to the supported AI-platform callback host allowlist.
4. The client starts an authorization-code request with `state`, `resource`, `code_challenge` and `code_challenge_method=S256`.
5. The DCP user signs in. New accounts must have a verified email address.
6. The DCP consent page displays the client name and requested scopes. CSRF protection is enforced.
7. The authorization code expires after five minutes and can be used once.
8. The token endpoint verifies the PKCE verifier and exact redirect/resource values before issuing tokens.

## Token lifecycle

- Access token: 15-minute lifetime.
- Refresh token: 30-day lifetime when `offline_access` is approved.
- Access and refresh tokens are random opaque values. Only HMAC hashes derived from the server `APP_KEY` are stored.
- Refresh tokens rotate on every use. Reuse of an old refresh token revokes the complete token family.
- Revocation invalidates access tokens or the associated refresh-token family.
- The owner administrator can review and revoke OAuth consent from **Admin → AI Connections**.
- Tokens are never returned to the browser after the initial OAuth response and must never be logged or committed.

## Initial read-only tool scopes

- `cloud.devices.read`
- `cloud.resources.read`
- `cloud.teams.read`
- `cloud.grants.read`
- `offline_access` for refresh-token continuity

The initial tool list contains device listing, pairing overview, resource discovery, team listing and resource-grant listing. Each tool declares its OAuth scope in MCP tool metadata. The MCP server validates the bearer token's resource audience and scope before calling the Cloud service.

## Security controls

- Exact resource/audience validation.
- PKCE S256; no implicit or password grant.
- Public-client DCR; no client secret.
- HTTPS-only callback allowlist for ChatGPT, OpenAI, Claude, Gemini and Perplexity.
- CSRF-protected user consent and email-verified accounts.
- Per-IP DCR, token and MCP-call rate limits stored outside the public web root.
- MCP request body limit of 1 MiB.
- Origin allowlist for browser-originated MCP requests.
- No session cookie required for token, metadata or MCP resource endpoints.
- Consent revocation invalidates all associated access and refresh tokens.

The initial implementation does not configure mutual TLS client-certificate validation. Do not advertise it as an mTLS-protected endpoint. Before broad public release, review Hostinger's TLS termination behavior and add mTLS only if the hosting layer can validate OpenAI-managed client certificates reliably.

## Production activation gate

1. Rotate the mailbox password that was exposed in the earlier setup conversation; enter the new value only through Admin → Mail.
2. Verify a full project backup and full MySQL backup.
3. Wait for Hostinger's MySQL connection quota to recover.
4. Apply migrations 004 and 005 after migrations 001–003.
5. Confirm `APP_KEY` is stable, private and at least 32 characters.
6. Test metadata endpoints, DCR, login/consent, PKCE exchange, refresh rotation, reuse detection and revocation.
7. Test `initialize`, `tools/list`, unauthenticated `tools/call`, valid-token tool calls and wrong-audience rejection.
8. Install the private DCP connector package and verify OAuth linking from an eligible ChatGPT workspace.
9. Keep local execution scopes disabled until the DCP Local request queue, device-side permission checks, signed results and real-device end-to-end tests pass.

## ChatGPT plan compatibility

The server-side implementation does not change ChatGPT account entitlements. Custom MCP connector availability and write-capable tool support depend on the ChatGPT plan and workspace settings. A Go account should not be assumed to support this private Remote MCP connection; confirm connector availability in the account before treating the integration as operational.
