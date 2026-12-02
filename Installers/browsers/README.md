# DCP Browser prerequisites

DCP Local itself does not require Node.js or Chromium. The optional Browser Bridge requires Node.js 20+ and one Chromium-family browser.

## Ubuntu 26.04 / Linux x64

The two scripts are intentionally separate. The Node installer does not install Desktop Commander or DSH.

1. Install the pinned Node.js 24.22.3 LTS runtime system-wide:

   ```bash
   sudo /home/amradeldotcom/Applications/DCP/Installers/prerequisites/node/install-system-linux.sh
   ```

2. Install the DCP-managed Chromium runtime as the normal DCP user:

   ```bash
   DCP_PLATFORM_DIR=/home/amradeldotcom/Applications/DCP/platform \
   DCP_USER_DATA_DIR=/home/amradeldotcom/Applications/DCP/platform/UserData/Linux \
   /home/amradeldotcom/Applications/DCP/Installers/browsers/install-dcp-browser-linux.sh --with-deps
   ```

   The browser binary is installed under `UserData/Linux/browser/browsers`. `--with-deps` invokes sudo only for the OS shared libraries required by Chromium; npm and browser files remain owned by the DCP user.

Use `--dry-run` to print commands without installing. Do not run the browser installer as root.

## Node runtime integrity

- Version: Node.js v24.22.3 LTS (security release dated 2026-11-11).
- Source: https://nodejs.org/en/blog/release/v24.22.3/
- Linux x64 archive SHA-256: `4f2b175a6d53a5c617a80dba2676238a0688cef28c6da4eba35c7d844e66fcfb`
- Linux arm64 archive SHA-256: `6e51a2ada00f0011cc266f65d98922b403d7ad88f809ca2aa615a5fe1ce6e86c`
- Installs to `/opt/DiGiPL/Node/24.22.3` and atomically updates `/opt/DiGiPL/Node/current`. Previous version directories are preserved.
- No global npm symlinks are created; DCP resolves the explicit managed Node path.

## Browser runtime

- Package: `playwright-core@1.65.2` (Apache-2.0).
- Browser cache: `$DCP_USER_DATA_DIR/browser/browsers`.
- Browser profile: `$DCP_USER_DATA_DIR/browser/profiles/agent-default`.
- DCP prefers installed Chrome/Edge/Chromium/Brave. If none exists, it uses the managed Playwright Chromium binary.
- Internal adapter binds only to `127.0.0.1:60778`; no public or LAN listener is created.
- No DC quota, Desktop Commander Remote or DSH dependency.

## Current test status

- Mac: existing Google Chrome + DCP Browser Bridge MCP E2E passed.
- Ubuntu 26.04.1 x86_64: DCP Local and local Gemma 3 1B are online; Firefox exists; Node and Chromium are absent. The two installer scripts were staged to the Ubuntu DCP source tree for owner-assisted testing. Do not claim Ubuntu Browser Bridge is installed until the owner runs the commands and the browser launch is verified.
