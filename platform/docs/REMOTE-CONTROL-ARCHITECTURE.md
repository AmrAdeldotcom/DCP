# DCP Remote Control and Browser Access — Product Requirements

Status: owner-approved direction; implementation must be tracked by capability and must not be represented as complete until verified end to end.

## Product goal

DCP Local is the trusted control plane for the current computer. A browser-based ChatGPT/Work session must be able to reach DCP Local through an authenticated outbound tunnel and, through DCP Local, reach explicitly paired devices. Desktop Commander (DC) must not be a prerequisite for this browser workflow.

## Browser-to-local access

- DCP Local establishes and maintains an authenticated outbound connection to DCP Cloud; the browser must never need inbound access to a private LAN address or localhost.
- The browser authenticates to the DCP Local session through a short-lived, revocable session credential.
- DCP Local brokers permitted operations to the local machine or an authorized peer device.
- Cloud is the rendezvous/signaling and session coordination layer. Do not claim relay/control exists while the service only supports signaling. Build an authenticated tunnel/relay or a verified peer transport before exposing remote actions.
- ChatGPT/Work browser access must work without Desktop Commander. DC and DSH are optional local capabilities, not transport dependencies.

## Device invitation and session lifetime

- A device pairing code is independent of account sign-in and remains valid for 24 hours.
- A shareable invitation URL identifies the inviting device; the recipient enters a rotating PIN that changes every 30 seconds.
- The 30-second lifetime applies only to the rotating PIN/challenge, not to an established authenticated session.
- The connection/session lease should remain valid for up to 24 hours with automatic heartbeat/reconnect and explicit revocation. Do not implement a 24-hour HTTP request timeout; network requests need bounded timeouts while the authenticated session persists independently.
- The invitation owner selects permissions before copying or sending the URL. The recipient sees the requested permissions and must accept them.
- Device ID, URL possession, pairing, presence, and signaling do not by themselves authorize execution.

## Permission tiers

1. **Read Only** — inspect permitted device status, approved workspace files, model/provider metadata and read-only resources. No writes, shell execution, or control actions.
2. **Read / Write** — Read Only plus explicitly scoped file writes and Terminal operations as the current OS user; Local AI can be used through the target device's approved local model/provider. Destructive or privileged actions still require explicit approval and must not silently elevate privileges.
3. **Full Trust** — Read / Write plus explicitly granted DC, DSH and API/resource integrations. API credentials remain on the owner device and are never copied to the requesting device or exposed to the browser. Full Trust remains revocable and auditable.

Permissions are additive by tier. The grant is bound to the specific source device, target device, invitation, expiry, and capability set. Revocation must take effect on the next authorization check and close active sessions.

## Chat device mentions

- Typing @ or using the explicit @ Device control opens a searchable picker of online/authorized devices and available agents.
- Selecting a device attaches it to the current chat turn and makes its authorized capabilities available to the assistant through DCP Local.
- A mention is not merely descriptive prompt text: when the user asks the device to inspect, answer, or act, the message must be delivered through the authenticated device channel and the response returned to the same chat thread.
- If the peer is offline, not granted, or its channel is unavailable, show that state and do not pretend the remote device received the message.
- Multiple devices may be selected in one turn; responses must be attributed to the originating device.

## Execution and AI routing

- Local AI requests can be routed to the selected peer's running llama.cpp model, or to an API provider such as DeepSeek configured on the owner device.
- DeepSeek/API calls use the owner-local encrypted provider record. Never export API keys to another device or browser.
- DC and DSH can be invoked on a peer only with Full Trust and an explicit, auditable operation grant.
- Every remote operation is authorized by the target DCP Local agent, scoped to the grant, authenticated, replay-protected, and logged. Terminal commands execute as the current OS user unless the user separately approves an OS-native elevation prompt.

## Reliability and security invariants

- Separate pairing-code expiry, rotating-PIN expiry, connection/session lease, heartbeat cadence, and per-request network timeout; never conflate them.
- The session must survive window focus changes, minimize, sleep/wake and transient network loss; reconnect with bounded exponential backoff and jitter.
- Use signed device identity, end-to-end authenticated envelopes, nonces/replay protection, per-device capability checks, revocation checks and audit records.
- Cloud must not store raw shell commands or provider secrets. If it relays opaque payloads, payloads remain end-to-end encrypted and size/rate limited.
- Show truthful states: paired, online, signaling, authenticated session, authorized capability, and active operation are distinct states.

## DiGiPL Browser (separate product)

- Build a separately versioned DiGiPL-branded Chromium-based browser; it remains useful without DCP.
- Start with a Chromium extension plus local MCP bridge to validate the browser tool surface before taking on the cost of a full Chromium distribution.
- DCP Local brokers authenticated browser requests to paired browser agents. Cloud remains signaling/rendezvous only until encrypted relay is separately implemented and tested.
- Browser understanding is layered: accessibility tree/semantic DOM first, targeted text extraction second, screenshots only when needed, then local OCR for text embedded in images/canvas/charts. Optional local vision models are additive, not required for basic OCR.
- Keep browser profiles, cookies, credentials, screenshots and OCR source images local. Grant access per browser profile and capability. Read-only and interaction grants are distinct; sensitive actions require user handoff/approval.
- The full product specification is `DIGIPL-BROWSER-ARCHITECTURE.md`.

## Current known implementation boundary (2026-12-01)

- DCP Cloud currently provides device identity, pairing, presence and signaling; its health response explicitly reports relay:false and transport:signaling-only.
- Existing chat @ selection adds device metadata as context only. It does not deliver a chat message to the peer or dispatch an action.
- Existing remote terminal approval is a separate exact-command flow and does not constitute general remote chat, remote workspace, or browser-to-local relay.
- The 24-hour pairing/session lifetime and rotating 30-second PIN require the corresponding hosted Cloud routes and database migration to be deployed before the behavior is active in production.
