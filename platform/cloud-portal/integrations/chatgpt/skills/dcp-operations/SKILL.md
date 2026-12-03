---
name: dcp-operations
description: Inspect DCP Cloud devices, presence, pairings, resources, teams and permission grants using the read-only OAuth MCP connector.
---

# DCP Cloud Operations Skill

Use the connected DCP Cloud MCP server for read-only inspection of the account control plane.

## Available tools

- `dcp_cloud_list_devices` — list devices registered to the authenticated DCP account.
- `dcp_cloud_pairing_overview` — inspect active pairings and pending requests.
- `dcp_cloud_resource_discover` — discover published Cloud resources and metadata.
- `dcp_cloud_list_teams` — inspect teams and membership roles.
- `dcp_cloud_list_resource_grants` — inspect resource grants and their status.

## Security and execution boundary

- Use the authenticated DCP account identity; never ask the user to paste an access token, refresh token, password or API key into chat.
- Treat the connector as read-only. Do not attempt local file reads/writes, terminal commands, process listing, service management, pairing approval, permission changes or device revocation.
- Cloud presence is a recent heartbeat signal, not proof of a live peer-to-peer tunnel. A device is considered recently active only when the Cloud heartbeat is within the configured 90-second window.
- Do not infer that a device is online from an old activity timestamp.
- Do not claim that a local operation was executed. The first MCP release exposes Cloud metadata only; local execution requires a separately tested DCP Local permission and approval bridge.
- Do not use Desktop Commander or another shell as a hidden workaround when the user asks for an action that this connector does not expose. State the limitation clearly.
- If access is no longer needed, direct the owner to DCP Admin → AI Connections to revoke the OAuth consent and its token family.

## Response guidance

Report the exact device status and timestamp returned by DCP. Distinguish registered, paired, pending and recently active states. Explain when a result is unavailable instead of guessing.
