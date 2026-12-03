# OpenAI local MCP partner allowlist request

**Request:** Enable the submitting DiGiPL/OpenAI Platform organization for desktop-only local MCP plugin submissions.

DCP is a desktop-first device connectivity platform. The proposed plugin launches a local STDIO bridge from ChatGPT Desktop and forwards requests to the user's existing DCP Local loopback-only HTTP MCP endpoint. It does not expose an inbound network listener and does not use Desktop Commander Remote.

The package uses an owner-created scoped MCP token:
- The default token is read-only.
- The raw bearer token is stored only in the existing DCP UserData directory with restrictive filesystem permissions.
- The token is not printed, bundled, or sent to the plugin package.
- The DCP HTTP MCP endpoint enforces token scopes on every tools/list and tools/call request.
- The owner can revoke the token locally; revocation invalidates it server-side.
- Elevated scopes require an explicit local confirmation phrase during token setup.

The default plugin profile does not expose terminal execution, filesystem mutation, process termination, browser interaction, device pairing administration, Cloud connection administration or resource invocation.

## Owner completion steps

1. In OpenAI Platform, open the organization settings and copy the exact submitting Organization ID.
2. Send that Organization ID to the OpenAI representative and request allowlisting for local MCP plugin submissions, as required by the official desktop-only plugin guide.
3. Wait for written confirmation that the organization is allowlisted.
4. Upload the package ZIP through the Plugins submission portal using the Skills only route.
5. Complete publisher verification and review details.
6. Install from ChatGPT Desktop and test the read-only workflows on the physical Mac.

Do not upload before allowlisting is confirmed. This package is not a public or private ChatGPT app connection until OpenAI approves and the owner installs it.

Official guide: https://developers.openai.com/plugins/deploy/desktop-only
