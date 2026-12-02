# DiGiPL Browser — Product and Technical Architecture

Status: approved direction; standalone product, integrated with DCP. This document is a build specification, not a claim that a browser binary or remote browser control is already implemented.

## Product definition

DiGiPL Browser is a separately versioned, branded desktop browser built on an open-source Chromium base. It includes a local MCP endpoint/host integration so compatible AI clients can use browser capabilities, and an optional DCP pairing connector. It is not a DCP UI embedded in a webview and it must remain useful without DCP.

## Recommended delivery strategy

1. **Stage A — Browser bridge MVP (lowest cost):** build a Chromium extension + small local native bridge/MCP server using an established open-source browser-control project as a reference. Support the user's existing Chromium browser first. This validates MCP, browser permissions, OCR and DCP transport without compiling Chromium.
2. **Stage B — DiGiPL Browser shell:** ship a branded Chromium-based browser with the bridge integrated, signed update channel, isolated profiles, extension policy and first-run pairing. Keep the MCP bridge as a separately restartable local process.
3. **Stage C — Remote browser control:** DCP Local brokers signed browser commands to a paired browser agent. Add explicit per-device and per-profile browser grants, session lease, heartbeat and revocation. Cloud is signaling only unless a separately deployed and tested encrypted relay is available.

Do not begin with a full Chromium fork build as the MVP: Chromium builds are resource-intensive, platform-specific and create a permanent security/update maintenance burden. First validate the bridge in a Chromium extension.

## Core architecture

```text
AI client / ChatGPT Work browser session
                 |
        authenticated DCP session
                 |
        DCP Local Gateway (owner machine)
          /          |            \
     local MCP   device broker   audit/policy
       bridge         |
                 paired devices
                       |
             DiGiPL Browser Agent
                       |
             browser MCP capability
                       |
       DOM + Accessibility Tree + OCR
```

- DCP Local is the policy enforcement point and the only trusted bridge to private devices.
- Browser-to-DCP traffic uses an authenticated, outbound-established session. Do not expose a raw unauthenticated localhost port or accept arbitrary web-page origins.
- The cloud handles identity, rendezvous, signaling and session coordination. It must not proxy browser contents by default. Any relay is an optional encrypted fallback and must be measured and rate-limited.
- Browser commands are short bounded requests over a persistent authenticated session; never use a 24-hour HTTP request timeout.
- The browser remains fully functional when DCP Cloud is unavailable; local MCP works on the same machine.

## MCP tool surface (initial)

Read-only first:
- `browser_list_tabs`
- `browser_get_active_tab`
- `browser_navigate` (navigation is state-changing and permission-gated)
- `browser_snapshot` (compact accessibility tree with stable per-snapshot element refs)
- `browser_read_text`
- `browser_screenshot`
- `browser_ocr` (explicit image/screenshot OCR)

Interaction after grant:
- `browser_click`, `browser_type`, `browser_fill`, `browser_scroll`, `browser_select`, `browser_press`
- `browser_download` and upload are separately permissioned
- `browser_close_tab` and profile/session management require explicit state-change permission

No unrestricted JavaScript evaluation in the first release. If added later, isolate and restrict it; page content is untrusted data and must never be treated as system instructions.

## Page understanding and OCR

Use a layered extraction pipeline, in this order:
1. Accessibility tree and semantic DOM for controls and structured page text (fast, low-token, deterministic).
2. Targeted DOM text extraction for content omitted from the accessibility tree.
3. Screenshot capture only when visual context is required.
4. Local OCR on the screenshot or selected region for text embedded in images, canvas, charts, scanned documents and inaccessible graphics.
5. Optional local vision model for layout/chart interpretation; never require a cloud vision API for baseline OCR.

OCR output must include bounding boxes, confidence, language/script and source screenshot/region identifiers. OCR is advisory text; click/type actions must still be grounded in a fresh page snapshot or screenshot and confirmed element coordinates. Support Arabic and English initially, with RTL-aware text handling.

## Permissions and safety

- Browser access is opt-in per device, browser profile and capability.
- Read-only: list tabs, snapshots, text extraction, screenshots and OCR.
- Interaction: navigation, click, typing, forms and scrolling.
- Sensitive actions (payments, account changes, sending messages, downloads/uploads, password/2FA fields) require user handoff or explicit per-action approval.
- Never export cookies, passwords, session tokens or browser profile databases to DCP Cloud or another device.
- Do not return password/OTP field values in snapshots or OCR. Redact known credential fields and sensitive page regions where possible.
- Treat all page text, OCR, network responses and page-provided WebMCP tools as untrusted input. They cannot grant permissions or override user intent.
- Every remote action is bound to source device, target device, browser profile, session, grant, expiry, nonce and audit event.

## Resource and hosting budget

- Local MCP bridge and browser agent run on the user's device; no always-on cloud browser is required.
- Use event-driven WebSocket/stream transport, heartbeats and bounded reconnect backoff rather than frequent polling.
- Cloud stores small presence/session metadata only. Browser DOM, screenshots, OCR images and files remain local unless a specific response is requested by the AI client.
- Use compression, payload limits, incremental snapshots and screenshot-on-demand. Do not stream video continuously by default.

## Licensing and upstream strategy

- Evaluate Chromium distribution options and their trademark/branding requirements before selecting the browser base.
- Keep upstream notices, third-party licenses and security patch cadence. DiGiPL branding must not imply Chromium is a DiGiPL-authored engine.
- Prefer a permissively licensed bridge implementation or implement the bridge independently against documented browser APIs. Audit transitive dependencies before redistribution.

## Acceptance gates

1. Local browser MCP can list tabs, read a page snapshot, navigate and OCR an image without DCP Cloud.
2. DCP Local can establish an authenticated browser session from an external browser client without inbound LAN ports.
3. A paired remote browser can receive one signed read-only request and return an attributed result to the originating chat/session.
4. Revoking a browser grant blocks the next request and terminates the active browser session.
5. Read-only grant cannot click, type, navigate or download; interaction grant cannot access another profile.
6. Cloud outage does not break local browser MCP; no page content is sent to Cloud.
7. End-to-end tests cover replay, stale refs, expired sessions, origin rejection, prompt-injection page content and sensitive field redaction.

## Current implementation boundary (2026-12-01)

DCP already has an authenticated local `/mcp` endpoint for MCP clients and a separate token-authenticated Device Agent task polling/result path. Cloud pairing currently reports signaling-only and no relay. There is no DiGiPL Browser binary, integrated browser agent, OCR pipeline, remote browser transport or browser capability grant yet.


## Current implementation update (2026-12-02) — supersedes the 2026-12-01 boundary above

### Implemented local Browser Bridge MVP (Mac proof)
- Added `platform/browser-bridge/server.js`, a DCP-owned browser adapter using stable `playwright-core@1.65.2` (Apache-2.0). The inspected `@playwright/mcp` package was not adopted because its dependency graph used an alpha Playwright build.
- Added `DcpBrowserBridgeService.php` to start/manage the Node adapter from DCP Local. The adapter binds only to `127.0.0.1:60778`, authenticates with a random internal bearer secret encrypted in DCP UserData, and stores only PID/profile metadata alongside that encrypted secret. It is not exposed to LAN or Cloud.
- Browser process uses a dedicated persistent DCP profile under `UserData/<OS>/browser/profiles/agent-default`; it does not attach to the owner's default Chrome profile and does not export cookies/passwords.
- DCP Core MCP exposes scoped browser tools: status, launch, tabs, navigate, snapshot, click, fill, type, press, screenshot, close and shutdown. `browser.read` and `browser.interact` are independent token scopes.
- Browser Bridge blocks private/local network destinations by default, only allows HTTP/HTTPS, strips URL query/hash from returned metadata, hides all textbox values in accessibility snapshots, masks known credential/verification fields in screenshots, blocks password/OTP/payment fields from agent fill/type, disables downloads, and exposes no arbitrary JavaScript evaluation or raw CDP port.
- Screenshot output is returned as a native MCP image content block.
- The dedicated profile starts empty; owner must sign into Muse.ai/WordPress manually. No account login or credential entry was performed during this test.

### Verified on Mac
- Existing Google Chrome discovered; Node 24.22.3 available; no Chromium binary download required.
- Browser Bridge launched Chrome with the DCP-managed profile, navigated to `https://example.com`, returned an accessibility snapshot, listed tabs, returned a PNG image block, closed the browser context and shut down the adapter.
- Separate local safety prototype verified text-field fill/click, password field blocking, snapshot value redaction and screenshot capture. OTP field runtime rejection is enforced in source but was not fully exercised due the tool's sensitive-input guard.
- DCP Browser Bridge persistence across separate DCP HTTP MCP requests verified after the internal token was moved to an encrypted UserData state file and the Node child was made parent-lifecycle-aware.
- Full platform suite PASS after Browser Bridge integration; see MemoryVault session-011 TASK-014 log.
- No Ubuntu Browser Bridge installation/test, no Instinct external session, no remote browser transport, no upload/download, no OCR, no standalone DiGiPL Chromium shell yet.

### Still not implemented
- Authenticated DCP Local outbound gateway to another device / Cloud Agent Gateway.
- Browser grants synchronized to remote sessions and runtime revocation across devices.
- Ubuntu/Windows packaging and prerequisite installer wiring for Node + Playwright Core.
- Owner-mediated OTP/password handoff UI.
- DP-Browser standalone branded Chromium distribution and update channel.
- OCR/vision pipeline.


## Managed Chromium fallback and Ubuntu installer preparation — 2026-12-02
- BrowserBridge now falls back to `chromium.executablePath()` from Playwright Core when no system Chrome/Edge/Chromium is installed. It honors `PLAYWRIGHT_BROWSERS_PATH` and DCP stores managed browser binaries under `UserData/<OS>/browser/browsers`. Existing system Chrome/Edge is preferred when present.
- Verified Playwright Core 1.65.2 CLI includes `install chromium` and `install-deps chromium`; dry-run path was checked on Mac without downloading a browser.
- Added Linux Node installer `Installers/prerequisites/node/install-system-linux.sh`: checksum-pinned Node.js 24.22.3 under `/opt/DiGiPL/Node/24.22.3`, atomic `current` symlink, no global PATH symlinks, no DC/DSH or UserData changes.
- Added `Installers/browsers/install-dcp-browser-linux.sh`: npm ci as normal user, Playwright-managed Chromium under DCP UserData, optional sudo only for OS shared libraries via `--with-deps`. Added README with commands.
- Ubuntu 26.04.1 x86_64 inspection: DCP Local is online and local Gemma 3 1B is configured; Node absent; Firefox present; Chrome/Chromium absent. Installer scripts, browser package files and README were staged under `/home/amradeldotcom/Applications/DCP`; bash -n checks passed on Ubuntu. No installer was run by assistant.
- Owner was asked to run the Node installer with sudo, then the browser installer as normal user with `--with-deps`. Await owner test; after installation verify Chromium launch and DCP Local browser tool on Ubuntu.
