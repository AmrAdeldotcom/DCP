# DCP Local — Desktop-only MCP 0.2.0

- Replaced direct STDIO access to the full DCP tool registry with a local STDIO-to-HTTP bridge.
- Bridge authenticates to the loopback-only DCP Local MCP endpoint with a scoped bearer token.
- Added setup-token.php and revoke-token.php; raw token is stored only in protected DCP UserData and never printed or bundled.
- Default token scopes are read-only; elevated scopes require an explicit local confirmation phrase.
- DCP HTTP MCP enforces token scopes on tools/list and tools/call.
- Pending OpenAI local-MCP partner allowlisting and ChatGPT Desktop installation.
- Disposable-profile runtime test: 22 read-only tools by default; 31 tools after explicit elevated-scope confirmation. No write action was executed. Token revocation verified with HTTP 401.\n