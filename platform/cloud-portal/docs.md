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
DCP Core includes a local MCP server. DCP Cloud now contains an OAuth 2.1 authorization-code + PKCE implementation, dynamic client registration, rotating refresh tokens and a read-only Remote MCP tool surface in the DC17 development branch. It is not production-ready until migrations 004–005 are applied, live token/transport tests pass, and the device-side execution bridge is complete. The current MCP consent grants read-only Cloud metadata only; it does not grant local file or command execution. The newer OAuth/MCP code is in the private DC17 worktree and is not deployed to production.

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
