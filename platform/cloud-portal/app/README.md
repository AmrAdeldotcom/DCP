# DCP Cloud Official

Private DiGiPL-operated Cloud product. This workspace is deliberately separate from DCP-Source and must not be pushed to the public DCP repository.

## Runtime layout

The deployable staging tree is workspace/:

- Public document root files: workspace/index.php, workspace/assets/, workspace/.htaccess, workspace/robots.txt, workspace/default.php.
- Application root: workspace/app/ → /home/u163155085/domains/digipl.com/public_html/dcp/app.
- Legacy DCP Core API compatibility adapter: workspace/legacy/index.php → /home/u163155085/domains/digipl.com/public_html/dcp/legacy/index.php.
- Protected environment: /home/u163155085/domains/digipl.com/public_html/dcp/.dcp-data/.env. It remains inside the single project root, with direct HTTP access denied and mode 0600.
- Protected in-project file cache: /home/u163155085/domains/digipl.com/public_html/dcp/.dcp-data/cache/http.
- Database: existing u163155085_dcp; only additive migrations are permitted. Never recreate, truncate or re-import existing device/account data.

The top-level app/, config/, database/, public/ and views/ directories are the editable source. Keep workspace/ synchronized as the deployable package and validate it before deployment.

## Provider readiness

See docs/MARKETPLACE-READINESS.md and docs/AI-PLATFORM-INTEGRATION-ROADMAP.md for current OpenAI, Claude and Gemini requirements, docs/MCP-TOOLS-SPEC.md for tool schemas and safety annotations, and docs/DEVICE-CLOUD-OPENAPI.yaml for the device API contract.

OAuth 2.1, PKCE, DCR/CIMD and MCP Streamable HTTP are not enabled yet. The /mcp route deliberately returns 503. Do not advertise this Cloud as an official marketplace connector until those features and provider review are complete.

## Performance and usage

See docs/USER-AND-DEVELOPER-GUIDE.md for setup, invitations, device management, mobile use, troubleshooting and the usage API. See docs/DC16-PERFORMANCE-AND-USAGE.md for the file-cache policy, reduced polling cadence, monthly per-device usage snapshots, privacy boundaries and deployment gates.

- Anonymous public HTML is cached as files inside the protected .dcp-data directory within the project root for 5 minutes; the public map JSON is cached for 60 seconds.
- DCP Local reads a Cloud control-plane snapshot every 15 minutes; device activity is event-recorded, not kept alive by a heartbeat.
- Pairing PIN remains 30 seconds but is generated on demand; invitation codes are one-time with a 24-hour expiry in the current deployable workspace.
- DCP Operations aggregates the current month's local API/MCP request counters from every device linked to the signed-in account. Only month and count are synchronized; request payloads are never sent.
- The dashboard's core device and operations interface supports English, Arabic, German, Spanish, French, Japanese, Dutch, Portuguese and Chinese. Some public CMS/help content still falls back to English.

## Local checks

    find workspace/app -name '*.php' -print0 | xargs -0 -n1 php -l
    node --check workspace/assets/js/world-map.js
    php tests/dc16-performance-usage-contract.php
    php /Volumes/Data/DiGiPL/DCP/DCP-Source/platform/tests/usage-counter-contract.php

Node is only an optional local syntax-check tool. It is not a Cloud runtime dependency.

## Phase 1 routes

- / — public DCP landing page and dotted world map.
- /login, /register, POST /logout — account portal.
- /dashboard — account overview.
- /dashboard/devices — account-linked devices, active pairings, revoke and opt-in map visibility.
- /dashboard/operations — account-wide monthly DCP Operations aggregate and recent Cloud events.
- /admin?tab=pages|navigation|settings — owner CMS.
- /instinct — PIN-protected browser fallback, read-only workspace.read only.
- /api/v1/* — existing DCP Core API compatibility handler plus pairing and External Agent routes.
- POST /api/v1/devices/usage — authenticated linked-device monthly usage snapshot.
- /api/v1/public/device-map — anonymous, aggregated, consent-only map points.

## DC16 deployment state

The DC16 changes are staged in workspace/ and validated locally. Migration 003 has not been applied to production, and the staged changes have not yet been deployed. Run scripts/backup-dc16.sh after quota recovery to create a fresh DB+files backup, then review and run scripts/deploy-dc16.sh only with explicit approval and a fresh backup. Live verification is required before release.
