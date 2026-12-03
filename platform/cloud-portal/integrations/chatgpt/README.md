# DCP Cloud Connector 0.2.2

Private connector for the DCP Cloud control plane at https://dcp.digipl.com.

## Authentication

OAuth 2.1 authorization code with PKCE S256 and dynamic client registration. The package contains no API key, bearer token, client secret or DCP account password. The authorization server is discovered through the well-known OAuth metadata endpoints.

## Current capabilities

Read-only Cloud metadata tools:

- dcp_cloud_list_devices
- dcp_cloud_pairing_overview
- dcp_cloud_resource_discover
- dcp_cloud_list_teams
- dcp_cloud_list_resource_grants

Local file access, file mutation, terminal execution, process control, service management and pairing approval are not exposed. DCP Cloud coordinates identity and presence; DCP Local remains the execution and final-authorization boundary.

## Connect

1. Add DCP Cloud Connector in an eligible ChatGPT workspace.
2. Select Connect and sign in to the DCP account.
3. Review and approve the requested read-only scopes.
4. Review or revoke access later in DCP Admin → AI Connections.

Current OpenAI guidance: custom MCP connections are available on ChatGPT Business and Enterprise/Edu; Pro can connect custom MCP servers with read/fetch-only permissions. Go is not listed as eligible. Custom MCP connections are web-only, and workspace settings may restrict access. Because this DCP release is read-only, Pro may be sufficient where the feature is enabled; verify availability in the account before planning the connection. See https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt.

## Endpoints

- MCP: https://dcp.digipl.com/mcp
- Protected-resource metadata: https://dcp.digipl.com/.well-known/oauth-protected-resource/mcp
- Authorization-server metadata: https://dcp.digipl.com/.well-known/oauth-authorization-server

This package is private and is not a public directory listing.
