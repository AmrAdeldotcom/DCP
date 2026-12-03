# DCP Local — ChatGPT Desktop-only MCP package

Version: 0.1.0
Status: package prepared; OpenAI local-MCP partner allowlisting and desktop installation are pending.

## Purpose

Connect ChatGPT Desktop directly to the DCP Core MCP host running on the same computer. The transport is local STDIO; it does not use DCP Cloud as an execution proxy and does not depend on Desktop Commander Remote.

## Safety boundary

This package always forces DCP_MCP_READ_ONLY=1 before starting the DCP MCP host. It is intentionally limited to read-only status, discovery, workspace reads, process listing, and memory reads exposed by the DCP read-only profile.

It does not enable terminal execution, interactive terminal writes, filesystem writes or deletes, process termination, browser interaction, device pairing approval/revocation, Cloud connection administration, or memory mutation.

Do not remove the read-only enforcement to gain more tools. A later write-capable release must add a DCP Local owner-approval and scope-enforcement boundary, then pass end-to-end revocation and audit tests.

## Requirements

- ChatGPT Desktop with local MCP plugin support enabled for the account.
- DCP Local installed on the same computer.
- PHP CLI available as php (PHP 8.2+).
- DCP platform directory discoverable by the launcher. If automatic discovery fails, set DCP_PLATFORM_ROOT to the DCP platform directory.
- DCP Local UserData and master key remain in the existing installation; this package contains neither.

## Package files

- plugin.json — plugin metadata.
- mcp.json — local STDIO server declaration.
- .mcp.json — compatibility manifest.
- launch.php — locates the DCP platform and starts its existing MCP host in read-only mode.

## OpenAI approval gate

OpenAI's official desktop-only plugin guidance says local MCP submissions are limited to approved partners. The submitting Platform organization must be allowlisted by an OpenAI representative before the local MCP package can be submitted. This package is prepared for that route but has not been uploaded, submitted, approved, installed or connected.

Official guidance:
- https://developers.openai.com/plugins/deploy/desktop-only
- https://developers.openai.com/plugins/deploy/submission-errors

## Verification

The launcher is syntax-checked and the manifests are JSON-validated by the package contract. Actual ChatGPT Desktop installation and local MCP discovery remain pending OpenAI allowlisting and owner acceptance.
