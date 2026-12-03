# DC16 — MySQL load, local cache and account-wide operations

Status: staged in the deployable workspace; production deployment and migration are pending verification.

## Why we are not requesting a VPS upgrade first

The previous 500-connection/hour ceiling was amplified by client behavior, not just the hosting tier. DCP Local refreshed Cloud status every 30 seconds, and it fetched a new 30-second pairing PIN continuously even when nobody was inviting a device. External-agent and terminal polling added further traffic.

The first response is to reduce requests and remove repeat reads from MySQL. Hosting upgrades remain a later capacity option, not the default fix.

## File cache on shared hosting

The front controller now checks a private filesystem cache before loading the application bootstrap or opening PDO:

- Anonymous public HTML pages: 300-second server cache.
- Public aggregated device-map JSON: 60-second server cache.
- Cache files are stored under dcp/.dcp-data/cache/http, inside the project root and denied by root .htaccess.
- Cache files use a temporary file plus atomic rename; directory permissions are 0700.
- Authenticated pages, sessions, POST requests, and private API routes bypass the response cache.
- The cache is deliberately small and bounded by the fixed public route allowlist.

A cache hit does not create a MySQL connection. The first miss still renders through the application normally.

## Polling policy

- DCP Local Cloud status refresh: every 5 minutes, with a 4-minute client throttle.
- Device activity is event-recorded, not maintained by a 30-second heartbeat. The 90-second indicator is a recent-activity window only; it does not claim a live tunnel. Cloud snapshot refresh is read-only and throttled to 15 minutes.
- Pairing PIN: DCP Local derives the 30-second PIN from its protected UserData master key and device ID. On invite display/refresh it publishes the current PIN over authenticated HTTPS; Cloud stores only a keyed hash + expiry in a private atomic file cache. No Cloud-generated PIN and no PIN secret are required on the host. The PIN remains visible locally if Cloud is unreachable; new pairing cannot complete until the verifier is registered.
- Public device-map refresh: every 5 minutes; the server-side map response is cached for 60 seconds.
- Terminal Agent inbox polling waits 60 seconds when idle, uses a 5-second follow-up only when fresh requests exist, and backs off up to 120 seconds on errors. External Agent polling runs every 30 seconds only while its gateway is enabled; gateway status refresh runs every 60 seconds only when enabled. The DCP Local service-status refresh is local and remains separate from Cloud polling.

The PIN remains device-bound and short-lived. Invitation codes remain one-time codes with a 24-hour expiry in the current deployable workspace; the owner PIN and on-device approval are still required.

## Account-wide DCP Operations

The local DCP counter remains the source of truth for each device's monthly API/MCP request total. On the existing Connections statistics refresh, DCP Local may send a compact snapshot:

    { month: "YYYY-MM", requests: integer }

The Cloud API accepts this only from an authenticated device that is already linked to a user account. It stores one monotonic row per (device_id, month) and aggregates the rows across every active device linked to that account.

Privacy and correctness rules:

- No request bodies, prompts, commands, file contents, tokens, or model payloads are sent.
- Snapshots are sent only when the local count has increased, and at most once every 10 minutes per device.
- Cloud uses GREATEST() so a delayed or lower snapshot cannot reduce an already-recorded monthly count.
- Devices that are not linked to the account are excluded. Anonymous device records are never silently claimed.
- The dashboard labels the metric as the current month's aggregate, not an all-time or daily metric.

The additive migration is database/migrations/003_device_usage_rollup.sql. It must be applied before enabling the new endpoint in production. If the endpoint is unavailable, the local DCP counter remains available and the sync failure is logged without blocking the local usage response.

## User interface and branding

- The Devices page uses responsive, touch-friendly cards on narrow screens.
- The public hero keeps the DCP Official Platform title gradient.
- The dotted logo is sampled from the official DiGiPL SVG paths, retaining official red #C22528 and blue #02334E in both themes.
- The world-map land layer stays visible between animation cycles; consented device markers remain opt-in and use the red DCP marker style.
- Light mode is the default. The theme switch remains available.
- The public site and dashboard now expose nine locale choices: English, Arabic, German, Spanish, French, Japanese, Dutch, Portuguese and Chinese. Core dashboard/device/operations strings are translated; remaining CMS/help content falls back to English until its translation is completed.
- The DCP dotted hero is available as a component demo in the DiGiPL Design System at pages/demos/dcp-world-hero.html.

## Validation performed

- PHP syntax checks passed for all 46 PHP files in the deployable workspace.
- node --check passed for the Cloud world-map script, DCP Local app script and Design System DCP hero script.
- tests/dc16-performance-usage-contract.php passed all checks.
- DCP-Source/platform/tests/usage-counter-contract.php passed all usage-counter contracts.
- A seeded cache-hit runtime check returned the cached response before loading the DB bootstrap.
- The Design System hero page and its CSS/JS assets returned HTTP 200 from the local Design System host.

## Deployment gates still open

1. Create a fresh production backup of both the current public/private files and MySQL.
2. Apply migration 003 to the existing u163155085_dcp database; do not recreate or truncate existing tables.
3. Deploy the staged workspace files while preserving .env, pairing secrets and the existing device/account data.
4. Verify anonymous cache hits, authenticated login, existing device heartbeat/pairing, usage snapshot acceptance and account-wide aggregation.
5. Confirm the 24 anonymous devices remain anonymous and only the account-linked device contributes until each other device is explicitly linked.
6. Verify light/dark and mobile behavior in a real browser before announcing the release.

OAuth 2.1, PKCE, DCR/CIMD, MCP Streamable HTTP and provider marketplace approval remain separate unfinished release gates. The Cloud must not be advertised as an official ChatGPT/Claude/Gemini marketplace connector until those are implemented and independently tested.


## Backup and deployment scripts

- scripts/backup-dc16.sh creates one fresh database dump plus public/private file archives, checks gzip/tar integrity and writes SHA256SUMS. It makes one DB client connection and has no retry loop. Run only after the Hostinger quota recovers.
- scripts/deploy-dc16.sh refuses to run without explicit DCP_APPROVE_DEPLOY=YES and fresh DB/files backup paths (maximum age 120 minutes). It applies migration 003 before copying code, preserves .env/secrets/cache, and does not restart PHP-FPM.
- Neither script was executed for deployment in Session 043. The file-only backup exists; a fresh database backup remains blocked by error 1226.
\n\n## Target-owned liveness update (2026-12-03)\n\n- Authenticated device requests no longer update devices.last_seen_at implicitly. The official Cloud auth path also no longer performs IPwho.is geolocation lookup on every authenticated API request.\n- last_seen_at is written only for explicit events such as account link, pairing invitation/PIN publication, pairing request/decision, and connection request/signaling. The /devices/snapshot endpoint is read-only; /devices/heartbeat remains a compatibility alias and is deprecated.\n- DCP Local snapshot refresh is throttled to 15 minutes; page entry/manual refresh may request a fresh snapshot. UI wording is Recently active / Not recently active, not a claim of a live tunnel.\n- Hostinger PHP 8.5.13 has sqlite3, pdo_sqlite and pdo_mysql enabled; pdo_pgsql is not enabled. An isolated 8-process WAL-mode SQLite probe completed 240 concurrent transactions correctly. This proves technical availability only; tenant SQLite migration remains gated on a separate repository design, load test and backup/restore exercise.\n- Incoming terminal requests use a bounded rendezvous check: once per minute while DCP is visible, once per five minutes while backgrounded, and exponential backoff up to ten minutes after Cloud errors. Once a request arrives, SDP signaling is short-lived and stops when negotiation completes or expires. This inbox check discovers requests; it does not refresh device presence or keep an established tunnel alive.\n

## DC17 single-root deployment rule (2026-12-03)

The only live project root is /home/u163155085/domains/digipl.com/public_html/dcp. Application code, API adapters, assets, documentation and protected runtime data remain under this tree so the Hostinger daily project backup covers the complete installation. Runtime secrets and disposable cache data live under /dcp/.dcp-data/. The root .htaccess denies this path and the directory has its own deny rule and inert index.php. The .dcp-data/.env file is mode 0600 and the directory is mode 0700. SQLite tenant caches, PIN verifier hashes, HTTP cache and file rate-limit counters live below this directory.

The previous /home/u163155085/dcp-private directory is legacy migration input only. The DC17 backup/deploy scripts preserve it for rollback, copy only reviewed runtime state into .dcp-data, and do not delete it. Removal requires a separate dependency review and owner approval. Do not create a new dcp-private directory or put new application files outside the canonical project root.

A deployment is not accepted until direct HTTP requests to /.dcp-data/, /.dcp-data/.env, and a representative SQLite/cache file are confirmed denied (403/404), while the app and health endpoints work. If the host does not enforce the deny rules, deployment is blocked; do not expose secrets or database files.
