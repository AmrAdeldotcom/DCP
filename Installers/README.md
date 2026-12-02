# DCP installers

DCP uses one installation lifecycle with three native entry points. They are intentionally separate applications/scripts: each owns OS detection, native prerequisite checks, package-manager behavior, permissions, and launch verification for its operating system.

- `core/requirements.json` is the shared prerequisite contract and lifecycle definition.
- `windows/Install-DCP.ps1` is the Windows entry point (PowerShell, WebView2 Evergreen, VC++ runtime, managed PHP, Python 3).
- `macos/Install-DCP.command` is the macOS entry point (native WebKit, PHP CLI/extensions, Python 3; Homebrew is reused if already present).
- `linux/Install-DCP.sh` is the Ubuntu/Debian entry point (GTK3 and WebKit2GTK 4.1 runtime, PHP CLI/extensions, Python 3).

All entry points check OS/architecture and available disk before installation. Compatible dependencies are reused; missing dependencies only are installed. Build-only headers, compilers, and `-dev` packages are not end-user prerequisites.

DC and DSH are deliberately excluded. Node.js 24.22.3 and the optional packages are installed only through DCP's Agent Installation Assistant after DCP is installed.
