# System-wide Node.js prerequisite for external agent providers

DCP installs one official Node.js 24 runtime system-wide for external npm agent providers.

- Linux: install-system-linux.sh
- macOS: install-macos.sh
- Windows: install-windows.ps1

Linux/macOS use the official Node.js v24.22.3 binary archives and verify the downloaded archive against the official SHASUMS256.txt manifest before installation. The runtime is placed under /opt/DiGiPL/Node/current and exposed through system commands.
Windows uses the official Node.js v24.22.3 MSI and verifies its SHA-256 against the official manifest before installation.

Current upstream minimums:
- Desktop Commander Remote: Node.js >=22.12.0
- DeepSeek Harness: Node.js >=24.9.0

Node.js 24.22.3 satisfies both. The agent packages themselves are installed globally under /opt/DiGiPL/Agents (Linux/macOS) or %ProgramFiles%\DiGiPL\Agents (Windows). DCP does not install Node or agents into its private runtime directory.

Installation requires OS administrator approval. Agent processes are started later as the logged-in desktop user, never as root/SYSTEM. Existing Node installations, user npm caches, agent identities, DSH profiles and user data are not deleted.
