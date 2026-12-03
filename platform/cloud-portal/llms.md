# DCP — Desktop Connector Platform

DCP securely connects computers owned by one user. DCP Cloud coordinates account identity, device discovery, pairing, consent, presence and short-lived signaling. Execution and final authorization stay on DCP Local at the target device.

## Public pages
- [Home](https://dcp.digipl.com/)
- [Documentation](https://dcp.digipl.com/docs)
- [Developers](https://dcp.digipl.com/developers)
- [Security](https://dcp.digipl.com/security)
- [Privacy](https://dcp.digipl.com/privacy)
- [Terms](https://dcp.digipl.com/terms)
- [Contact](https://digipl.com/en/contact/)

## Developer references
- [OpenAPI 3.1](https://dcp.digipl.com/assets/openapi.yaml)
- [Source repository](https://github.com/AmrAdeldotcom/DCP)
- [MCP discovery metadata](https://dcp.digipl.com/.well-known/mcp-server-card)

## System boundaries
The cloud stores account identity, device credentials, pairing and connection-coordination metadata. Device execution, files, processes, terminal output and local AI remain on the target device. The cloud does not claim to be a file relay or remote execution host.

## Storage
The shared MySQL database is the identity and authorization control plane. Account-specific SQLite files store operational counters and operation history. Private data is confined to .dcp-data under the project root and denied by web-server rules.

## Pairing and privacy
The target device generates the short-lived pairing PIN. Cloud validates the PIN published by that device. Public device locations are opt-in and coarse; raw IP addresses and device IDs are not published.

## AI integration status
The public OpenAPI description is available. Public WebMCP tools provide read-only platform and documentation discovery in compatible browsers. Remote MCP transport and OAuth marketplace authorization are not represented as released features until enabled and acceptance-tested.
