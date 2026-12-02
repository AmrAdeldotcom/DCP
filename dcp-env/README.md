# DCP Environment

Managed runtime dependencies used by the desktop application live here, outside `platform/`.

- `runtime/php/`: private PHP runtime when one is bundled for the target OS
- `runtime/llama/`: native llama.cpp inference and tooling binaries by OS/architecture
- `manifests/` and `scripts/`: verified runtime metadata and provisioning scripts
- `build/`: local build intermediates only; never ship or commit this directory
