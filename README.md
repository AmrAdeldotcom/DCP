# DCP — Desktop Connector Platform

The active product is the PHP + SQLite platform in `platform/`. The macOS desktop shell is `DCP.app`; Windows and Linux WebView wrapper sources are in `launchers/wrappers/`.

Start here:
- `AI-AGENT-GUIDE.md` — product map, data flows, storage and AI-agent permission policy
- `platform/README.md` — quick start
- `platform/PROJECT-ARCHITECTURE.md` — architecture, database schema, plugins and API routes
- `platform/INSTALL.md` — platform installation commands
- `platform/USER-GUIDE.md` — user documentation
- `launchers/wrappers/README.md` — desktop builds

DCP runs its own PHP CLI server on `127.0.0.1:60776`, stores application data in its own SQLite database, and does not alter Apache, MySQL, PostgreSQL, Node.js, Python or C# services.

## Install for end users (ZIP package, no Git required)

DCP can be installed either by downloading the ZIP from GitHub Releases or by running one terminal command. Both methods use the same published package and keep the local database and encryption keys during upgrades.

### Windows 10/11 — PowerShell

```powershell
irm https://raw.githubusercontent.com/AmrAdeldotcom/DCP/main/platform/Install-DCP-Online.ps1 | iex
```

This downloads the newest published `DCP-Windows-x64.zip`, installs it under `%LOCALAPPDATA%\DCP`, verifies the private PHP runtime and WebView2 prerequisites, creates a desktop shortcut, and launches DCP. No Git or .NET SDK is needed.

### macOS — Terminal

```bash
curl -fsSL https://raw.githubusercontent.com/AmrAdeldotcom/DCP/main/platform/Install-DCP-Online.sh | bash
```

This detects the Mac CPU architecture and downloads either `DCP-macOS-Intel.zip` or `DCP-macOS-AppleSilicon.zip`. It installs `DCP.app` and its matching native PHP/llama.cpp runtimes under `~/Applications/DCP`, preserves local data and encryption keys on upgrades, and opens DCP. Both native packages target macOS 12.0 or later.

### Install from Download

Open the repository's **Releases** page, download the ZIP for your operating system, extract it, and keep the app/executable beside the `platform/` directory. On Windows run `Install-DCP.ps1` once to provision the private PHP and WebView2 prerequisites, then launch `DCP.exe`. On macOS run `platform/scripts/install-runtime-macos.sh`, then open `DCP.app`. After the interface opens, macOS checks GitHub in the background and offers the matching native architecture ZIP update without blocking startup.

### Developer install (optional)

Developers can still clone the repository and build from source. This is not required for normal installation or updates.

### Linux (Ubuntu/Debian)

```bash
git clone https://github.com/AmrAdeldotcom/DCP.git "$HOME/DCP"
cd "$HOME/DCP"
chmod +x platform/scripts/*.sh
./platform/scripts/install-runtime-linux.sh
```

To build the Linux desktop wrapper, run `./platform/scripts/build-linux.sh` after the documented GTK3, WebKit2GTK 4.1, pkg-config and compiler prerequisites are installed.

## Desktop browser security policy

The desktop shell keeps the DCP UI embedded. External web links open in the operating system's default browser, never inside the DCP WebView. The desktop shell communicates with its private PHP service on loopback only.

## Desktop distributions

- macOS Intel: `DCP-macOS-Intel.zip` (native x86_64 DCP.app, PHP and llama.cpp runtime).
- macOS Apple Silicon: `DCP-macOS-AppleSilicon.zip` (native arm64 DCP.app, PHP and llama.cpp runtime).
- Windows x64: `DCP-Windows-x64.zip` (self-contained .NET WebView shell + private PHP CLI runtime + background GitHub Release updater).
- Linux x64: the Ubuntu 24.04 GitHub Actions workflow builds and publishes a Linux x64 artifact.

All wrappers use the same PHP application and SQLite data model. Setup does not start, stop, or reconfigure Apache, MySQL, PostgreSQL, Node.js or Python services.

## Device pairing and network architecture

The local pairing implementation stores invitations and paired-device credentials in the SQLite database of the DCP instance that creates the invitation. The hosted DCP Cloud control-plane MVP is deployed at `https://dcp.amradel.com`; its API source supports account/device registration, same-account device discovery, online presence, connection requests and short-lived signaling. The health endpoint must verify `SELECT 1` against MySQL and return HTTP 503 when the database is unavailable; a simple PHP 200 is not sufficient.

The hosted control plane is separate from **device-to-device data transport**:

1. A cloud control plane stores user accounts, device public identities, invitation state, accepted trust relationships, capabilities, revocation state and last-seen metadata.
2. Devices authenticate using unique per-device credentials (preferably public-key based), rotate short-lived access tokens and send outbound HTTPS/WebSocket heartbeats. No inbound router port-forwarding is required for basic online presence.
3. The control plane authorizes task delivery. Each device independently validates the sender, scope, expiry and approval policy before executing a task.
4. Direct WebRTC or WireGuard connectivity can be added for large transfers and low-latency sessions. An authenticated relay is the fallback when NAT/firewalls prevent a direct path.
5. Each device keeps its own SQLite application data. The cloud stores coordination metadata, not users' local databases or private keys.

**Security rules:** invitation acceptance only establishes a trust relationship; it does not grant unrestricted remote shell access. Use least-privilege capabilities, explicit approval for sensitive actions, encrypted transport, hashed/revocable device credentials, replay protection, audit events and per-device revocation.

The desktop clients now support DCP Cloud account registration/sign-in, encrypted local token storage, device registration, heartbeats and same-account device discovery. The current API remains signaling-only: the WebRTC data-channel client, payload relay, remote task transport and remote command execution are not yet complete. Do not represent two devices as connected for task execution until authenticated peer transport and task authorization are implemented and tested.

## Local AI manager

DCP bundles llama.cpp as its only managed local inference engine. It includes GGUF inference, Hugging Face model conversion tools, quantization, importance-matrix tools, model splitting/merging and training utilities where supported by upstream. Raw model folders, GGUF files, quantized outputs, adapters, datasets and Hugging Face cache stay under the root Models/<OS> folder, outside Platform. Existing system-wide Ollama installations and their model stores are left untouched and are not used by DCP Local AI.

## Software license and brand policy

DCP source code is distributed under the [MIT License](LICENSE). The MIT License does not grant rights to use the DCP or DiGiPL names, logos, wordmarks, icons, or official brand assets. Use of those marks is governed separately by the [DCP Trademark and Brand Policy](TRADEMARKS.md). That policy does not claim that any mark is registered.
