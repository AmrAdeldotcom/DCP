# DCP Cloud connection budget and shared-host architecture

Date: 2026-12-03
Status: DC17 local staging validated; production deployment pending

## Observed production constraint

A controlled production bootstrap probe returned MySQL error 1226 with max_connections_per_hour=500. Do not run repeated health checks or synthetic traffic while the quota window is exhausted. The user intentionally retains shared hosting as a product-performance constraint; a VPS is not the default solution.

## Cloud's new responsibility

DCP Cloud is a control plane, not a device-lifecycle server. It authenticates new pairing, stores account/device identity and grants, coordinates a short-lived rendezvous/signaling exchange, and authorizes tunnel establishment. It does not execute commands, own PTYs, relay terminal input/output after the direct WebRTC data channel is established, or keep devices alive with heartbeats.

DCP Local/the target owns PIN generation, final permission checks, execution, active-session lifecycle and tunnel close. A transient Cloud outage must not terminate an already authenticated local/direct session.

## Implemented in the local source (not deployed)

- DCP Local generates the six-digit 30-second PIN from a purpose-derived key based on its protected UserData master key and device ID.
- When the invite flow is displayed/refreshed, the target registers the current PIN over authenticated HTTPS. Cloud stores only a keyed hash and expiry in a private atomic file cache. No Cloud PIN-generation secret or MySQL PIN row is required.
- PIN stays visible locally while Cloud is unavailable; new pairing waits until the current verifier is registered.
- Official Cloud, portable Cloud baseline and DCP Source Cloud use the same target-published verifier approach, including External Agent PIN validation.
- Authenticated device reads no longer update last_seen_at implicitly and no longer trigger IPwho.is geolocation lookups on every request.
- last_seen_at is recorded only for meaningful events: account link, invite/PIN publication, pairing request/decision, connection request and signaling.
- /devices/snapshot is the canonical read-only snapshot endpoint. /devices/heartbeat remains a deprecated compatibility alias and does not update liveness.
- DCP Local read-only device snapshot refresh is throttled to 15 minutes. Monthly usage snapshots synchronize at startup, after account link and every ten visible minutes, only when the cumulative count increases.
- Incoming terminal request rendezvous runs once every two minutes while the desktop is visible and once every five minutes while backgrounded. It backs off up to ten minutes after errors. Once a request is discovered, SDP polling is bounded to a 30-second negotiation window and stops immediately after the answer is sent.
- External Agent inbox polling is 120 seconds and its status refresh is 300 seconds while enabled. The browser Instinct portal refreshes every 120 seconds while visible.
- Device UI labels are Recently active / Not recently active, not Online / Offline; they describe a recent event, not a live tunnel.

## Polling budget in the staged source

| Client behavior | Staged cadence | Approximate requests/hour |
|---|---:|---:|
| DCP Local read-only control-plane snapshot | 15 minutes | 4 |
| DCP Local incoming terminal inbox | 2 minutes visible / 5 minutes background | 12–30 |
| Target SDP signaling | 500 ms, max 30-second negotiation window | up to 60 per endpoint per negotiation |
| Browser Instinct Gateway page | 120 seconds while visible | 30 |
| External Agent Gateway | 120-second inbox + 300-second status while enabled | up to 42 |

These are request estimates, not measured production attribution. They exclude login, user actions, public site traffic and other API calls. The 500/hour quota remains a hard ceiling. File-backed rate limiting removes the former two MySQL statements per limited API request, but authenticated routes still open the shared request PDO; no production savings are claimed until measured.

## Database decision

Hostinger's PHP 8.5.13 CLI has sqlite3, pdo_sqlite and pdo_mysql enabled; pdo_pgsql is not enabled. A temporary private-directory probe completed 240 write transactions across eight concurrent PHP processes using SQLite WAL mode and a 5-second busy timeout. The probe database and test files were removed after verification.

Recommended staged design:
1. Keep MySQL as the canonical source for global account identity, device enrollment, tokens, pairing grants and revocation until a reversible migration is designed.
2. Use the protected in-project .dcp-data file cache for public pages/maps, short-lived PIN verifiers and rate limits. File-backed rate limiting now uses flock and has zero MySQL queries per request.
3. Implemented: one private SQLite database per account for cumulative monthly usage snapshots, account operation history and short-lived device snapshot cache. Keep short-lived signaling envelopes and session/rendezvous metadata on the separate review list until concurrency and revocation tests pass.
4. Use WAL, busy_timeout, foreign_keys, 0700 directories, 0600 database files, bounded TTL cleanup, explicit checkpoint/backup and restore tests. Never store plaintext bearer tokens or PINs in cache.
5. Do not move canonical identity or permission decisions into SQLite until cross-account pairing, revocation, backup/restore, concurrent-write and rollback behavior have passing tests.
6. PostgreSQL is not available in the current Hostinger PHP environment, so it is not the selected shared-host path.

## One-connection-per-request rule

- The public Cloud front controller opens one request PDO only after anonymous cache checks. API rate limits are evaluated from .dcp-data files and do not use PDO. Fatal PHP errors are converted to HTTP 500 and are never stored in the public response cache.
- The private legacy API reuses the same PDO through DCP_SHARED_PDO; standalone legacy fallback remains for CLI/compatibility. Expiry cleanup is protected by a project-local flock and runs at most once every 15 minutes; the obsolete api_rate_limits MySQL cleanup/write path is removed.
- A single PHP request may execute multiple SQL statements, but must not create a second PDO connection.
- Do not enable PDO::ATTR_PERSISTENT blindly. PHP-FPM worker pools can each retain their own connections, and persistent transaction/lock state requires explicit cleanup.

## DC17 single-root deployment rule

The only live project root is /home/u163155085/domains/digipl.com/public_html/dcp. All application code, assets, documentation, environment settings and runtime cache data are kept under this root. Secrets and cache files live in the hidden .dcp-data directory (0700; .env 0600), protected by both root and directory-level deny rules. The previous /home/u163155085/dcp-private directory is a one-time migration source only. After a verified backup and successful DC17 deployment, its full historical tree is moved under the protected project-local .dcp-data/legacy-migration directory; no runtime code or future deploy script may depend on the old external path.

The DC17 backup archive contains the complete project tree, excluding only rebuildable HTTP, rate-limit, PIN-verifier and SQLite snapshot caches, plus the protected environment file and a transitional archive of the old private directory for rollback.

## Rollout gates

- Preserve all existing DCP Source working-tree changes; no reset, checkout, stash or broad rebase.
- No production deploy or DB migration until a fresh verified full database and complete project-tree backup is available.
- No app restart or local app launch while the owner has intentionally closed DCP apps to reduce Cloud load.
- Run full PHP/JS contracts, Cloud mock E2E, SQLite tenant concurrency tests, backup/restore and load simulation before deployment.
- Keep Cloud requests event-scoped and single-flight. No background heartbeat, no continuous PIN polling, no persistent Cloud worker, Redis, Node, Python, Docker or VPS dependency.

## Session 042 recovery evidence — historical

- The earlier production MySQL 1226 incident was followed by successful HTTP 200 responses from homepage, login, registration and /api/v1/health.
- That confirmed the production routes were responding at that time; it did not prove Hostinger raised the configured 500/hour quota. Recovery was consistent with the quota window clearing; Hostinger's exact reset was not confirmed.
