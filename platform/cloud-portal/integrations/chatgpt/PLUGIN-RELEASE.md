# Private DCP ChatGPT Connector release record

- Package: dcp-chatgpt-connector
- Version: 0.2.2
- Plugin ID: plugins_6b1031f4ced48191873de9e1d3c6073a
- Plugin release ID: pluginrel_6b11aee70380819198a916284d78571b
- Discoverability: Private
- Updated: 2026-12-03
- Authentication: OAuth 2.1 authorization code + PKCE, DCR
- MCP endpoint: https://dcp.digipl.com/mcp
- Advertised capabilities: Read only
- Production status: Not yet deployed; migrations 004–005 and live backend tests are still required.

Current OpenAI plan guidance: Business and Enterprise/Edu support custom MCP; Pro supports custom MCP with read/fetch-only permissions; Go is not listed as eligible. Custom MCP connections are web-only.

The package was updated in Plugin Creator and the resulting release was read back for verification. No API key or bearer token is embedded in this repository.
