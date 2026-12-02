# DCP — Independent Technical Advisory Brief
**Prepared:** 2 December 2026
**Repository:** https://github.com/AmrAdeldotcom/DCP
**Audience:** Claude, Instinct, Gemini and independent engineering/security reviewers
**Purpose:** Establish one factual baseline, distinguish shipped code from verified behavior, identify blockers, and get outside recommendations before further feature work.

---

## 1. Executive summary

Desktop Connector Platform (DCP) is a local-first desktop application intended to connect local AI runtimes, external AI/agent providers, local MCP tools, and other paired devices through a consistent permission and task-execution layer. Its core is a PHP application with a local SQLite database and native desktop wrappers. It is not intended to reimplement third-party agent runtimes.

The owner’s immediate correction is important:

- **Desktop Commander Remote (DC) and DeepSeek Harness (DSH) are independent upstream products.** DCP installs their official packages system-wide, discovers them through provider plugins, and invokes their supported commands. DCP must not install a DSH Python SDK or put DSH dependencies inside DCP's Python environment.
- **Python belongs only to DCP’s own isolated runtime**, where a feature actually requires it. DC and DSH own their dependencies, authentication, profiles, settings and sessions.
- **Node.js is a shared system-wide prerequisite** for these two Node-based agents. Install it first using the official Node distribution and verify its checksum/version. Then install the upstream packages globally.
- The installation UI must show the real, copyable OS commands and read-only verification steps. A background state flag must never trigger an endless two-second refresh loop.
- The Instinct Gateway is a prototype and is not production-ready. Its current encrypted Cloud database mailbox conflicts with the fixed DCP architecture in which Cloud is metadata/signaling-only and payloads travel over an encrypted relay.

The current source has useful working subsystems and substantial tests, but the product is not an end-to-end finished release. This brief deliberately labels the differences.

## 2. Product boundaries and architecture

### DCP Local
- Native desktop application and local PHP application/API.
- Local SQLite database for DCP configuration, encrypted provider credentials, task/session state and application metadata.
- DCP-owned local MCP host/tool registry and local terminal/session services.
- DCP-owned AI runtime integration, model manager and local model storage.
- DCP-owned isolated runtime prerequisites where required by DCP itself.
- Continues to provide local functionality when Cloud is unavailable.

### External agent providers
An agent is an independently installed upstream product, exposed to DCP through a provider plugin. The provider contract should describe:
- upstream package and update channel;
- system-wide install command and global executable;
- runtime prerequisites and minimum supported versions;
- launch/stop commands;
- protocol type (MCP stdio, HTTP, WebSocket, remote service, web UI, task inbox, etc.);
- health checks and authentication ownership;
- capabilities and required permissions.

AgentService discovers plugins by `type=agent`; adding an agent should not require hard-coding its ID in the main service. Provider-specific adapters may implement different protocols; DCP should not force all agents into one protocol.

### Cloud and remote transport — intended target
- DCP Cloud: identity, device discovery, rendezvous, signaling and session metadata only.
- Transport: encrypted direct P2P when possible, then separately deployed encrypted relay fallback.
- DCP Local: single trusted broker between an external client and local devices.
- Agents/devices: outbound authenticated connections with reconnect/resume; no arbitrary inbound LAN ports.
- Payloads (files, DOM, screenshots, commands, model data) must not be stored or processed in Cloud. Relay sees opaque encrypted packets only.
- DCP Local and local MCP must remain usable during Cloud/relay outages.

## 3. Current implementation — what exists in source

The following items are present in the current local source. Their presence does not automatically mean cross-device production acceptance has passed.

### Core platform
- PHP application and API, SQLite persistence, provider/plugin discovery, local settings and diagnostics.
- Native desktop wrappers for supported desktop operating systems.
- Local MCP host/tool registry, resource registry, terminal session handling and background chat worker/task execution.
- Provider credentials are encrypted by DCP’s Crypto service before storage; list APIs return masked values, not full keys.
- Local AI integration for bundled llama.cpp, model inventory and GGUF handling; Ollama is treated as an external provider/runtime, not silently relocated into DCP.

### Devices and remote operations
- Device identity, pairing requests, heartbeat and permission scopes exist.
- Legacy Device Agent path exists separately: authenticated task polling/result routes, signed task envelopes and approval checks for supported operations.
- Cloud signaling endpoints exist, but the hosted health response previously reported `relay=false` and `transport=signaling-only`.
- Cloud Remote Terminal is a separate path with explicit approval/signature/result handling; it is not a general-purpose remote chat or browser-control path.
- New generic Cloud task dispatch/browser tunnel is incomplete. Do not conflate it with the legacy Device Agent path.

### External agent providers — corrected direction
- Desktop Commander Remote package: `@wonderwhy-er/desktop-commander`; upstream launch command: `desktop-commander remote`.
- DeepSeek Harness package: `@deepseek-ai/dsh`; upstream quick start: `dsh web` (or `npx @deepseek-ai/dsh web`).
- Current package channel is `latest`; DSH is developer preview and may break between versions.
- System-wide Node.js 24 runtime is shared by both. The agent packages are installed into a system-wide npm prefix. The processes themselves must run as the logged-in user, not root/Administrator.
- DCP verifies package manifest, executable, Node compatibility and actual process/health. DC device authorization is distinct from DCP Cloud OAuth. DSH owns model/provider credentials.
- The installer must never run `$BIN --help` as a health check: this starts the agent/CLI and is not a reliable package verification step.
- npm v12 may block package lifecycle scripts unless explicitly allowed. DC’s required upstream package and Puppeteer lifecycle scripts need a narrow allow-list; do not enable arbitrary package scripts globally.

### Instinct External Agent Gateway — prototype only
Source currently includes:
- an HTTPS portal route;
- a DCP Local key/crypto/filesystem broker;
- owner approval/reject/revoke controls;
- rotating device PIN integration;
- encrypted browser request/result payload prototype;
- workspace read/list scope only;
- path confinement and bounded text reads;
- contract tests for RSA-OAEP/AES-GCM round-trip and path traversal rejection.

**Critical architecture blocker:** the current prototype stores encrypted request/result ciphertext in Cloud database tables as a mailbox. Although Cloud cannot decrypt that ciphertext, the owner’s fixed architecture requires Cloud to hold metadata/signaling only and payloads to use a separately deployed encrypted relay. Do not deploy this mailbox implementation to production without either replacing the transport with the approved relay or obtaining an explicit architecture change from the owner.

## 4. Current installer requirements

### Required install order
1. Detect OS, architecture, supported libc/runtime and administrator capability.
2. Install/verify the official system-wide Node.js runtime (currently Node 24; use the official upstream distribution and SHA-256 manifest/MSI verification).
3. Install the selected official upstream package globally:
   - `npm install --global @wonderwhy-er/desktop-commander@latest`
   - `npm install --global @deepseek-ai/dsh@latest`
   DCP may use its dedicated shared system prefix rather than the OS user's private npm prefix, but it must remain system-wide and discoverable by every logged-in user.
4. Verify package name/version, global executable and Node version. Do not start the process as root.
5. Start DC as the logged-in user with `desktop-commander remote`; complete the upstream browser device verification.
6. Start DSH as the logged-in user with `dsh web`; verify its process and loopback Web UI health. Configure model/provider credentials inside DSH itself.

### Required UI behavior
- Show OS-specific install commands in copy/paste form.
- Show independent verification commands for Node, package, executable, process and health/authentication.
- Let the user choose DCP-run action or copy the command into a native terminal.
- Separate installation success from process running, connection, authentication and model configuration.
- A failed/terminated installer must return a clear failed/interrupted state and re-enable Retry.
- No endless polling loop. No usage/account query should run as a side effect of installation-state refresh.
- DC monthly remote-call usage and DSH local usage statistics are optional diagnostics, not installation health checks; do not query them automatically in the installer card.
- Do not install DSH SDK/Python packages. DCP's Python environment is only for DCP-owned functionality.

### Cross-platform acceptance
For each OS (Windows, macOS Intel/Apple Silicon, Ubuntu/Linux x64/ARM64):
- fresh install with Node absent;
- existing compatible system Node;
- incompatible Node;
- existing user-managed DC/DSH installation and existing credentials;
- canceled elevation;
- package lifecycle script handling;
- partial npm install and retry;
- status after successful install, failed install, killed installer, agent stopped and agent running;
- launch as normal logged-in user;
- restart and verify auth persistence;
- confirm no change to DCP UserData, SQLite, master key, models, user profiles or device identity.

## 5. Known defects and open work

### P0 — Installer reliability
- Earlier Ubuntu run installed 644 npm packages, then an obsolete `$BIN --help` probe started/terminated the agent and the script subsequently reported a shell syntax error. The package being present is not a completed install acceptance.
- The UI displayed DC as Installing after the process had stopped. State needs a real installer PID/liveness check and an interrupted/failure state.
- The Connections UI recursively called `loadAgents()` every ~1.8 seconds while state said installing. That also re-triggered unrelated usage queries. This loop must be removed.
- DCP’s Python prerequisite message incorrectly referred to a DSH SDK; this wording must be corrected and no DSH SDK installed.
- The VM screenshot showed DC “Checking account…” and DSH “Reading local usage…” panels despite there being no running agent service. Those usage calls are unrelated to install and must not be auto-triggered.
- The current local source has been corrected in this workstream, but the Ubuntu VM still needs the corrected files copied, a fresh status check and actual DSH install/launch acceptance. Do not claim this is complete until the VM verifies it.

### P0 — Instinct Gateway and Cloud boundary
- Replace Cloud DB ciphertext mailbox with the approved encrypted relay transport.
- Deploy Cloud route/migration/secret only after owner approval.
- Validate PIN one-time semantics, nonce/replay protection, request/result correlation, approval/revocation races, idle/absolute expiry and reconnect.
- Real Instinct browser → portal → owner approval → DCP Local → workspace read → encrypted result → revoke E2E is still required.
- A background supervised local worker is required before production; current poller depends on the desktop app being open.

### P1 — Permissions and dispatch
- Keep three separate routes clear: legacy Device Agent polling, Cloud Remote Terminal, and new Cloud paired-device dispatch.
- Complete per-device Read / Read-Write / Full Trust with target-side revalidation, explicit capability boundaries and immediate revoke.
- Unify Remote Task Dispatch only after the above paths are independently documented and tested. Correlate each request/result to the originating chat, target device, grant, expiry and approval record.
- Do not treat @mentions, inbox targeting or signaling as proof of dispatch/execution.

### P1 — Browser access
- Stage A: existing Chromium/Firefox browser extension plus local MCP bridge; DOM/accessibility/text first, screenshots on demand.
- Stage B: standalone DiGiPL Chromium shell after Stage A works.
- Stage C: remote browser bridge through DCP Local with read vs interaction grants.
- Stage D: local OCR fallback for Arabic/English/RTL only when DOM/accessibility data is insufficient.
- The DP-Browser GitHub repository was previously empty (size 0); no standalone browser binary should be claimed.

### P2 — Release and distribution
- Cross-platform installer/build/update flows need real clean-install, upgrade, rollback and data-preservation tests.
- Keep build/version metadata, signing, package exclusions and release acceptance separate from feature completion.
- Do not claim a release is stable merely because source contracts pass.

## 6. Current test evidence and limitations

Previously observed in this workstream:
- PHP syntax checks for changed services/controllers passed.
- JavaScript syntax check passed.
- Unix shell syntax checks passed for the changed agent/Node installers.
- Agent provider contract tests passed before the latest UI/installer edits; rerun after these edits.
- Gateway cryptography contract tests previously passed RSA-3072 OAEP and AES-256-GCM round-trip; filesystem traversal rejection passed.
- Full platform suite passed earlier in this workstream, before the latest installer/UI edits; rerun now.
- Ubuntu preflight previously passed for both agents. Ubuntu currently has Node v24.22.3 and Desktop Commander package @wonderwhy-er/desktop-commander@0.3.4 in the global prefix, but the installer state is stale and no process was detected. DSH was not yet installed at the time of the last check.
- No real Instinct end-to-end test has passed.
- No Cloud migration/deploy/secret change/relay deployment has been performed.

Contract tests are not substitutes for live OS installs or cross-device E2E tests.

## 7. Secret and repository hygiene

- Never place API keys, OAuth tokens, private signing keys, device identity files, `~/.dsh`, `~/.desktop-commander-device`, DCP UserData, SQLite databases or master keys in Git.
- The current local repository history scan for common provider-token/private-key patterns returned no matches. This is a pattern scan, not a guarantee that every secret format or every remote historical ref has been audited.
- GitHub default-branch code search did not find obvious `sk-proj-`, `ghp_`, `OPENAI_API_KEY` or DCP pairing-secret values. A match for the literal text “BEGIN PRIVATE KEY” was only a validation string in a signing script, not key material.
- A release-signing secret name appears in project docs as a configuration reference; the secret value itself was not found.
- If a credential was ever exposed, revoke/rotate it at its issuer first. Removing a string from the latest tree does not invalidate a leaked token or erase Git history.
- The MemoryVault scan found no obvious live API/GitHub token values in DCP project memory. It found only false-positive references in bundled documentation/test fixtures. Do not delete generic references to keys or secret-handling policy.

## 8. Questions for independent reviewers

Please return findings in this order:
1. **Critical blockers** with concrete exploit/failure scenario and exact file/line.
2. Installer correctness on Windows/macOS/Linux, especially official upstream package commands, npm lifecycle scripts and retry behavior.
3. Whether the provider abstraction can support agents with MCP stdio, HTTP, WebSocket, local web UI and remote task APIs without special-case sprawl.
4. Gateway cryptography/protocol review and the smallest change needed to obey Cloud metadata-only + encrypted relay.
5. Permission model and target-side enforcement gaps.
6. Test gaps and minimal live acceptance matrix.
7. Complexity reductions that prevent repeated work and loops.
8. Prioritized fixes: before merge / before deployment / later.

Please do not change repository files, deploy Cloud, rotate secrets, or open a PR. This is advisory review only.

## 9. Owner decisions that must remain authoritative

- DC and DSH are independent external agents, not DCP-managed runtimes.
- Install their official packages system-wide; DCP uses them through provider plugins.
- DCP Python environment is isolated and belongs only to DCP.
- Use official upstream install commands and make them visible/copyable in the Installer Assistant.
- Agent processes run as the logged-in user; only system-wide install is elevated.
- Cloud is control-plane metadata/signaling only; payloads use encrypted P2P/relay.
- DCP Local remains usable without Cloud.
- Do not remove or reset user data, credentials, profiles, models or device identity during repair.
- Do not report an item complete until its actual acceptance gate passes.
