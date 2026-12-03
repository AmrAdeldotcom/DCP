# Phase 1 implementation status — 2026-12-03

## Implemented in the private workspace

- PHP MVC front controller with controller, service and repository separation.
- DiGiPL-DS tokens, local Cairo fonts, logo asset, theme and core components.
- Public bilingual-ready landing page, animated dotted world map, SEO metadata, robots, sitemap and llms.txt.
- Login/register/logout, CSRF tokens, password hashing and rate-limited authentication attempts.
- User dashboard, device and pairing views, per-device revoke, operations page.
- CMS for pages, navigation and public site settings.
- Additive MySQL migration for CMS, roles, operations, device locations and admin audit.
- Existing account id 1 verified as `DCP AMR` and assigned `owner_admin`.
- Public map markers are opt-in, aggregated and omit IP/device/account identifiers. Geo lookup uses IPWho.is only after opt-in; raw IP is not stored.
- Legacy `/api/v1/*` API compatibility is retained via a private copy of the currently deployed API. Heartbeat handling now refreshes coarse location only for opted-in devices.
- Legacy API calls can be counted as operations without storing payloads, command text or secrets.
- Device pairing PIN (6 digits, 30-second slot), invitation code (24-hour TTL in the deployable workspace), device-side approval and pairing scope management are enabled.
- The `/instinct` browser fallback is available for owner-approved `workspace.read` only. Requests and results are AES-GCM ciphertext in Cloud; RSA private keys and decryption remain on DCP Local.

## Not enabled in production / not to be advertised as live

- OAuth 2.1 + PKCE, DCR, token rotation/revocation and read-only Streamable HTTP MCP are implemented and contract-tested in the later DC17 source branch, but are not deployed to Hostinger.
- Production /mcp and OAuth discovery are not live. The last read-only checks returned 404 for /mcp and 403 for OAuth discovery metadata.
- Production migrations 003, 004 and 005 are not applied. Hostinger quota recovery and a fresh verified full project/database backup are mandatory before deployment.
- Web Terminal / remote PTY through the browser fallback is not part of Remote MCP. The current browser fallback remains read-only workspace access only.

## Existing account data

Before deployment, a private backup was created at `/home/u163155085/dcp-backups/2026-12-03-pre-platform/`. The existing MySQL database was retained. The existing user/device/token/pairing records were not deleted or re-imported. Production has 25 active device records: one is linked to user 1; 24 are still anonymous. Anonymous devices must not be silently claimed by the account.

## Verified deployment checks (2026-12-03)

- Public homepage, `/login`, `/register`, `/instinct`: HTTP 200.
- `/dashboard` and `/admin` without a session: redirect to login.
- `/api/v1/health`: HTTP 200; database and schema both report `ok`.
- `/api/v1/public/device-map`: HTTP 200; currently no markers because no device has opted in.
- `/api/v1/external-agent/public-keys`: HTTP 200; empty until a DCP Local device enables/registers its gateway key.
- `/api/v1/pairing-pin` and `/api/v1/external-agent/status` without a device bearer token: HTTP 401 as expected.
- `POST /mcp`: HTTP 503 `mcp_not_enabled` by design; OAuth/MCP is not yet live.
- `/.env` and private PHP paths: HTTP 403.
- `default.php`: HTTP 301 to `/`; `robots.txt` and `llms.txt`: HTTP 200.
- Local PHP lint: all private app PHP files pass. MCP JSON schema blocks parse (16 blocks); OpenAPI YAML parses as OpenAPI 3.1.0 with 30 paths; world-map JS syntax check passed.
- Authenticated PIN/pairing and browser-agent approval were not yet tested with a live DCP Local device token. The DCP Local client must register its RSA-3072 public key and then approve the browser session on-device.

## DCP Local default cloud endpoint

- Mac DCP-Source defaults and the Mac local `public_base_url` setting now point to `https://dcp.digipl.com`.
- The installed Ubuntu `~/Applications/DCP` source copy and its runtime manifests were updated to the new host; its database had no stored `public_base_url` override.
- Windows distribution payload/manifests were updated. The currently installed Windows copy was not located/verified through the available SSH session, so it may need the next installer update.
- Reload/restart DCP Local on Mac/Ubuntu to ensure the running PHP service picks up the updated CloudService default; the device identity and saved tokens remain in the same database.

## Acceptance checks still required

1. Homepage renders and map animation works in light/dark and reduced-motion modes.
2. `/login`, `/register`, `/dashboard` redirect/response behavior.
3. Existing `/api/v1/health` remains HTTP 200 and existing device heartbeats still work.
4. `/api/v1/public/device-map` exposes only consented aggregate coordinates.
5. User 1 can sign in and access `/admin`; non-admin accounts cannot.
6. CMS changes persist and are escaped in public output.
7. Device revocation invalidates subsequent API access.
8. No `.env`, SQL, private PHP source, tokens or logs are publicly accessible.

## DC16 performance, operations and responsive UI — staged 2026-12-03

- Replaced the public anonymous-page and public-map read path with an atomic filesystem cache under the private root. A cache hit exits before application bootstrap/PDO; authenticated and mutating routes remain uncached.
- DCP Local Cloud status is now a read-only control-plane snapshot, throttled to 15 minutes. Authenticated requests do not refresh last_seen or trigger geolocation; recent activity is recorded only on explicit pairing/connection events. The legacy heartbeat URL is a compatibility alias.
- Pairing PIN remains 30 seconds but is fetched on demand from the invitation flow/PIN control instead of being refreshed continuously.
- Terminal Agent inbox uses a 60-second idle wait, a 5-second follow-up only for fresh requests and exponential backoff up to 120 seconds; External Agent polling is 30 seconds only when its gateway is active. The public map endpoint is cached and the client refreshes every 5 minutes.
- Added additive migration 003 for per-device monthly usage snapshots. DCP Local sends only the month and monotonic count, at most every 10 minutes and only for account-linked devices. The dashboard aggregates all linked devices for the account.
- Rebuilt the Devices page for mobile cards and touch actions. The dotted hero uses the official DiGiPL SVG red/blue paths; the map land layer remains visible between animation cycles and dark mode retains official blue.
- Added nine locale choices (en/ar/de/es/fr/ja/nl/pt/zh) and core dashboard/device/operations translations. Remaining CMS/help content currently falls back to English.
- Added the DCP World Hero component demo to the local DiGiPL Design System, and added a public /docs help center with the OpenAPI contract. The login/register screens now use the Design System network FX behind the form content.
- The deployable source is staged in workspace/. The 003 migration has NOT been applied to production and these DC16 changes have NOT yet been deployed. No existing production records have been modified by this staging work.
- Validation: all 46 PHP files in the deployable workspace lint; Cloud map, DCP Local app and Design System hero JS pass node --check; both DC16 performance/usage and DCP Local usage-counter contract tests pass; cache-hit test bypasses DB bootstrap; Design System page/assets return HTTP 200.

### Release gates

1. Fresh production file/database backup.
2. Apply migration 003 additively to the existing database.
3. Deploy the staged workspace while preserving existing .env, device identities, tokens and pairings.
4. Verify cache HIT/MISS headers, existing device heartbeat and pairing, usage snapshot acceptance and multi-device aggregation.
5. Verify mobile, light/dark, nine locale choices and the map in a real browser.
6. Keep OAuth 2.1/PKCE/DCR and MCP Streamable HTTP clearly marked as not implemented until completed and tested. No marketplace-readiness claim yet.

## DC17 follow-up — account-local persistence and AI readiness

- Added a single private SQLite database per account. Runtime snapshots, monthly usage and account operation history share the same WAL database file.
- Device monthly usage snapshots and new portal/device operation records are written to SQLite. The dashboard filters the SQLite aggregate by active account-linked device IDs.
- Historical monthly usage is imported once per account from the legacy MySQL rollup table. The old table remains available for rollback.
- Device API operation audit reuses the identity already resolved by the authenticated request instead of repeating token lookups.
- Added the reusable DiGiPL AI Website Readiness Standard, Content Signals, updated sitemap lastmod values, llms.txt/llms.md/docs.md, Markdown content negotiation, HTTP Link discovery headers, JSON-LD graph, public read-only WebMCP tools and an honest discovery-only MCP Server Card.
- The MCP Server Card identifies the Streamable HTTP/OAuth endpoint as implemented in the DC17 branch but not yet deployed. Marketplace readiness must not be claimed until production OAuth and MCP acceptance tests pass.
- Production deployment remains pending until the complete static file set, account SQLite store, secret migration and HTTP-denial checks pass on Hostinger.


## DC17 release correction — 2026-12-03

This section supersedes earlier Phase 1 statements that OAuth and MCP were not implemented.

- OAuth 2.1 authorization code + PKCE S256, DCR, resource/audience binding, consent, opaque hashed tokens, refresh rotation, reuse detection and revocation are implemented in the private DC17 Cloud source.
- The Remote MCP transport implements initialize, tools/list and tools/call and exposes five read-only Cloud metadata tools only. No local file, shell, terminal, process, service or local-AI execution tools are exposed.
- OAuth/MCP contract: 14/14 PASS. Full Cloud contract suite: PASS. PHP lint: 80 files. Mobile UX: 7/7. Design System integration: 7/7. Official DiGiPL-DS quality linter: 18 HTML files, 0 errors, 0 warnings.
- Apache discovery rewrite rules were corrected and regression-tested in commits ab6191f and 9aa53f1 on dc17-ai-readiness-storage-20261203.
- Production remains unchanged. Live discovery endpoints last returned 403 and /mcp returned 404; OAuth source and migrations 003–005 are not deployed.
- Deployment is blocked by the unresolved Hostinger MySQL 500-connections/hour quota and the requirement for a fresh verified full project + database backup.
- The private ChatGPT connector is version 0.2.2, OAuth/DCR, read-only, and not connected. Owner-provisioned OpenAI Platform tunnel prerequisites and an eligible ChatGPT workspace are still required.
- Keep Desktop Commander as recovery until production Remote MCP, DCP Local device-bound approval, physical-device pairing and the complete DCP Independence Test pass.
