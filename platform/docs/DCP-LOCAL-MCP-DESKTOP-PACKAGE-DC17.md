# DCP Local — ChatGPT Desktop-only MCP Package

**Package:** dcp-local-desktop 0.1.0
**Evidence date:** 2026-12-03
**Status:** prepared and locally verified; OpenAI partner allowlisting and ChatGPT Desktop installation pending.

## Purpose

Provide a direct local STDIO MCP path from ChatGPT Desktop to the DCP Core MCP host on the same computer. This is distinct from the existing DCP Cloud Connector 0.2.2 and does not route local execution through Cloud or Desktop Commander Remote.

## Package contents

- platform/openai-plugins/dcp-local-desktop/plugin.json
- platform/openai-plugins/dcp-local-desktop/mcp.json
- platform/openai-plugins/dcp-local-desktop/.mcp.json
- platform/openai-plugins/dcp-local-desktop/launch.php
- README, release notes, allowlist request and package contract test
- Submission archive: platform/openai-plugins/releases/dcp-local-desktop-0.1.0.zip

The launcher discovers the DCP platform from the active local PHP service process or an explicit DCP_PLATFORM_ROOT override, then starts the existing platform/plugins/tools/mcp-host/server.php. No owner-specific absolute path, credential, bearer token, database or UserData is bundled.

## Enforced safety boundary

The launcher unconditionally sets DCP_MCP_READ_ONLY=1. It does this even if the parent environment supplies DCP_MCP_READ_ONLY=0.

The tested read-only tool list contains 17 tools. Terminal execution, terminal-session start/write/stop, filesystem write/edit/delete/move, process termination, browser interaction and pairing administration are absent.

The existing full STDIO MCP host treats an MCP caller as an explicitly configured local integration; it does not itself provide a DCP per-call owner-approval gate for all mutation tools. Therefore this package must remain read-only. Do not create a write-capable ChatGPT package until DCP Local has target-side scopes, explicit owner approval, audit and revocation for every write/execute action.

## Verification evidence

- PHP lint: PASS for launcher and package contract.
- Manifest JSON validation: PASS for plugin.json, mcp.json and .mcp.json.
- Package contract: 16/16 PASS.
- Runtime test used a disposable copy of the local SQLite database and key in a temporary UserData directory; the original UserData was not modified.
- MCP initialize: PASS.
- tools/list: PASS, 17 read-only tools.
- dcp_get_status: PASS.
- Adversarial environment test supplied DCP_MCP_READ_ONLY=0; launcher still exposed only read-only tools.
- Forbidden write/execute/admin tool check: PASS.
- ZIP integrity: PASS.
- ZIP SHA-256: 4744b65fbe4d416a673d7f4632ed7465f6c17e45f0c41154a2b03c588d701012.

## OpenAI submission gate

OpenAI's official desktop-only plugin guide says local MCP submissions are limited to approved partners. The submitting Platform organization must be allowlisted by an OpenAI representative before uploading a local MCP package. The package is not submitted, approved, installed or connected.

Owner steps:
1. Copy the exact submitting Organization ID from OpenAI Platform organization settings.
2. Ask the OpenAI representative to allowlist that organization for local MCP submissions.
3. Wait for confirmation before upload.
4. Upload the ZIP through the Plugins submission portal using the Skills only route.
5. Complete publisher verification and review details.
6. Install from ChatGPT Desktop and test the read-only workflows on the physical Mac.

The desktop-only guide does not state ChatGPT Go plan eligibility for this route. Do not promise Go access until the account UI confirms it.

Official references:
- https://developers.openai.com/plugins/deploy/desktop-only
- https://developers.openai.com/plugins/deploy/submission-errors
- https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt

## Separation from the private Cloud connector

The existing private DCP Cloud Connector 0.2.2 remains a separate read-only remote MCP package. Production /mcp currently returns HTTP 404 and OAuth discovery returns HTTP 403. It cannot be connected until the Cloud source and migrations are safely deployed after Hostinger quota recovery and verified backup/restore gates.

The local desktop-only package is the first direct ChatGPT-to-DCP Local path prepared for testing. It is not yet connected to ChatGPT and does not pass the DCP Independence Test.
