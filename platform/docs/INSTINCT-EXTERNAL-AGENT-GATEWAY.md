# Instinct External Agent Gateway

## Goal

Provide a browser-only HTTPS access adapter for Instinct and other browser-only agents. The agent does not receive MCP, shell access, a LAN address, a DCP device token, an OAuth credential, or a raw DCP Local endpoint.

The stable portal is https://dcp.amradel.com/instinct. The current six-digit DCP header PIN selects the target device. Every new browser session is pending until the owner approves it in DCP.

## Security model

1. The owner selects one local workspace directory and enables the Gateway from the Devices page.
2. DCP Local creates an RSA-3072 key pair. The private key is encrypted with DCP's local Crypto service and stored in local settings. Only the public key and its SHA-256 key ID are registered with Cloud.
3. The portal fetches public keys only (no device names or workspace paths).
4. The browser generates a random 256-bit AES-GCM session key and a random 256-bit bearer token. It wraps the AES key to each registered device public key with RSA-OAEP/SHA-1, then submits the six-digit PIN, agent identity, requested read scope, token and wrapped keys.
5. Cloud matches the PIN to exactly one enabled device using the same HMAC algorithm as the DCP pairing PIN. The current 30-second PIN slot can be consumed once per device. Connection attempts are rate-limited.
6. Cloud stores only the session token hash, metadata, RSA-wrapped AES key, and encrypted request/result payloads. It cannot decrypt workspace content.
7. DCP shows the agent identity and requested scope. The owner must approve or reject each session. Only workspace.read is currently grantable.
8. The browser encrypts workspace.list / workspace.read requests with AES-256-GCM. DCP Local polls Cloud, validates the session and scope for each request, unwraps the AES key locally, validates relative paths against the owner-selected root, and executes read-only operations.
9. DCP encrypts the result with AES-256-GCM and returns ciphertext. The browser decrypts locally. Cloud audit records capability, target category, result and duration, not file content.
10. Owner can revoke an individual session or use the device kill switch to disable the Gateway and revoke every session immediately.

## Limits

- **Architecture review blocker:** this current prototype stores RSA-wrapped session keys and AES-GCM ciphertext messages in Cloud database tables. Cloud cannot decrypt them, but the owner's previously fixed architecture says Cloud is metadata/signaling-only and command/file payloads must use a separately deployed encrypted relay. Treat the database mailbox here as an advisor-review prototype only; do not deploy it to production until it is replaced with the approved opaque encrypted relay transport or the owner explicitly changes that architecture decision.
- Six-digit PIN rotates every 30 seconds and is single-use per device/slot.
- Session absolute expiry: 24 hours.
- Idle expiry: one hour since the last agent action. Status/result polling does not extend idle expiry.
- Owner approval is required for every new session.
- The only granted capability is workspace.read, with workspace.list and workspace.read actions.
- No file writes, deletes, terminal execution, browser interaction, model/provider credentials, OTP/password/payment or raw MCP endpoint.
- Binary files are rejected; single-file reads are capped at 192 KiB.
- Local filesystem access is confined to the owner-selected canonical root and uses DcpFilesystemService path/symlink protections.
- The DCP desktop application must remain running because its current poller is hosted in the local app session. Quitting DCP stops request processing; the next phase should move polling into a supervised background DCP Local worker with reconnect/backoff.
- Public Gateway is not live until the Cloud migration is applied, DCP Cloud API is deployed, DCP_PAIRING_PIN_SECRET (>=32 bytes) is configured, and browser-to-owner E2E tests pass. The hosted Cloud previously returned 404 for /api/v1/pairing-pin; do not claim public pairing is ready before rollout.

## Files

- Cloud routes: platform/cloud/external-agent-api.php
- Browser portal: platform/cloud/external-agent-portal.php
- MySQL schema/migration: platform/cloud/schema.mysql.sql and schema.migrate.sql
- Owner Cloud client: platform/app/Services/CloudService.php
- Local key/crypto/filesystem broker: platform/app/Services/ExternalAgentGatewayService.php
- Owner API: platform/app/Controllers/ApiController.php
- Owner UI: Devices page in PageController.php and app.js

## Tests

Run:
- php platform/tests/external-agent-gateway-contract.php
- php -l on both Cloud PHP files, local service, CloudService and ApiController
- Node syntax check on app.js
- full platform suite

Contract tests cover schema, PIN semantics, single-use/rate limit, owner approval, expiry/revocation, RSA-OAEP and AES-GCM round-trip, local path traversal rejection, UI owner controls and no terminal/MCP exposure.

## Next acceptance gate

1. Deploy Cloud code and migration only after explicit owner approval.
2. Configure DCP_PAIRING_PIN_SECRET securely; never place it in source.
3. Keep DCP Local running and enable the Gateway for one test device.
4. Use a real Instinct browser session to enter the current PIN, verify owner approval, list one project directory, read one small UTF-8 file, revoke the session, and confirm the next request is rejected.
5. Confirm Cloud database contains only ciphertext for request/result messages.
6. Move the poller into a supervised DCP Local worker before calling this production-ready.
