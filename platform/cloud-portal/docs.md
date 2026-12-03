# DCP Platform Guide

## What DCP does
DCP is a local-first device connectivity platform. DCP Cloud coordinates account identity, device discovery, pairing, permission grants, presence and short-lived signaling. DCP Local remains the execution and final-authorization boundary on the target device.

## Device identity and pairing
1. DCP Local creates and persists the stable UUIDv4 device ID. The Cloud does not mint or replace this identity.
2. DCP Local creates a random 256-bit device bearer token and stores it encrypted in OS UserData. Cloud receives it only over HTTPS and stores a keyed hash.
3. DCP Local derives the six-digit target PIN from the stable device ID, a protected local key and the current 30-second time slot.
4. Displaying or refreshing the PIN is a local-only operation. The app loads it at startup and refreshes it locally every 30 seconds without polling or writing to the Cloud database.
5. When the owner creates an invitation, DCP Local publishes the current PIN verifier. Cloud issues a separate one-time invitation code that expires after 24 hours if unused.
6. The pairing request binds the invitation code, target device ID and current target-generated PIN. The target owner reviews and approves the requested permission scopes.

Registration retries with the same local ID/token are idempotent. A conflicting or revoked identity is rejected; Cloud never silently replaces a local identity. A PIN proves current target-device intent but does not grant permissions by itself. Cloud stores only a short-lived keyed hash of the PIN.

## Device presence
DCP Local sends an authenticated heartbeat every 30 seconds. Cloud marks a device Online while the last heartbeat is within 90 seconds. Online is a presence signal, not proof of a live peer-to-peer tunnel.

## Storage and privacy
MySQL stores account identity and control-plane records. Each account has a separate private SQLite database for operational usage snapshots and account operation history. Cloud does not use the usage counter as a proxy for local work and does not execute commands itself.

Public map visibility is off by default. If enabled by the device owner, only coarse rounded location data is shown. Raw IP addresses and device identifiers are not public.

## Accounts and email
New account registrations require email verification before sign-in. Verification links are single-use and expire after 24 hours. The official sender is info@dcp.digipl.com; SMTP credentials are managed only by the owner administrator in the protected admin mail settings.

## AI and MCP integration status
DCP Core includes a local MCP server. DCP Cloud now contains an OAuth 2.1 authorization-code + PKCE implementation, dynamic client registration, rotating refresh tokens and a read-only Remote MCP tool surface in the DC17 development branch. It is not production-ready until migrations 003–005 are applied and live token/transport tests pass. The initial MCP release is read-only Cloud metadata; the separate device-side execution bridge is not a prerequisite for that read-only release and will not be exposed until its own target-device approval and signed-result tests pass. The newer OAuth/MCP code is in the private DC17 worktree and is not deployed to production.

## Remote MCP and OAuth 2.1 release status

The DC17 development branch contains a tested OAuth 2.1 authorization-code flow with PKCE S256, dynamic client registration, exact resource-audience validation, owner consent, opaque hashed tokens, refresh-token rotation and revocation. The Streamable HTTP MCP endpoint exposes five read-only Cloud metadata tools. It does not expose local files, terminal commands, process control, service management or local AI execution.

**Production is not enabled yet.** The last read-only production checks returned HTTP 403 for OAuth discovery metadata and HTTP 404 for /mcp. The production server does not yet contain the OAuth/MCP controllers, and database migrations 003–005 are not applied. Deployment is gated on Hostinger confirming recovery of its MySQL 500-connections/hour quota and a fresh, checksum-verified full project and database backup.

After the gate clears, the release sequence is: deploy the reviewed PHP source, apply migrations 003–005, verify stable private APP_KEY and owner-admin access, test OAuth discovery/DCR/consent/PKCE/token rotation/revocation, then test MCP initialize/tools/list/tools/call and the unauthenticated 401 challenge. The private ChatGPT connector 0.2.2 is OAuth/DCR and read-only; it is not connected yet. Go is not listed as eligible. Full custom MCP is documented for Business and Enterprise/Edu; Pro may have read/fetch-only custom-server access, which is insufficient for local device execution. ChatGPT connections are web-only. See the current OpenAI plan and workspace requirements: https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt.

DCP Local remains the only device execution and final-authorization boundary. Remote MCP will not expose shell, filesystem or process execution until a separate target-device encrypted delivery and approval design passes real-device acceptance.

## Developer documentation
- [About DCP](https://dcp.digipl.com/about)
- [Contact DCP](https://dcp.digipl.com/contact)
- [OpenAPI 3.1 reference](https://dcp.digipl.com/assets/openapi.yaml)
- [Device identity and pairing implementation notes](https://github.com/AmrAdeldotcom/DCP/blob/dc17-ai-readiness-storage-20261203/platform/docs/DCP-DEVICE-IDENTITY-AND-PAIRING-FLOW-DC17.md)
- [Local operations counter synchronization](https://github.com/AmrAdeldotcom/DCP/blob/dc17-ai-readiness-storage-20261203/platform/docs/DCP-LOCAL-USAGE-COUNTER-SYNC-DC17.md)
- [Platform overview presentation](https://dcp.digipl.com/overview)
- [Security model](https://dcp.digipl.com/security)
- [Developer page](https://dcp.digipl.com/developers)
- [Source repository](https://github.com/AmrAdeldotcom/DCP)

## Support
Email info@dcp.digipl.com or use the [DCP contact form](https://dcp.digipl.com/contact).
