# DCP Local — ChatGPT Desktop-only MCP package

Version: 0.2.0
Status: scoped local HTTP bridge prepared and runtime-tested; OpenAI partner allowlisting and ChatGPT Desktop installation pending.

## Architecture

ChatGPT Desktop launches a local STDIO bridge. The bridge forwards JSON-RPC requests to DCP Local's loopback-only HTTP MCP endpoint and authenticates with an owner-created scoped bearer token stored outside the plugin package.

ChatGPT Desktop -> STDIO bridge -> loopback DCP Local /mcp -> token-scope enforcement -> DCP Core

This does not use Desktop Commander Remote and does not expose a public listener.

## Setup

1. Open DCP Local and keep it running.
2. From this package folder, run: php setup-token.php
3. The script creates a read-only MCP token using the first-party DCP token generator, captures the raw token internally, and stores it under DCP UserData/storage/mcp-tokens with mode 0600. The directory is mode 0700. The raw token is never printed or stored in this package.
4. Install the approved desktop-only package in ChatGPT Desktop after OpenAI partner allowlisting is confirmed.

Default token scopes:
- platform.read
- terminal.safe-read
- filesystem.read
- resource.discover
- memory.read
- browser.read
- process.read
- cloud.status.read

The default token exposes 22 read-only tools. It excludes terminal execution, browser interaction, filesystem writes/deletes, process termination, pairing administration, Cloud connection administration, resource invocation and other elevated actions.

## Optional elevated scopes

The setup script accepts an explicit --scopes=comma,separated,list argument. Any elevated scope requires the exact local confirmation phrase AUTHORIZE DCP SCOPES. These are standing token permissions, not per-call DCP owner approvals. DCP HTTP MCP enforces the granted scopes on every tools/list and tools/call request. ChatGPT may separately ask for confirmation for write/modify actions based on app permissions and action context.

For a fully capable token, the owner may explicitly request the following scopes after reviewing the risks:

php setup-token.php --scopes=platform.read,terminal.safe-read,terminal.execute,browser.read,browser.interact,filesystem.read,filesystem.write,filesystem.delete,cloud.status.read,cloud.pairing.manage,cloud.connection.manage,cloud.connection.read,process.read,process.terminate,sensitive.read,task.create,memory.read,resource.discover,resource.invoke,resource.manage,resource.share

The script pauses and requires the exact local confirmation phrase before it creates a token with elevated scopes. Do not use the full set unless the owner deliberately authorizes the standing permissions. Prefer granting only the scopes needed for the current task.

## Revocation

Run php revoke-token.php from this package folder. It revokes the token server-side through DCP's first-party CLI and then removes the local raw-token file and metadata. The runtime test confirmed that the old token receives HTTP 401 after revocation.

## Requirements

- ChatGPT Desktop with local MCP plugin support enabled for the account.
- DCP Local running on the same computer.
- PHP CLI available as php (PHP 8.2+).
- DCP platform directory discoverable by the bridge. If needed, set DCP_PLATFORM_ROOT to the DCP platform directory.
- The package contains no API keys, bearer tokens, local database, master key or user data.

## OpenAI approval gate

OpenAI's official desktop-only plugin guidance says local MCP submissions are limited to approved partners. The submitting Platform organization must be allowlisted by an OpenAI representative before the local MCP package can be submitted. This package has not been uploaded, submitted, approved, installed or connected.

Official guidance:
- https://developers.openai.com/plugins/deploy/desktop-only
- https://developers.openai.com/plugins/deploy/submission-errors
- https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt
