# DCP — Device Connectivity Platform

DCP securely connects computers owned by one user. DCP Cloud coordinates account identity, device discovery, pairing, consent, presence and short-lived signaling. Execution and final authorization stay on DCP Local at the target device.

## Public pages
- [Home](https://dcp.digipl.com/)
- [About DCP](https://dcp.digipl.com/about)
- [Platform overview presentation](https://dcp.digipl.com/overview)
- [Documentation](https://dcp.digipl.com/docs)
- [Contact](https://dcp.digipl.com/contact)
- [Developers](https://dcp.digipl.com/developers)
- [Security](https://dcp.digipl.com/security)
- [Privacy](https://dcp.digipl.com/privacy)
- [Terms](https://dcp.digipl.com/terms)
- [Official support email](mailto:info@dcp.digipl.com)

## Developer references
- [OpenAPI 3.1](https://dcp.digipl.com/assets/openapi.yaml)
- [Source repository](https://github.com/AmrAdeldotcom/DCP)
- [MCP discovery metadata](https://dcp.digipl.com/.well-known/mcp-server-card)

## System boundaries
DCP Local creates the stable UUIDv4 device identity and a random 256-bit bearer token. The token is stored encrypted in local UserData; Cloud stores only its keyed hash. Cloud stores account identity, pairing and connection-coordination metadata. Device execution, files, processes, terminal output and local AI remain on the target device. The cloud does not claim to be a file relay or remote execution host.

## Storage
The shared MySQL database is the identity and authorization control plane. Account-specific SQLite files store operational counters and operation history. Private data is confined to .dcp-data under the project root and denied by web-server rules.

## Pairing and privacy
The target device generates the six-digit PIN from its stable ID, protected local key and 30-second time slot. The app loads and refreshes this PIN locally at startup and every 30 seconds; this does not poll or write to Cloud. When an owner creates an invitation, DCP Local publishes the short-lived PIN verifier. Cloud issues a separate one-time invitation code that expires after 24 hours if unused. Pairing binds the invitation code, target device ID and current target PIN. Public device locations are opt-in and coarse; raw IP addresses and device IDs are not published.

## Support
Use the [DCP contact form](https://dcp.digipl.com/contact) or email info@dcp.digipl.com.

## AI integration status
The private DC17 worktree implements OAuth 2.1 authorization-code + PKCE, dynamic client registration, rotating refresh tokens and a read-only Remote MCP tool surface. It is not deployed yet; production activation requires migrations 003–005, the Hostinger quota/backup gates and live acceptance tests. The initial MCP release exposes Cloud account metadata only; local file access and command execution remain disabled until DCP Local permission enforcement and approval tests pass.

The ChatGPT connector package is private and read-only; it is not connected. ChatGPT custom MCP access must be tested from an eligible plan/workspace.

## Usage and counters
DCP Local owns the monthly DCP Operations counter. The local UI refreshes it at startup, after Cloud linking and every ten visible minutes. Cloud snapshots are sent only when the count increases, with a ten-minute throttle, and account dashboards aggregate device/month snapshots. The local counter remains the source of truth; see the local usage synchronization technical note in the public DCP repository.

Planned MCP resource: https://dcp.digipl.com/mcp. Protected-resource metadata: https://dcp.digipl.com/.well-known/oauth-protected-resource/mcp. Authorization metadata: https://dcp.digipl.com/.well-known/oauth-authorization-server. These endpoints are not live until the deployment gate is cleared.
