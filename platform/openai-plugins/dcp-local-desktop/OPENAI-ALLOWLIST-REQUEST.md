# OpenAI local MCP partner allowlist request

**Request:** Enable the submitting DiGiPL/OpenAI Platform organization for desktop-only local MCP plugin submissions.

DCP is a desktop-first device connectivity platform. The proposed plugin launches the user's existing DCP Core MCP host locally over STDIO from ChatGPT Desktop. It does not expose an inbound network listener and does not use Desktop Commander Remote.

The initial package is deliberately read-only:
- Local DCP status and health
- Read-only resource and system discovery
- Workspace file listing and reading
- Read-only conversation/project memory retrieval
- No terminal execution, filesystem mutation, process termination, browser interaction, device pairing administration, or Cloud administration

The package uses the existing DCP Local installation and its local UserData. No credentials, tokens, private keys, databases, or user files are bundled in the ZIP.

## Owner completion steps

1. In OpenAI Platform, open the organization settings and copy the exact submitting Organization ID.
2. Send that Organization ID to the OpenAI representative and request allowlisting for local MCP plugin submissions, as required by the official desktop-only plugin guide.
3. Wait for written confirmation that the organization is allowlisted.
4. Upload the package ZIP through the Plugins submission portal using the Skills only route.
5. Complete the required publisher verification and review details.
6. Install from ChatGPT Desktop and test the safe status/read-only workflows on the physical Mac.

Do not upload before allowlisting is confirmed. This package is not a public or private ChatGPT app connection until OpenAI approves and the owner installs it.

Official guide: https://developers.openai.com/plugins/deploy/desktop-only
