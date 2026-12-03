# DCP Local — ChatGPT Desktop-only MCP Package

**Package:** dcp-local-desktop 0.2.0
**Evidence date:** 2026-12-03
**Status:** prepared and locally verified; OpenAI partner allowlisting and ChatGPT Desktop installation pending. Version 0.2.0 supersedes 0.1.0.

## Purpose and architecture

Provide a direct local STDIO MCP connection from ChatGPT Desktop to DCP Local without Desktop Commander Remote and without exposing a public listener.

ChatGPT Desktop -> local STDIO bridge -> loopback-only DCP Local HTTP MCP -> scoped token enforcement -> DCP Core

The bridge forwards JSON-RPC requests to the DCP Local HTTP MCP endpoint on 127.0.0.1 and authenticates using a bearer token created by DCP's own CLI. DCP's HTTP MCP controller enforces token scopes for both tools/list and tools/call.

## Package contents

- platform/openai-plugins/dcp-local-desktop/plugin.json
- platform/openai-plugins/dcp-local-desktop/mcp.json and .mcp.json
- common.php, bridge.php, setup-token.php, revoke-token.php
- README, release notes, allowlist request and package contract test
- Submission archive: platform/openai-plugins/releases/dcp-local-desktop-0.2.0.zip

The bridge discovers the platform from the running local PHP service process or an explicit DCP_PLATFORM_ROOT override. No owner-specific absolute path, credential, bearer token, database or UserData is bundled.

## Owner-scoped token model

Run setup-token.php from the package folder while DCP Local is running. It uses the first-party platform/bin/mcp-token.php token generator. The raw token is captured internally and stored under the existing DCP UserData storage/mcp-tokens directory. The directory is mode 0700 and the raw token file is mode 0600. The token value is never printed or stored in the package.

Default scopes are read-only:
- platform.read
- terminal.safe-read
- filesystem.read
- resource.discover
- memory.read
- browser.read
- process.read
- cloud.status.read

The default profile exposes 22 tools, all with readOnlyHint=true. It excludes terminal execution, browser interaction, filesystem writes/deletes, process termination, pairing administration, Cloud connection administration, resource invocation and other elevated actions.

### Optional elevated scopes

The setup script accepts an explicit --scopes=... argument. Any elevated scope requires the exact local confirmation phrase AUTHORIZE DCP SCOPES. These are standing token permissions, not per-call DCP owner approvals. DCP Local enforces the granted scopes on every MCP request; ChatGPT may separately ask for confirmation before write/modify actions based on app permissions and action context.

The owner can explicitly grant the full scope set only after reviewing the risks. Prefer minimum necessary scopes. The package does not create an elevated token automatically.

### Revocation

Run revoke-token.php from the package folder. It calls the first-party mcp-token-revoke.php, revokes the token server-side, and then removes the local raw-token file and metadata.

## Verification evidence

- PHP lint: PASS for common.php, bridge.php, setup-token.php, revoke-token.php and tests/contract.php.
- Manifest JSON validation: PASS for plugin.json, mcp.json and .mcp.json.
- Package contract: 25/25 PASS.
- Runtime test used a disposable copy of local SQLite and master key in temporary UserData; live UserData was not modified.
- Platform discovery without DCP_PLATFORM_ROOT override: PASS.
- Default read-only token setup: PASS; directory/file permissions 0700/0600.
- STDIO-to-loopback-HTTP bridge: PASS.
- MCP initialize, tools/list (22 tools, all readOnlyHint=true), and dcp_get_status: PASS.
- Elevated-scope confirmation: PASS. Declining the exact phrase created no token.
- Elevated test token: 31 tools discovered after explicit confirmation; terminal.execute, filesystem.write and process.terminate became available. No write or terminal action was executed.
- Token revocation: PASS; the old token received HTTP 401 after revocation.
- Bearer token not logged or exposed in tool output: PASS.
- ZIP integrity: PASS.
- ZIP SHA-256: 034b039edc41f28bea413544515d952f0bd553f32e99c5155d5adfc90d330dc3.

## OpenAI submission gate

OpenAI's official desktop-only plugin guide says local MCP submissions are limited to approved partners. The submitting Platform organization must be allowlisted by an OpenAI representative before uploading a local MCP package. This package is not submitted, approved, installed or connected.

Owner steps:
1. Copy the exact submitting Organization ID from OpenAI Platform organization settings.
2. Ask an OpenAI representative to allowlist the organization for desktop-only local MCP submissions.
3. Wait for written confirmation before upload.
4. Upload the 0.2.0 ZIP through the Plugins submission portal using the Skills only route.
5. Complete publisher verification and review details.
6. Install from ChatGPT Desktop and test read-only workflows on the physical Mac.
7. Only then decide whether to grant elevated DCP scopes locally.

The official custom MCP Help Center page lists full remote custom MCP support for Business and Enterprise/Edu, and read/fetch-only custom MCP for Pro; Go is not listed. The desktop-only local plugin guide does not state ChatGPT Go plan eligibility for that separate route. Do not promise Go access until the account UI confirms it.

Official references:
- https://developers.openai.com/plugins/deploy/desktop-only
- https://developers.openai.com/plugins/deploy/submission-errors
- https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt

## Separation from the private Cloud connector

The existing private DCP Cloud Connector 0.2.2 remains a separate remote connector. Production /mcp currently returns HTTP 404 and OAuth discovery returns HTTP 403. It cannot be connected until Cloud source and migrations are safely deployed after Hostinger quota recovery and verified backup/restore gates.

The local desktop-only package is prepared for ChatGPT Desktop but is not yet connected. It does not pass the DCP Independence Test until the actual ChatGPT installation can discover the real device and complete read, approved write, audit and revoke tests without Desktop Commander.
