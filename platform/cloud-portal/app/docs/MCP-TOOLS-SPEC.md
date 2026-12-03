# DCP Remote MCP — MVP tool contract

**State:** partial implementation in the DC17 development branch; not yet deployed to production. The branch now contains OAuth 2.1 authorization-code + PKCE, dynamic client registration, short-lived access tokens, rotating refresh tokens with reuse detection, protected-resource metadata and a Streamable HTTP JSON-RPC endpoint. The production database must receive migrations 004–005 before the endpoint can be enabled safely.

### Currently exposed in the DC17 branch

The initial MCP surface is deliberately read-only and contains exactly these five Cloud account tools:

| Tool | Required OAuth scope |
|---|---|
| `dcp_cloud_list_devices` | `cloud.devices.read` |
| `dcp_cloud_pairing_overview` | `cloud.devices.read` |
| `dcp_cloud_resource_discover` | `cloud.resources.read` |
| `dcp_cloud_list_teams` | `cloud.teams.read` |
| `dcp_cloud_list_resource_grants` | `cloud.grants.read` |

Local file access, file mutation, process listing, terminal execution and service management are **not exposed** by this first release. The consent screen states this explicitly. Cloud does not execute commands on a device.

**Execution blocker:** the legacy `remote_terminal_requests` path currently stores `command_text` in the Cloud database. It must not be reused by an external MCP client. Before adding any terminal tool, replace that path with a target-device-encrypted request envelope, target-device signature verification, local permission-policy enforcement, explicit owner approval where required, and signed result delivery. A Cloud-side `terminal.full` pairing alone is not sufficient evidence that the encrypted execution path is complete.

### OAuth security contract

- Public OAuth clients use authorization code + PKCE S256; dynamic registration accepts only HTTPS callback hosts for supported AI platforms.
- The resource audience is exactly `https://dcp.digipl.com/mcp`.
- Access tokens expire after 15 minutes. `offline_access` enables 30-day refresh tokens with rotation and family-wide revocation on reuse.
- Authorization codes and bearer tokens are stored as HMAC hashes, never raw credentials.
- The OAuth consent screen is bound to the signed-in, email-verified DCP account and protected by CSRF.
- MCP tools declare per-tool OAuth scopes. `tools/list` is discoverable; `tools/call` requires a valid bearer token and the tool's scope.
- The protected-resource metadata is available at `/.well-known/oauth-protected-resource/mcp`; the authorization-server metadata is at `/.well-known/oauth-authorization-server`.

All remaining schemas in this document describe planned local-device tools. They are not returned by `tools/list` and must remain unavailable until DCP Local permission enforcement, queue/result signing, approval and end-to-end tests are complete.

All schemas use JSON Schema 2020-12. Every object sets `additionalProperties: false`. The MCP `tools/list` response includes `title`, `description`, `inputSchema`, `annotations` and OAuth security metadata for each exposed tool. `deviceId` is mandatory for future device-specific operations. Account-level tools resolve the authenticated tenant from the OAuth token; clients cannot submit or override `userId`.

## Common schema fragments

```json
{
  "$defs": {
    "deviceId": {"type":"string","format":"uuid","minLength":36,"maxLength":36},
    "relativePath": {"type":"string","minLength":1,"maxLength":1024,"pattern":"^(?!/)(?!.*(?:^|/)\\.\\.(?:/|$))(?!.*\\u0000).+$"},
    "pageLimit": {"type":"integer","minimum":1,"maximum":200,"default":50},
    "cursor": {"type":"string","maxLength":512}
  }
}
```

Paths are relative to a device-approved root. DCP Local resolves them against `allowedDirectories`, canonicalizes symlinks, rejects traversal and blocked roots, and checks the current grant again immediately before execution. The schema is not a substitute for local path validation.

## Account and device discovery

### `who_am_i`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input: `{ "type":"object", "properties":{}, "required":[], "additionalProperties":false }`.
- Output: stable opaque profile ID (never the internal database user ID or an email), display label, optional email for display, granted connector scopes and token expiry metadata. Never return tokens, password hashes or internal secrets.

### `list_devices`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"limit":{"type":"integer","minimum":1,"maximum":100,"default":50},"cursor":{"type":"string","maxLength":512},"onlineOnly":{"type":"boolean","default":false}},"required":[],"additionalProperties":false}
```

- Output items: `deviceId`, `name`, `os`, `online`, `lastSeenAt`, `grantedScopes`. Never return device bearer tokens or raw IP addresses.

### `get_device_info`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"}},"required":["deviceId"],"additionalProperties":false}
```

- Output: device identity, OS/runtime versions, approved roots, capability state, online/last-seen state and revocation status. Do not return private keys or environment values.

## Result retrieval

### `get_tool_result`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"callId":{"type":"string","format":"uuid"}},"required":["callId"],"additionalProperties":false}
```

- Output: `callId`, `status` (`queued|running|pending_approval|completed|failed|expired|revoked`), bounded result or structured error, `createdAt`, `expiresAt`. The server resolves the tenant/device from the stored call; a caller cannot supply another tenant or device. Results expire after 15–30 minutes.

## Read-only device tools

### `list_directory`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"path":{"type":"string","maxLength":1024,"default":""},"limit":{"type":"integer","minimum":1,"maximum":200,"default":100},"cursor":{"type":"string","maxLength":512},"includeHidden":{"type":"boolean","default":false}},"required":["deviceId"],"additionalProperties":false}
```

- Output: paginated entry metadata only (`name`, `type`, `size`, `modifiedAt`, `relativePath`). Hidden files are excluded unless the device policy explicitly permits them.

### `read_file`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"path":{"type":"string","minLength":1,"maxLength":1024},"offset":{"type":"integer","minimum":0,"default":0},"length":{"type":"integer","minimum":1,"maximum":1048576,"default":65536}},"required":["deviceId","path"],"additionalProperties":false}
```

- Output: bounded UTF-8/text or base64 bytes, total size, offset and truncation flag. Never place file content in audit logs. Binary reads require a separate explicit scope.

### `get_file_info`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"path":{"type":"string","minLength":1,"maxLength":1024}},"required":["deviceId","path"],"additionalProperties":false}
```

- Output: file type, byte size, modified time and SHA-256 digest; no content.

### `search_files`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"root":{"type":"string","minLength":1,"maxLength":1024},"query":{"type":"string","minLength":1,"maxLength":256},"glob":{"type":"string","maxLength":128,"default":"*"},"maxDepth":{"type":"integer","minimum":1,"maximum":20,"default":6},"limit":{"type":"integer","minimum":1,"maximum":200,"default":50},"cursor":{"type":"string","maxLength":512}},"required":["deviceId","root","query"],"additionalProperties":false}
```

- Output: paginated paths and matching line numbers/snippets, with strict byte and result caps. Search is restricted to the approved root.

### `list_processes`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"limit":{"type":"integer","minimum":1,"maximum":200,"default":100},"cursor":{"type":"string","maxLength":512},"nameFilter":{"type":"string","maxLength":128}},"required":["deviceId"],"additionalProperties":false}
```

- Output: process metadata only (`processId`, `name`, `owner`, `startedAt`, `state`). No environment variables or command-line secrets.

### `list_sessions`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:true`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"limit":{"type":"integer","minimum":1,"maximum":100,"default":50},"cursor":{"type":"string","maxLength":512}},"required":["deviceId"],"additionalProperties":false}
```

- Output: DCP Local-managed process session IDs, allowlisted command labels, state, start time and approval state. No arbitrary OS session enumeration.

### `read_process_output`

- Annotations: `readOnlyHint:true`, `destructiveHint:false`, `idempotentHint:false`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"sessionId":{"type":"string","format":"uuid"},"cursor":{"type":"string","maxLength":512},"maxBytes":{"type":"integer","minimum":1,"maximum":65536,"default":16384}},"required":["deviceId","sessionId"],"additionalProperties":false}
```

- Output: bounded output chunk, next cursor and truncation state. Output buffers are not retained beyond the short result TTL.

## Destructive / approval-gated tools

These tools are not enabled in the current deployment. When implemented, DCP Local must enforce the owner-approved permission level for the relevant domain on every call. A Cloud OAuth scope alone is insufficient. A valid Terminal/Files Read/Write grant permits only file mutation under its approved roots; it never permits process execution. Terminal/Files Full Trust is the explicit owner grant for command execution within the logged-in OS user's rights and does not add a second per-command DCP approval gate. OS-native authentication prompts and OS permission boundaries remain in force. A local confirmation is required when the requested operation is outside the current grant or when the owner has explicitly configured an additional confirmation policy.

### `write_file`

- Annotations: `readOnlyHint:false`, `destructiveHint:true`, `idempotentHint:false`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"path":{"type":"string","minLength":1,"maxLength":1024},"content":{"type":"string","maxLength":1048576},"overwrite":{"type":"boolean","default":false},"expectedSha256":{"type":"string","pattern":"^[a-fA-F0-9]{64}$"}},"required":["deviceId","path","content"],"additionalProperties":false}
```

- Policy: require Terminal/Files Read/Write or Full Trust; write only under approved roots for Read/Write; deny symlink escapes; reject overwrite unless explicitly granted; verify optional expected hash; create a local audit entry. Full Trust follows the owner's broad local-user access grant and does not imply OS elevation.

### `edit_block`

- Annotations: `readOnlyHint:false`, `destructiveHint:true`, `idempotentHint:false`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"path":{"type":"string","minLength":1,"maxLength":1024},"oldText":{"type":"string","minLength":1,"maxLength":32768},"newText":{"type":"string","maxLength":32768},"expectedSha256":{"type":"string","pattern":"^[a-fA-F0-9]{64}$"},"occurrence":{"type":"string","enum":["first","all"],"default":"first"}},"required":["deviceId","path","oldText","newText"],"additionalProperties":false}
```

- Policy: require Terminal/Files Read/Write or Full Trust; fail closed if the expected file hash or target block does not match; create a local audit entry. Do not introduce a second DCP approval prompt when the current owner grant already authorizes the edit.

### `start_process`

- Annotations: `readOnlyHint:false`, `destructiveHint:true`, `idempotentHint:false`, `openWorldHint:true`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"commandId":{"type":"string","minLength":1,"maxLength":64},"args":{"type":"array","items":{"type":"string","maxLength":2048},"maxItems":64},"cwd":{"type":"string","maxLength":1024},"timeoutMs":{"type":"integer","minimum":100,"maximum":25000,"default":3000}},"required":["deviceId","commandId"],"additionalProperties":false}
```

- Policy: require Terminal/Files Full Trust; `commandId` resolves to a DCP Local allowlisted executable; no raw shell string, shell metacharacters or arbitrary executable path. Long-running commands create a local session and return a call ID. The target OS user and native OS security remain the execution boundary.

### `interact_with_process`

- Annotations: `readOnlyHint:false`, `destructiveHint:true`, `idempotentHint:false`, `openWorldHint:true`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"sessionId":{"type":"string","format":"uuid"},"input":{"type":"string","maxLength":8192},"sendEnter":{"type":"boolean","default":false}},"required":["deviceId","sessionId","input"],"additionalProperties":false}
```

- Policy: require Terminal/Files Full Trust; only interact with a DCP Local-created session; revalidate scope and session ownership. No arbitrary PTY creation.

### `force_terminate`

- Annotations: `readOnlyHint:false`, `destructiveHint:true`, `idempotentHint:false`, `openWorldHint:false`.
- Input:

```json
{"type":"object","properties":{"deviceId":{"type":"string","format":"uuid"},"sessionId":{"type":"string","format":"uuid"},"signal":{"type":"string","enum":["TERM","KILL"],"default":"TERM"}},"required":["deviceId","sessionId"],"additionalProperties":false}
```

- Policy: require Terminal/Files Full Trust; terminate only a DCP Local-managed session, never an arbitrary PID. Respect OS permissions and any additional confirmation policy explicitly configured by the owner.

## Common result and failure envelope

Every tool returns a bounded result or a stable error with `code`, `message`, `retryable` and `correlationId`. Do not include stack traces, SQL errors, bearer tokens, raw IPs, private paths outside allowlisted roots or command contents in user-visible errors. Typical codes: `unauthorized`, `scope_denied`, `device_offline`, `device_revoked`, `pairing_revoked`, `approval_required`, `path_denied`, `not_found`, `payload_too_large`, `rate_limited`, `call_expired`, `device_timeout`, `local_policy_denied`.


## OpenAI profile-tool and review metadata addendum — 2026-12-03

The existing `who_am_i` tool is the planned authenticated profile tool for OpenAI/ChatGPT. When the OpenAI plugin path is implemented, its advertised tool metadata must additionally include:

- `_meta["openai/profile"] = true`.
- A strict `outputSchema` with a stable, opaque, non-empty `id`; optional display fields may include `name`, `email` and `nickname`.
- The profile ID is derived from the authenticated account represented by the token, remains stable across refresh/reconnect/scope changes, is never reassigned, and must not be an email address or caller-supplied user ID.
- Resolve exactly one profile from validated credentials; do not accept `userId` or account selection in input.

OpenAI's public review scanner imports tool titles/descriptions, input/output schemas, security schemes, `_meta`, annotations, linked UI/CSP metadata and server instructions. Every annotation must reflect actual side effects. The `openWorldHint` is true for public internet/open-ended external resources, and false for bounded private account/device operations.
