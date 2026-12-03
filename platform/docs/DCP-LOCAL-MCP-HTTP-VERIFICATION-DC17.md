# DCP DC17 — Local MCP HTTP Verification

**Date:** 2026-12-03
**Status:** Local Mac runtime and MCP HTTP execution verified. Production Cloud identity deployment and ChatGPT workspace connection remain pending.

## 1. Local service recovery

The canonical DCP.app (1.0.1-beta.101, Build 133) was not running during the initial inspection. Opening the canonical app started its PHP service on the loopback-only address 127.0.0.1:60776.

Verified:
- GET / — HTTP 200.
- GET /api/status — HTTP 200; DCP reports its SQLite local database.
- POST /mcp without a bearer token — HTTP 401 (Bearer MCP token required).
- GET /api/cloud/pairing-pin — HTTP 200; returned a valid local six-digit PIN with cloud_registered=false. After the current 30-second slot expired, the next PIN was valid and different, proving local rotation while Cloud was unavailable.

The service remains bound to loopback. No public or LAN listener was created.

## 2. Authenticated MCP operations

Temporary MCP bearer tokens were created with only the scopes required for each smoke test. The token values were never printed to logs or documentation, and database readback confirmed each temporary token was revoked after its test.

| Operation | Result | Evidence |
|---|---|---|
| MCP initialize | PASS | HTTP 200; server identifies as DCP Core MCP |
| MCP tools/list | PASS | Scoped tools exposed according to token scopes |
| dcp_get_status | PASS | Returned local DCP runtime status |
| dcp_resource_discover | PASS | Discovered the owner-local Gemma 3 1B resource |
| dcp_resource_invoke | PASS | Returned the exact test marker DCP_LOCAL_OK |
| dcp_terminal_execute | PASS | pwd, exit code 0 |
| dcp_fs_read | PASS | Read the DC17 device-identity technical document |

No file write, deletion, process termination or other destructive command was run in this verification.

## 3. Local AI runtime

DCP Local started its bundled llama.cpp engine through its own authenticated local API. The existing Gemma 3 1B Q8_0 model loaded successfully and exposed an OpenAI-compatible API on a loopback-only dynamic port (63000 during this test).

The model was then invoked through the DCP Local HTTP MCP endpoint using dcp_resource_invoke; the response completed and contained DCP_LOCAL_OK. This proves the local MCP-to-resource path without Desktop Commander Remote.

## 4. Cloud identity compatibility finding

The local client owns its UUIDv4 and 256-bit bearer credential. It submits both to:

POST /api/v1/devices/anonymous/register

The current production Cloud route still follows the older behavior: it generates a new UUID and token itself. That response cannot satisfy the new local client's requirement that Cloud confirm the exact supplied device ID with registered=true. Consequently, the local app currently reports Cloud connected=false with an identity-confirmation mismatch.

The private Cloud source now contains an idempotent registration service that:
- accepts the locally generated UUIDv4 and 256-bit token;
- stores only the keyed token hash;
- preserves an existing account link;
- rejects a different token for an existing ID, revoked IDs and token reuse across IDs;
- supports previous APP_KEY hashes during key rotation;
- retains a compatibility path for older clients that omit both local identity fields.

The isolated SQLite contract has 12 passing checks. The complete Cloud contract suite also passes. A disposable HTTP mock integration test of the actual DCP Local CloudService client against the new registrar passed 7/7 checks: connected status, stable ID across retries, one registration only, keyed Cloud token hash, encrypted local token, and persisted registration flag. These source changes are not deployed to production.

## 5. Remaining gates

1. Recover Hostinger's confirmed max_connections_per_hour=500 quota and verify a fresh full database + project backup before any deployment.
2. Deploy the matching Cloud registration implementation, then verify the Mac appears Online from an authenticated 30-second heartbeat and transitions Offline after the 90-second presence window.
3. Create an OpenAI Platform Tunnel and restricted Runtime API key as owner actions; keep the DCP token and Runtime API key separate and protected.
4. Connect from an eligible ChatGPT workspace. The current ChatGPT Go plan is not eligible for custom MCP connections.
5. Complete real second-device pairing and the full DCP Independence Test before stopping Desktop Commander.

This document records local verification only. It does not claim a production Cloud deployment or a ChatGPT Web connection.
