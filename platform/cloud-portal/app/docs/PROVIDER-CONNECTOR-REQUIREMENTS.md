# DCP Cloud — AI Provider Connector Requirements

**Research snapshot:** 2026-12-03
**Endpoint target:** https://dcp.digipl.com/mcp
**Status:** implementation requirements; no production OAuth/MCP endpoint is enabled yet.

This document separates provider-documented connection requirements from DCP implementation and directory-review status. A working custom MCP connection is not the same as acceptance into a curated marketplace or verified directory.

## 1. OpenAI / ChatGPT

### Current documented integration path
- Use a publicly reachable HTTPS custom MCP endpoint; the configured URL includes the full path, planned as https://dcp.digipl.com/mcp.
- ChatGPT custom MCP connections can discover the server's tools and expose them as a custom app/plugin. The current documented workflow is on ChatGPT web; custom MCP connections are not supported in the documented mobile workflow.
- The current custom-server documentation describes the ChatGPT web workflow and applies workspace permissions and security restrictions. Availability and tool capabilities vary by plan/workspace and can change; validate the exact target workspace before publication.
- Implement refresh-token rotation and revocation for durable user sessions. The current OpenAI developer authentication contract does not list a literal offline_access scope as mandatory; advertise/request provider-specific refresh scopes only where the target provider requires or accepts them.
- Support the client identification mechanism used by the connecting ChatGPT client: Dynamic Client Registration (DCR) and/or Client ID Metadata Documents (CIMD), rather than assuming a single client-registration flow.
- Follow the MCP authorization model and validate issuer, audience/resource, expiry, scopes and token revocation. Do not use machine-to-machine client credentials as a substitute for user authorization.
- OpenAI's custom-app connection is not itself an OpenAI verification or directory approval. The owner must test the server, review exposed tools and publish it within the relevant workspace where that workflow is available.

### DCP implementation requirements
- Streamable HTTP over HTTPS at /mcp, JSON-RPC 2.0, bounded request/response sizes and stable structured errors.
- OAuth authorization code + PKCE S256, refresh-token rotation/reuse detection, revocation, discovery metadata, DCR and a compatibility path for CIMD.
- Include offline_access in advertised scopes and issue refresh tokens.
- Begin with read-only tools; mark destructive tools accurately and keep them disabled until device-side authorization and acceptance tests pass.
- Keep the ChatGPT-specific setup guide separate from the generic MCP setup guide.

## 2. Anthropic / Claude

### Current documented integration path
- Claude custom connectors use a remote MCP server URL, including the exact endpoint path.
- Requests originate from Anthropic's cloud infrastructure, not the user's local machine. The server must be publicly reachable over standard HTTPS port 443 and from Anthropic's published IP ranges. A private/VPN-only endpoint or a non-standard port is not sufficient for cloud connectors.
- Claude offers OAuth client identification choices including Claude's published identity, automatic registration, or a developer-registered OAuth client.
- If using a developer-registered OAuth client, register the exact callback https://claude.ai/api/mcp/auth_callback and supply the client ID and secret if the client has one.
- Remote MCP custom connectors are available across Claude product surfaces/plans according to Anthropic's current help article, but Team/Enterprise organization owners govern adding the connector for their organization.
- A custom connector is not automatically Anthropic-verified. Directory listing/review is a separate process.

### DCP implementation requirements
- Public HTTPS/443, stable /mcp, correct OAuth discovery and authorization metadata.
- Support DCR and developer-registered confidential clients; do not require a client secret from a public client when PKCE is sufficient, but accept one for clients that require it.
- Test both Claude's published identity/automatic registration and a manually registered client using the exact callback above.
- Keep a provider-specific checklist for IP allowlisting only if the hosting layer actually provides a controllable firewall; do not claim an allowlist is configured on shared hosting without verification.

## 3. Google Gemini

Gemini has more than one integration surface. They must not be conflated.

### Gemini Apps — consumer Connected Apps
- Google's current help documentation describes custom Connected Apps that accept an MCP server URL from Gemini's web app.
- The current documented availability is limited by account and region: personal Google Account, age 18+, United States availability, English-only custom apps, and History enabled. The custom app is added in the web app and can then be used on web/mobile surfaces where available.
- If the MCP server does not support DCR, the UI provides an advanced/manual credential path.
- Google states that write actions require user confirmation in the current consumer custom-app flow.
- Important deployment caveat: this consumer surface is not currently a reliable launch target for users outside the United States. DCP must not promise consumer Gemini availability in Egypt or other unsupported regions.

### Gemini Enterprise / Google Cloud
- Gemini Enterprise supports custom MCP data stores over Streamable HTTP and HTTPS.
- Its OAuth configuration accepts an authorization URL, token URL, client ID and client secret; PKCE can be enabled when the authorization server supports it. Scopes may include offline_access where refresh-token access is needed.
- Actions imported from a custom MCP server are disabled by default until an administrator enables them.
- This is a distinct enterprise product and onboarding path, not the same as consumer Gemini Apps.

### DCP implementation requirements
- Support Streamable HTTP, OAuth 2.0 authorization code, PKCE S256, a confidential-client secret when configured, refresh tokens and standard discovery metadata.
- Provide a manual OAuth client registration/setup path for environments that do not use DCR.
- Test Gemini Apps and Gemini Enterprise separately; record region, account type, auth method and the exact client build used.

## 4. Common cross-provider contract

1. Canonical public URL: https://dcp.digipl.com/mcp; TLS only, standard port 443.
2. OAuth authorization code + PKCE S256; exact redirect URI validation; short-lived single-use codes.
3. DCR plus support for manually registered confidential clients; do not assume all providers use the same registration mechanism.
4. offline_access, refresh rotation, token-family reuse detection, revoke endpoint and immediate revocation enforcement.
5. Protected-resource and authorization-server metadata, accurate issuer/resource audience, scopes and supported grant/response types.
6. Tenant isolation and device selection in the consent screen; default to no device access and least privilege.
7. Stateless Streamable HTTP requests where practical; close PHP session locks immediately and never depend on sticky sessions.
8. Read-only tool set first; strict JSON Schema, annotations, pagination, truncation and bounded result storage.
9. All execution and final permission checks remain inside DCP Local. Cloud never executes shell commands or opens a PTY.
10. Test with MCP Inspector and independently in each provider's custom connector workflow. Record protocol version, transport, auth mode, callback, tools discovered and pass/fail evidence.

## 5. DCP current release boundary

As of this research snapshot:
- DCP Cloud Phase 1 website, account portal, CMS, device/connection inventory, operation ledger, consent-only approximate map and PIN-based pairing/browser preview exist in the private deployment.
- The current browser preview is limited to owner-approved workspace.read; it is not a web terminal.
- Production /mcp is deliberately disabled and returns 503 mcp_not_enabled.
- OAuth discovery, authorization, DCR, PKCE, refresh/revoke and MCP tools are not implemented in production.
- No ChatGPT, Claude or Gemini end-to-end connector test has passed yet.
- No curated directory/marketplace approval is claimed.

## Official references

- OpenAI — Connecting custom MCP servers in ChatGPT: https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt
- OpenAI — Building with the Apps SDK: https://help.openai.com/en/articles/12515353-building-with-the-apps-sdk
- Anthropic — Get started with custom connectors using remote MCP: https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp
- Google — Connect & manage custom apps for Gemini Apps: https://support.google.com/gemini/answer/17209137
- Google Cloud — Set up a custom MCP server data store in Gemini Enterprise: https://docs.cloud.google.com/gemini/enterprise/docs/connectors/custom-mcp-server/set-up-custom-mcp-server


## Official-provider verification addendum — 2026-12-03

This addendum is based on the current first-party provider documentation linked below and supersedes any older assumptions where the wording differs.

### OpenAI / ChatGPT — current OAuth and client identity details

1. The protected-resource document must identify the canonical resource (planned value: `https://dcp.digipl.com`), list the authorization-server issuer, and may advertise supported scopes and policy/documentation URLs. A 401 response should include a `WWW-Authenticate: Bearer resource_metadata=...` challenge.
2. Authorization-server metadata must expose the canonical issuer, authorization/token endpoints, `code_challenge_methods_supported: ["S256"]`, accepted token endpoint authentication methods, and DCR registration endpoint when DCR is supported.
3. ChatGPT supports CIMD, DCR and predefined OAuth clients. CIMD is preferred when supported and selected; DCR remains supported. For CIMD, ChatGPT supports `none` and `private_key_jwt`; the latter requires verifying ChatGPT's signed client assertion against the public JWKS URL published in its CIMD document. Do not assume DCR is always used.
4. Preserve the `resource` parameter through both authorization and token exchange, and bind it into the issued token's audience/resource claim. Reject tokens with the wrong audience, issuer, expiry or scopes.
5. For the stable ChatGPT callback, advertise `authorization_response_iss_parameter_supported=true` only if the authorization server returns the exact issuer in `iss` on every successful and error authorization response. The stable callback is `https://chatgpt.com/connector_platform_oauth_redirect`; otherwise ChatGPT uses a callback-ID-specific URI. Always copy the exact URI displayed by the plugin management page.
6. ChatGPT presents an OpenAI-managed client certificate. Optional mTLS verification requires the OpenAI root/intermediate chain, client-auth EKU and SAN `mtls.prod.connectors.openai.com`; do not pin a leaf fingerprint. OpenAI egress IP allowlisting is another defense-in-depth option. Shared hosting may not expose client certificates or firewall controls to PHP; this must be verified with Hostinger before promising either control.
7. The planned `who_am_i` tool should also satisfy OpenAI's profile-tool convention: stable opaque profile ID, read-only output schema, and `_meta["openai/profile"] = true`. The ID must remain stable across refresh/reconnect and must not be an email address.
8. The current OpenAI developer auth page does not list `offline_access` as a mandatory OAuth metadata field. DCP should still implement refresh-token rotation/revocation for durable sessions, but advertise/request provider-specific refresh scopes only where the target provider requires or accepts them; do not describe `offline_access` as a universal OpenAI hard requirement.

### OpenAI public plugin review — separate from custom connections

- Public directory submission requires individual or business identity verification in the OpenAI Platform Dashboard and the required `api.apps.write` / `api.apps.read` permissions.
- The MCP endpoint must be public and not a local/testing URL. If a UI is returned, define a CSP that permits only the exact resource domains it needs.
- The review form requires plugin name, logo, description, company, Privacy Policy URL, MCP/tool information, test prompts and expected responses, and localization information.
- Tool scanning imports names, titles, descriptions, input/output schemas, security schemes, `_meta`, annotations, linked UI resource metadata/CSP and server instructions. Annotations must match real behavior; `openWorldHint` must reflect internet/open-ended access.
- A reviewer must be able to use a working demo account without extra setup or MFA. The demo credentials must remain valid and usable outside the owner's internal network.
- Audit every tool output and disclose necessary personal-data categories in the Privacy Policy. Remove unnecessary internal IDs, traces, request IDs, timestamps, logs and secrets from outputs.
- A successful custom connection is not a public listing. Submission, review, approval and the explicit Publish action are separate. Enhanced directory placement is not guaranteed.

### Anthropic / Claude — current connector behavior

- Remote connectors originate from Anthropic's cloud, not from the user's device, including Claude Desktop and Cowork cloud sessions. The server must be reachable from Anthropic's published IP ranges over standard HTTPS port 443.
- OAuth client choices are Claude's published identity, automatic registration, or a manually registered client. If using a manually registered OAuth client, allow exactly `https://claude.ai/api/mcp/auth_callback` as the redirect URI and supply a client secret only when that client issued one.
- Team/Enterprise connector addition is controlled by organization roles; each user then connects and enables the connector. Shared static credentials can unintentionally give all members the same access, so DCP must use per-user OAuth.
- Custom connectors are not automatically Anthropic-verified. Directory review is separate.

### Google Gemini — current surface distinction

**Gemini Apps consumer Connected Apps**
- Current published requirements: user is 18+, uses a personal Google Account, is in the United States, has History enabled, and uses English. Setup occurs in Gemini web; after connection, supported usage is web/mobile.
- If DCP lacks DCR, Gemini offers an advanced/manual credential path. This is a consumer Connected Apps feature, not Gemini Enterprise.
- Do not advertise consumer Gemini custom-app availability as generally available to DCP users in Egypt or other unsupported regions.

**Gemini Enterprise — Business edition**
- The custom MCP server must be publicly reachable over HTTPS and use Streamable HTTP; legacy SSE is not supported. The identity provider must also be public.
- Register Gemini Enterprise with redirect URI `https://vertexaisearch.cloud.google.com/oauth-redirect`; obtain the OAuth client ID and secret. The configuration accepts authorization URL, token URL, and optional authorization URL parameters (including audience and offline access parameters when the IdP requires them).
- Google's service-agent `X-Serverless-Authorization` header is automatically provided only for the default Cloud Run `.run.app` URL, not a custom domain such as `dcp.digipl.com`. The user's OAuth token remains in `Authorization`; DCP must not rely on the Cloud Run-specific header.
- The cited Gemini Enterprise feature is marked Pre-GA in Google's 2026-09-15 documentation; track its product status before public claims.

### Implementation consequences for DCP

- Add OpenAI's resource/audience binding, issuer-response validation, CIMD, DCR, `private_key_jwt` verification and stable profile tool to the OAuth/MCP implementation plan.
- Keep OAuth user identity separate from provider client identity and device identity.
- Make client-certificate validation and IP allowlisting optional deployment capabilities gated by Hostinger's actual TLS/firewall support.
- Create separate tested setup guides and acceptance records for ChatGPT custom connections/public plugin review, Claude remote connectors, Gemini Apps consumer Connected Apps and Gemini Enterprise.
- Do not claim any provider integration or directory approval until its exact live OAuth and MCP end-to-end test passes.

### First-party sources checked

- OpenAI authentication: https://developers.openai.com/plugins/build/auth
- OpenAI remote MCP review: https://developers.openai.com/plugins/deploy/app-review
- OpenAI custom MCP server: https://developers.openai.com/api/docs/guides/custom-mcp-server
- Anthropic remote MCP connectors: https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp
- Gemini Apps custom Connected Apps: https://support.google.com/gemini/answer/17209137
- Gemini Enterprise custom MCP: https://support.google.com/g/answer/17106276
