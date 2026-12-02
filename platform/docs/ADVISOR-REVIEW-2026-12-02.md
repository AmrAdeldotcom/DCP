# DCP Advisor Review Pack — 2026-12-02

## Request to Claude / Instinct / Gemini

Please review the current DCP implementation and the two workstreams below as independent senior architecture/security reviewers. Do not assume the code is production-ready. Return:
1. Critical/blocking findings first, with file/line references.
2. Security and correctness issues, including concrete attack/failure scenarios.
3. Cross-platform install/runtime problems.
4. Missing tests and a minimal end-to-end acceptance plan.
5. Improvements that reduce complexity or eliminate repeated implementation loops.
6. A prioritized recommendation: fix before merge / fix before deployment / later enhancement.

Please do not make repository changes or deploy anything. This is an advisory review only.

## Workstream A — independent system-wide agent providers

### Owner intent

Desktop Commander Remote and DeepSeek Harness are independent upstream products. DCP consumes them; it must not fork their runtimes, vendor them into DCP's private runtime, or assume DSH is the only supported agent. DCP should support multiple external agents by registering provider plugins.

### Current design

- One system-wide Node.js runtime is installed from official Node.js v24.22.3 distribution archives/MSI, with SHA-256 verification against the official checksum manifest.
- Linux/macOS runtime root: `/opt/DiGiPL/Node/current`.
- Windows Node.js uses the official MSI system installation under Program Files.
- Global agent npm prefix:
  - Linux/macOS: `/opt/DiGiPL/Agents`
  - Windows: `%ProgramFiles%\DiGiPL\Agents`
- Official upstream packages are installed with npm global prefix:
  - Desktop Commander Remote: `@wonderwhy-er/desktop-commander@latest`, Node >=22.12.0, launched as `desktop-commander remote`.
  - DeepSeek Harness: `@deepseek-ai/dsh@latest`, Node >=24.9.0, launched as `dsh web --no-open`. DSH is a developer-preview product; latest channel can change or break.
- Node/agent installation runs elevated only for system-wide files. Agent processes run as the logged-in user, never root/SYSTEM.
- Existing user-managed installs, npm caches, device identities, DSH profiles, credentials, sessions, DCP UserData and models are preserved. No legacy cleanup is part of the new install path.
- The Installer Assistant has native install commands and read-only verification commands for Windows, macOS and Linux.
- Installer status checks actual package manifest/version, global executable, supported system Node, process and provider-specific health/auth. HTTP 200 alone is not proof of DSH authentication.
- The Unix installer is release-agnostic across supported Ubuntu versions; it checks actual OS/architecture/glibc ABI, not the VM display label. Node 24 Linux requires glibc >=2.28.
- Linux elevation uses pkexec and falls back to a temporary zenity/kdialog sudo askpass helper if no Polkit authentication agent is available. The helper is deleted after the prompt; password is not stored or logged.
- Windows UAC and macOS administrator prompts are separate OS flows.

### Provider plugin model

AgentService discovers all plugins with `type=agent`; it does not hard-code the Desktop Commander/DSH provider IDs. A provider plugin declares upstream package, version channel, global executable, minimum runtime, launch args, optional health URL, auth ownership and capabilities, then provides a driver implementing AgentAdapter plus optional install/start/stop methods.

Review whether this abstraction is sufficient for other agents with different protocols (MCP stdio, HTTP, WebSocket, local web UI, task inbox), and recommend a clean capability/health contract that does not force every provider into one protocol.

### Installer review questions

- Are the official upstream packages and launch commands correct for all three OS families?
- Is global npm prefix layout correct for scoped packages on Linux/macOS/Windows?
- Are Node.js official archives/MSI hashes verified correctly, including ARM64 and x64?
- Are Node minimum versions correct and handled without over-pinning agent patch versions?
- Are elevation prompts robust in GNOME/Wayland, macOS GUI apps and Windows UAC?
- Are symlink collision checks and package updates safe?
- Is the latest channel acceptable, or should DCP provide latest/stable/pinned choices?
- What are the best status semantics for installed / running / connected / authenticated / device-authorized?

## Workstream B — InstInct browser-only External Agent Gateway

### Goal

A browser-only agent (Instinct) can request owner-approved read access to a DCP workspace through a stable HTTPS portal. It must not receive MCP, a raw DCP Local endpoint, LAN access, a device token, an OAuth credential, a shell, or owner passwords/OTPs.

Stable portal: `https://dcp.amradel.com/instinct`

### Flow

1. Owner selects a local workspace root and enables the Gateway in DCP's Devices page.
2. DCP Local creates an RSA-3072 key pair. The private key is encrypted using DCP's local Crypto service and stored locally. Cloud receives only the public key and key ID.
3. Portal obtains public keys only; it does not reveal device names or workspace paths before PIN verification/owner approval.
4. Browser generates a random 256-bit AES-GCM session key and a random 256-bit session bearer token. It wraps the AES key to each public key using RSA-OAEP/SHA-1, then submits the current six-digit PIN, agent identity, requested scope and wrapped key.
5. Cloud matches the device-bound PIN using the same HMAC derivation as DCP's rotating pairing PIN. The current 30-second slot is single-use per device; PIN attempts are rate-limited.
6. Cloud stores only metadata, a hash of the session token, RSA-wrapped AES key, and AES-GCM ciphertext request/result payloads. Cloud cannot decrypt workspace data.
7. Each new session requires owner approval in DCP. Current grant allowlist is only `workspace.read`.
8. Browser submits encrypted `workspace.list` / `workspace.read` actions. DCP Local polls Cloud, validates the session and scope for each request, decrypts locally, validates paths against the owner-selected root, and executes read-only operations through DcpFilesystemService.
9. DCP encrypts the result locally and posts ciphertext. Browser decrypts it. Cloud audit stores capability/target category/result/duration, not file content.
10. Owner can revoke one session or use a device kill switch to revoke every session immediately.

### Session/security rules

- Six-digit device-bound PIN, 30-second rotation, single-use per device/slot.
- 24-hour absolute expiry, one-hour idle expiry. Polling status/results does not extend idle expiry; actual agent actions do.
- Explicit owner approval for each new session.
- Session token is random 256-bit and stored hashed on Cloud.
- AES-256-GCM encrypts request and result payloads. RSA-3072 OAEP wraps the AES key to the DCP Local public key.
- Cloud does not store plaintext file contents. The current prototype does store encrypted request/result ciphertext in Cloud DB; this is an explicit architecture blocker described below.
- Local filesystem access is confined to an owner-selected canonical root. Path traversal and symlinks are blocked by DcpFilesystemService. Binary files are rejected; a single file read is capped at 192 KiB.
- No writes, deletes, terminal, browser interaction, model/provider credentials, OTP/password/payment, or raw MCP endpoint in the current MVP.
- DCP's poller currently runs from the local desktop app's JS session every five seconds. DCP must remain running/open to process requests. A supervised background DCP Local worker with reconnect/backoff is a required production follow-up.

### Gateway review questions

- **Explicit architecture conflict for review:** the current prototype uses Cloud database tables as an encrypted mailbox for requests/results. Although the Cloud cannot decrypt the AES-GCM payloads, the owner's prior fixed architecture says Cloud is metadata/signaling-only and command/file payloads travel through a separately deployed encrypted relay. This mailbox is therefore an advisor-review prototype, not production-approved. Recommend a compliant relay transport and identify the smallest safe migration path.
- Is browser WebCrypto RSA-OAEP/SHA-1 + AES-GCM interoperable with PHP OpenSSL's OAEP/GCM implementation across supported browsers?
- Is the key wrapping and Cloud opaque-ciphertext design sound? Should the protocol use a reviewed library/protocol instead?
- Are single-use rotating PIN, rate limits, session token hashing, 24h/1h expiry, replay protection and immediate revoke sufficient?
- Check race conditions between owner approval/revoke, Cloud inbox polling, result submission and idle expiry.
- Review MySQL schema/migrations, indexes, foreign keys and transaction semantics.
- Is the stable portal + PIN UX sufficiently clear for a browser-only agent?
- Is a browser portal with a small built-in WebCrypto script compatible with Instinct's browser automation model, even though the agent itself cannot execute arbitrary JS?
- How should the poller move into a supervised DCP Local worker without making local MCP depend on Cloud?
- If a web terminal is ever added, recommend a secure model (per-command approval, restricted scopes, PTY lifecycle, audit, expiry, revoke). Do not recommend unrestricted raw shell access based only on an invite link/PIN.

## Current verification and deployment status

- Source branch at review start: `feature/local-ai-runtime-discovery`, HEAD `35ba4fc97b6ecb79ac89b3c7e4491921bea91895`.
- Source worktree was already heavily dirty before this task. Only the explicitly listed installer/provider/gateway files should be included in the advisor branch; do not reset or clean the worktree.
- Ubuntu VM label was stale. SSH reports Ubuntu 26.04.1 LTS x86_64, glibc 2.43.
- Ubuntu DC and DSH non-privileged preflight: PASS. System Node.js was absent before install; official Node 24.22.3 will be installed once as the shared system prerequisite. No existing global DC/DSH command or /opt/DiGiPL tree was present before installation.
- Ubuntu DCP app package was locally refreshed after timestamped backups. No UserData/SQLite/master key/models/DSH user profile/device identity was removed.
- Mac Intel macOS 14.7.1 compatibility preflight previously passed for Node and DSH package platform.
- Full platform test suite: PASS (exit 0). Agent provider contract, Gateway contract, Mac UI regression and PHP/JS/Shell syntax checks pass.
- Gateway cryptography contract test verifies RSA-3072 OAEP key wrapping and AES-256-GCM round-trip. Filesystem contract verifies list/read and path traversal rejection.
- Cloud production has NOT been deployed. Hosted `/api/v1/pairing-pin` previously returned 404. Cloud schema migrations have NOT been applied, and `DCP_PAIRING_PIN_SECRET` has not been configured/verified in production.
- No real Instinct-to-DCP Local end-to-end test has been performed. Do not call the public Gateway operational until Cloud deployment, secret configuration, migration and E2E acceptance pass.
- No web terminal or write scope is implemented.
- No production deploy, Cloud migration, secrets change or relay deployment was performed.
- No commit, push or release should be made from the dirty working branch without selecting the exact staged file list and reviewing the diff.

## Files changed in this workstream

### Installers/providers
- Installers/agents/install-agent-system-unix.sh
- Installers/agents/install-agent-system-windows.ps1
- Installers/agents/install-agent-unix.sh
- Installers/agents/install-agent-windows.ps1
- Installers/prerequisites/node/install-unix.sh
- Installers/prerequisites/node/install-system-linux.sh
- Installers/prerequisites/node/install-macos.sh
- Installers/prerequisites/node/install-windows.ps1
- Installers/prerequisites/node/README.md
- platform/app/Services/SystemAgentRuntime.php
- platform/app/Services/AgentService.php
- platform/app/Services/ManualInstallAssistantService.php
- platform/plugins/agents/desktop-commander/plugin.json
- platform/plugins/agents/deepseek-harness/plugin.json
- platform/docs/EXTERNAL-AGENT-PROVIDERS.md

### Instinct Gateway
- platform/cloud/external-agent-api.php
- platform/cloud/external-agent-portal.php
- platform/cloud/schema.mysql.sql
- platform/cloud/schema.migrate.sql
- platform/app/Services/ExternalAgentGatewayService.php
- platform/app/Services/CloudService.php
- platform/app/Controllers/ApiController.php
- platform/app/Controllers/PageController.php
- platform/public/assets/app.js
- platform/docs/INSTINCT-EXTERNAL-AGENT-GATEWAY.md

### Tests
- platform/tests/agent-installation-contract.php
- platform/tests/external-agent-gateway-contract.php
- platform/tests/mac-ui-regression-contract.php
- platform/tests/session006-regression-contract.php
