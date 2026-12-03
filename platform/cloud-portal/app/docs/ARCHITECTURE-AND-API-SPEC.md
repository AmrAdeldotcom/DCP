# DCP Cloud Official — Architecture & API Specification

**Status:** implementation baseline, Phase 1 scope
**Owner:** DiGiPL
**Canonical host:** `https://dcp.digipl.com`
**Shared-hosting target:** PHP 8.5 + MySQL/InnoDB on Hostinger
**Canonical database:** existing `u163155085_dcp` (additive migrations only)

## 1. Product boundary

DCP Cloud Official is the DiGiPL-operated multi-tenant control plane and customer portal. It is distinct from the public DCP Core source package. The open-source package receives only the portable device-connection contract, minimal schema/bootstrap and an environment setting for the developer's own cloud. Official account, billing/usage, CMS, invitation, OAuth/MCP gateway, analytics and proprietary orchestration remain in the private Cloud Official workspace and production deployment.

DCP Local remains the execution and final authorization authority. Cloud must never execute shell commands, open PTYs, read device files, inspect local browser profiles, or decrypt device payloads. Cloud stores identity, grants, presence, signaling metadata, audit metadata and short-lived opaque ciphertext only where a reviewed protocol requires it. Device payloads travel over authenticated encrypted direct P2P; a separately approved encrypted relay may be added later. No relay is currently claimed as deployed.

## 2. Runtime and deployment architecture

- Public document root: `/home/u163155085/domains/digipl.com/public_html/dcp`.
- Application root: /home/u163155085/domains/digipl.com/public_html/dcp/app (same single project tree as the public front controller).
- Protected runtime data: /home/u163155085/domains/digipl.com/public_html/dcp/.dcp-data/ (directory 0700; .env 0600), inside the project root and denied by root and nested .htaccess. Never commit secrets or cache files.
- PHP shared hosting only: no Node, Python, Go, Docker, Redis, VPS, daemon, long-running PHP worker, or mandatory WebSocket service on Cloud.
- DCP Local targets Windows, macOS and Ubuntu. The packaged local agent must not require the customer to install Node.js or Python; it reuses the existing DCP Local runtime and device identity.
- MySQL remains canonical for accounts, devices, tokens, pairings, invitations, CMS and External Agent identity metadata. Per-account SQLite under .dcp-data/tenants/{sha256}/account.sqlite is the durable store for monthly usage snapshots and portal operation history; it is not a second identity authority. Legacy MySQL usage rows are imported once per account, then dashboard totals sum only currently linked, non-revoked device IDs from that account SQLite file.
- MVC + Service + Repository boundaries: HTTP Router → Middleware → Controller → Use Case/Service → Repository → PDO/MySQL for identity/control-plane records, or per-account PDO/SQLite for durable usage and portal history. Views contain no SQL or authorization logic.
- REST, MCP and browser portal adapters call the same application services and policy layer.
- Legacy `/api/v1/*` device endpoints remain compatibility adapters during migration. Existing device IDs, token hashes, pairings and user records are preserved.
- PHP session locks are released immediately after session identity/CSRF state is read; MCP endpoints are stateless and never use PHP sessions.

## 3. Multi-tenant identity and authorization

- Tenant boundary is the authenticated `users.id`; every user-owned query includes that ID in the SQL predicate.
- A device is owned by a user only when `devices.user_id` matches. Anonymous legacy devices remain valid but are not exposed in any user's dashboard until explicitly linked.
- Device credentials and user API tokens are stored as keyed hashes; raw tokens are returned only at issuance and never stored or logged.
- Pairing is bilateral and device-bound. Each side must remain active; revoked device or pairing invalidates subsequent requests.
- Grants are least-privilege and independently scoped by capability domain. UI state is not authorization: every operation rechecks user/device ownership, scope, expiry, revocation and target-side policy.
- Admin/CMS role is a server-side role, not a client-controlled flag. Initial owner-admin assignment must be verified against the existing account before mutation.

## 4. OAuth 2.1 + PKCE and MCP Streamable HTTP

### Required endpoints (implementation phase 2)

- `GET /.well-known/oauth-protected-resource`
- `GET /.well-known/oauth-authorization-server`
- `POST /oauth/register` — Dynamic Client Registration, validated redirect URIs, bounded metadata.
- `GET /oauth/authorize` — authorization code + PKCE S256; consent includes account, requested client and selected devices/scopes.
- `POST /oauth/token` — authorization_code and refresh_token grants; one-time code use, redirect/client binding, PKCE verification, token rotation.
- `POST /oauth/revoke` — RFC 7009-style token revocation.
- `POST /mcp` — MCP Streamable HTTP, JSON-RPC 2.0, Bearer required.

### MCP transport

`/mcp` supports `initialize`, `notifications/initialized`, `ping`, `tools/list` and `tools/call`. Stateless request handling is preferred; do not depend on sticky PHP sessions. Request bodies are size-capped; JSON-RPC IDs are preserved; errors use stable JSON-RPC error codes and structured `isError` tool results. Responses are bounded and paginated. PHP session locks are not held during MCP execution. A tool call may wait at most 2.5–3 seconds for an immediate result; otherwise it returns a `call_id` and `running` state. `get_tool_result(call_id)` reads a tenant- and device-bound result.

### OAuth security

- Authorization Code + PKCE S256; no implicit/password grant.
- Exact redirect URI matching; HTTPS except loopback development callbacks.
- Client registration metadata is validated and bounded; no arbitrary fetch of client URLs.
- Authorization codes are single-use, short-lived and stored hashed.
- Access and refresh tokens are opaque random values stored as keyed hashes; refresh rotation detects reuse and revokes the token family.
- Scopes are explicit and tenant/device-bound. Revocation is immediate at Cloud and propagated to DCP Local; the target revalidates every operation.
- Consent defaults to no device access; no scope is inferred from PIN possession.

See `OAUTH-SCHEMA.sql` for the planned hashed-token, PKCE, consent and refresh-family tables. It is design-only and has not been applied.

## 5. Shared-hosting command bridge and operation jobs

Cloud does not execute commands. Any future long operation is a target-device job, not a Cloud process.

The planned DDL is in `MCP-TOOL-CALLS-SCHEMA.sql` and is not applied. `mcp_tool_calls` is a metadata-only coordination table with: `id`, `tenant_user_id`, `device_id`, `client_id`, `tool_name`, `args_digest`, `args_ciphertext` (only if the approved E2E envelope requires it), `status`, `created_at`, `updated_at`, `expires_at`, `result_digest`, `result_ciphertext`, `error_code`. Indexes: `(tenant_user_id,created_at)`, `(device_id,status,expires_at)`, `(status,expires_at)`, unique `(idempotency_key,tenant_user_id)`.

For the MVP, do not persist plaintext command arguments, file content, terminal output, prompts, browser DOM or screenshots. If the protocol cannot keep payloads end-to-end encrypted, that tool is not enabled. A PHP request may poll the DB for at most 3 seconds; it then returns a call ID. A device pulls metadata/signals through its authenticated outbound poll/WebRTC signaling path and executes locally only after validating signature, nonce, TTL, current grant version, path policy, blocked commands and kill-switch state. Cloud result retrieval is bounded, tenant-checked and auto-expires after 15–30 minutes. Opportunistic probabilistic GC may run during ordinary requests; it must be bounded and never be the only retention mechanism.

## 6. Device PIN, pairing and revocation

- Stable invite URL is a locator, not a credential. An unused device invitation code expires after 24 hours; a pairing approval request is a separate, bounded 10-minute transaction.
- Six-digit PIN rotates every 30 seconds, is device-bound, rate-limited, single-slot/replay-resistant and never logged or stored in plaintext.
- PIN proves identity only; it never grants a permission level. DCP Local's owner-defined domain grants remain authoritative.
- Known, fingerprint-verified devices on the same DCP account reconnect without PIN or per-connection approval while identity and grants remain unchanged.
- New, unfamiliar or cross-account devices require the target's current PIN for initial verification. A genuinely idle external-agent session requires PIN reauthentication after one hour; background heartbeats do not reset this timer.
- External-agent verification retention is 24 hours from the latest genuine activity or successful new session. Genuine activity extends this retention window; an active foreground operation must not be treated as idle.
- Each new external-agent session requires a fresh PIN and owner approval. An unused invitation expiring does not terminate an established session.
- Device and session kill switches immediately block new work; DCP Local independently rejects stale/revoked grants.
- Audit records include actor, target, capability, result, timestamp and correlation ID; no raw command or secret values.

The detailed owner-approved behavior is defined by platform/docs/DCP-REMOTE-CONNECTION-AND-PIN-POLICY.md and supersedes conflicting older timeout wording.

## 7. MVP tools and safety annotations

All tools accept a `deviceId` when device-specific, enforce tenant ownership and target-side grants, and use strict JSON Schema with `additionalProperties:false`.

| Tool | Read-only | Destructive | Initial status |
|---|---:|---:|---|
| `who_am_i` | yes | no | phase 2 |
| `list_devices` | yes | no | phase 2 |
| `get_device_info` | yes | no | phase 2 |
| `get_tool_result` | yes | no | phase 2 |
| `list_directory` | yes | no | gated by files:read |
| `read_file` | yes | no | gated by files:read |
| `get_file_info` | yes | no | gated by files:read |
| `search_files` | yes | no | gated by files:read |
| `list_processes` | yes | no | gated by processes:read |
| `list_sessions` | yes | no | gated by processes:read |
| `read_process_output` | yes | no | gated by processes:read |
| `write_file` | no | yes | disabled until approval flow |
| `edit_block` | no | yes | disabled until approval flow |
| `start_process` | no | yes | disabled until terminal.full + approval policy |
| `interact_with_process` | no | yes | disabled until terminal.full + approval policy |
| `force_terminate` | no | yes | disabled until terminal.full + approval policy |

`readOnlyHint`, `destructiveHint`, `idempotentHint` and `openWorldHint` are included in tool annotations. `openWorldHint` is true only for tools that can affect or retrieve external-world state. Tool availability is filtered by granted scopes; hidden tools are also rejected server-side and by DCP Local.

See `DEVICE-CLOUD-OPENAPI.yaml` for the device-to-cloud contract and `MCP-TOOLS-SPEC.md` for per-tool JSON Schemas, limits, safety annotations and local approval rules.

## 8. Device map and privacy

Device geolocation is approximate and opt-in per device. Raw IP addresses are not persisted. If the owner enables public map visibility, DCP Cloud may derive coarse city/region coordinates from the heartbeat source IP using a disclosed HTTPS geolocation provider, store rounded coordinates only, and expose only aggregated red points. The public endpoint never returns device IDs, account names, IP addresses, precise coordinates or last-seen timestamps. IPWho.is is used only after owner opt-in; only rounded coordinates are stored and returned. If provider lookup fails, no marker is emitted. Public visibility defaults OFF.

## 9. CMS and public site

Public pages, navigation, translations, SEO metadata, legal pages and marketing copy are stored in the same existing MySQL database. CMS write routes require the verified owner-admin role and CSRF protection. Public routes read only published content. HTML is sanitized/escaped according to field type; no arbitrary script injection from CMS content. The world-map canvas is a locally served, permanent static land-mask renderer; the old Hostinger server dots, city-coordinate labels and reveal/disappear animation are not used. The hero logo is sampled from the official DiGiPL SVG and redrawn as blue/red dots using DiGiPL-DS tokens. Consented target-device markers alone use `#C22528`; map dots use `#02334E` in light mode and a light neutral in dark mode.

## 10. Sequence diagrams

### AI client → Cloud → DCP Local → result

```mermaid
sequenceDiagram
  participant AI as Claude/Gemini/ChatGPT
  participant C as DCP Cloud PHP /mcp
  participant DB as MySQL
  participant L as DCP Local
  AI->>C: POST /mcp tools/call + Bearer OAuth token
  C->>C: Validate token, tenant, scope, device, schema
  C->>DB: Create metadata-only call/job (TTL + idempotency)
  C->>DB: Bounded wait ≤ 3 seconds for completion
  alt target result arrived quickly
    L->>DB: Publish opaque signed result metadata
    C->>DB: Read and verify result envelope metadata
    C-->>AI: JSON-RPC result
  else still running
    C-->>AI: JSON-RPC {call_id, status: running}
    L->>C: Authenticated outbound poll / signaling
    C-->>L: Authorized job metadata / opaque E2E envelope
    L->>L: Verify signature, nonce, TTL, grants, local policy
    L->>L: Execute locally (never on Cloud)
    L->>C: Return signed opaque result envelope
    C->>DB: Store short-lived result envelope
    AI->>C: tools/call get_tool_result(call_id)
    C->>DB: Tenant-bound result lookup
    C-->>AI: JSON-RPC result / status
  end
```

### Pairing / PIN

```mermaid
sequenceDiagram
  participant O as Owner DCP Local
  participant C as DCP Cloud
  participant A as External AI browser
  O->>O: Generate the 30-second PIN from the protected local UserData key\n  O->>C: Publish current PIN over authenticated HTTPS; Cloud stores only a keyed hash + expiry
  A->>C: Open stable invite URL
  C-->>A: Ask for current six-digit PIN
  A->>C: Submit PIN + nonce
  C->>C: Compare short-lived verifier; rate limit, invitation binding, expiry and replay checks
  C-->>O: Pending identity + requested scopes
  O->>C: Approve selected scopes
  C-->>A: Scoped session credential
  A->>C: Use browser portal / MCP adapter
  C->>O: Deliver signed metadata / revoke events
  O->>O: Revalidate grant and kill-switch locally on every call
```

## 11. Implementation phases

1. **Phase 1 — Official website and account portal:** design-system landing page, world map, register/login, account dashboard, device/connection management, operation counter and CMS. MySQL remains the identity/control plane; account usage snapshots and portal operation history are stored in per-account SQLite under .dcp-data/tenants/.
2. **Phase 1b — Device pairing and browser fallback:** 30-second PIN, 24-hour one-time invitation code, separate 10-minute pairing-approval request, owner-device approval, scopes, browser-only `workspace.read` portal, audit and kill switch. Web Terminal remains disabled.
3. **Phase 2 — Public MCP/OAuth:** discovery metadata, DCR, PKCE, token rotation/revocation, stateless Streamable HTTP, read-only tools and MCP Inspector tests.
4. **Phase 3 — DCP Local secure transport:** outbound polling/signaling, direct encrypted P2P, signed nonce/TTL envelopes, target-side policy, revocation and offline behavior.
5. **Phase 4 — Tool expansion:** filesystem/process tools, bounded results, pagination, encrypted async jobs and destructive-action approvals.
6. **Phase 5 — Marketplace readiness:** Claude, Gemini and OpenAI connector tests; privacy/terms/support/docs/demo account; rate limiting and security acceptance.

## 12. Current deployment evidence and open risks

- Verified on 2026-12-03: Hostinger PHP 8.5.13 + PDO MySQL; `https://dcp.digipl.com/api/v1/health` HTTP 200 with database/schema OK; database `u163155085_dcp`; 1 user, 25 device records, 7 API tokens and 1 pre-existing pairing.
- Additive migrations `001_official_portal` and `002_pairing_and_external_agent` are applied. CMS, role, operation, geolocation, pairing-request and encrypted External Agent tables now exist in the same database. Existing user/device/token/pairing rows were retained.
- User 1 (`DCP AMR`) is assigned `owner_admin`. Of 25 active device records, 1 is linked to user 1 and 24 remain anonymous; they are not silently claimed.
- `APP_URL` is now `https://dcp.digipl.com`. DCP Local generates the rotating PIN; Cloud stores only a short-lived keyed verifier hash in the protected .dcp-data cache. No Cloud PIN-generation secret exists.
- Production `index.php` is a small monolithic API handler; source `platform/cloud/index.php` contains newer experimental gateway and terminal code. Do not deploy it wholesale: current source terminal request schema includes plaintext `command_text`, which violates the approved metadata-only/E2E payload boundary.
- No OAuth authorization server or public MCP `/mcp` endpoint is enabled. `/mcp` deliberately returns HTTP 503 until implemented.
- The PIN/pairing and External Agent backend routes are installed; the browser fallback supports only `workspace.read`. Staged DC16 code now extends external-agent retention by 24 hours on genuine activity and requires reauthentication after one hour idle; it is not yet deployed. Authenticated end-to-end approval from the running DCP Local client still needs a device-side acceptance test.
- Web Terminal, arbitrary shell and remote PTY are not enabled. No TURN or payload relay is deployed.
- Public map markers remain empty until a device owner explicitly enables map visibility; IP geolocation is performed only after that opt-in.
- Never overwrite `.env`, rotate signing secrets, re-import the base schema, delete user/device rows, or expose secrets in logs/Git.
