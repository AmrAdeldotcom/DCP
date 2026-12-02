# External Agent Providers

DCP treats agents as independent OS-level products. It does not vendor their runtime, rewrite their installers, or assume that every agent has the same protocol.

## Provider contract

Each provider is a plugin under platform/plugins/agents/<provider-id>/:

- plugin.json: stable id, display name, upstream package, package channel, global executable, minimum runtime, launch arguments, optional health URL, authentication ownership, and declared capabilities.
- driver.php: returns an AgentAdapter implementation.
- AgentAdapter::status(): returns observed installation, version, process, health and authentication fields. Do not infer authentication from an open TCP port or HTTP 200 alone.
- Optional install/start/stop methods implement the provider's OS-specific lifecycle. AgentService discovers plugins by type=agent; it does not maintain a hard-coded provider ID list.

A new provider is added by adding a plugin manifest and driver. The generic provider runtime can be shared, while providers with unique protocols may supply their own driver.

## System-wide install boundary

- Runtime prerequisites and package binaries are installed system-wide in the OS.
- Current Node prerequisite: /opt/DiGiPL/Node/current on Linux/macOS; Windows uses the official Node.js MSI installation.
- Current global agent npm prefix: /opt/DiGiPL/Agents on Linux/macOS and %ProgramFiles%\DiGiPL\Agents on Windows.
- Agent processes are launched as the logged-in desktop user, never as root or SYSTEM. Installation elevation is only for writing system-wide files.
- DCP does not delete existing user-managed installs, package caches, device identities, browser profiles, DSH settings, credentials, sessions or workspaces.
- The official package channel is latest. DSH is a developer preview; upgrades can contain breaking changes.

## Current providers

| Provider | Official package | Minimum Node | Start command | Health/auth |
|---|---|---:|---|---|
| Desktop Commander Remote | @wonderwhy-er/desktop-commander | 22.12.0 | desktop-commander remote | Process + device identity; Cloud OAuth remains separate |
| DeepSeek Harness | @deepseek-ai/dsh | 24.9.0 | dsh web | Process + local Web UI health; DSH owns model/provider authentication |

The common system Node runtime is currently 24.22.3 and satisfies both upstream minimums. The installers still verify the runtime minimum independently per provider.

## Official install commands and DCP's system-wide form

Desktop Commander upstream publishes OS launchers:
- Linux: curl -fsSL https://raw.githubusercontent.com/wonderwhy-er/DesktopCommanderMCP/main/scripts/remote/remote-linux.sh | sh
- macOS: curl -fsSL https://raw.githubusercontent.com/wonderwhy-er/DesktopCommanderMCP/refs/heads/main/scripts/remote/remote-macos.sh | sh
- Windows: irm -ErrorAction Stop https://raw.githubusercontent.com/wonderwhy-er/DesktopCommanderMCP/main/scripts/remote/remote-windows.ps1 | iex

Those official launchers install Node.js system-wide if needed and start the package with npx as the logged-in user. DCP uses the same upstream npm package and official remote subcommand, but installs the package globally under the DiGiPL system prefix so the provider can be discovered and upgraded consistently across users.

DeepSeek Harness upstream documents npx @deepseek-ai/dsh web and npm install -g @deepseek-ai/dsh@latest. DCP uses the official global npm package install under the DiGiPL system prefix and launches the documented dsh web command as the logged-in user. No DSH Python SDK or DSH-specific Python environment is installed by DCP.

## Verification semantics

- installed: package manifest, expected package name, executable and supported Node runtime all exist in the system-wide prefix.
- running: a process command line matches the provider's executable/package or a known upstream app runtime.
- connected: provider-specific health is satisfied; DSH requires both a recognized DSH process and HTTP health on 127.0.0.1:3080.
- authenticated: only true when the provider's own auth artifact/flow is independently observed. DC device identity does not imply DCP Cloud OAuth. DSH model/provider credentials remain private to DSH.
- DSH owns its runtime, dependencies, credentials and sessions. DCP's Python venv is an isolated DCP runtime prerequisite only; it is not installed for Desktop Commander or DSH.

## Ubuntu compatibility

The installer does not branch on Ubuntu release labels. It checks the actual architecture and glibc ABI. Node.js 24 official Linux binaries require glibc 2.28 or newer; this is the actual lower-level boundary, not an assumption that every Ubuntu release is supported. The same scripts work across supported Ubuntu releases and other supported glibc Linux distributions.

## Security

- Do not run agent processes as root.
- Do not expose DSH Web UI or DC ports publicly; local health checks are loopback-only.
- Do not publish credentials, ~/.dsh, Desktop Commander device identity, DCP UserData, logs with secrets, or user workspace data.
- New provider plugins are executable code. Review source, package identity, runtime requirements, lifecycle commands and permissions before installing/enabling a third-party provider.
