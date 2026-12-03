# DCP Cloud DC17 — Deployment, Storage and AI Readiness

**Release date:** 2026-12-03
**Production origin:** https://dcp.digipl.com/
**Canonical Hostinger project root:** `/home/u163155085/domains/digipl.com/public_html/dcp`

## Production outcome

DC17 was deployed to the canonical project root and passed the bounded production acceptance checks:

- Homepage returns HTTP 200 for GET and HEAD.
- Public docs return HTTP 200.
- robots.txt, sitemap.xml, llms.txt, llms.md, favicon and the MCP Server Card are served.
- Accept: text/markdown returns Markdown with Content-Type: text/markdown.
- Homepage emits JSON-LD and HTTP Link discovery headers for llms and OpenAPI.
- Unknown public routes return a real HTTP 404.
- .dcp-data/.env, application bootstrap code and legacy PHP endpoints are denied over HTTP.
- PHP syntax checks pass for the deployed front controller, legacy API, tenant store, operation repository and public layout.
- The former /home/u163155085/dcp-private directory was copied into .dcp-data/legacy-private-archive, verified against the active .dcp-data/.env, and removed from outside the project root.

A pre-deployment backup was created and checksum-verified at:

`/home/u163155085/dcp-backups/dc17-predeploy-20261203T161135Z`

The backup includes the MySQL dump, complete project archive and transitional private-directory archive. No user records were deleted.

## Source control

The official PHP Cloud Portal source and its contract suite are now tracked in the DCP repository under platform/cloud-portal. Run bash tests/run-contracts.sh from that directory to repeat the local acceptance suite. The local DCP-Cloud-Official/workspace path is a symlink to that tracked source, so local deployment and GitHub use the same code tree. Runtime caches, per-account SQLite files, production environment secrets and legacy-private archives are excluded from Git.

## DC17 storage architecture

Each account uses one private SQLite database file:

`.dcp-data/tenants/<sha256(account-key)>/account.sqlite`

The file is shared by four account-scoped tables:

- runtime_cache — short-lived device snapshots.
- usage_monthly — cumulative monthly request counters per device.
- operations — account portal and device API operation history.
- store_meta — migration markers.

SQLite uses WAL, a bounded busy timeout, account-directory permissions 0700 and database permissions 0600. Runtime cache, usage and operations share this one file; there is not a separate SQLite database per feature.

MySQL remains the shared identity/control plane for user credentials, API/device token hashes and revocation, device/account ownership, invitations, approvals, permissions and connection-signaling metadata. High-volume usage snapshots and new account operation history are written to account-local SQLite rather than MySQL.

The dashboard reads the active linked-device IDs from MySQL, then aggregates monthly device counters and portal actions from the account's SQLite database. Its overview now shows the reporting-device count and last successful device sync, or a translated waiting-for-first-sync state in all nine locales. Historical cloud_device_usage_monthly rows are imported once per account using monotonic MAX semantics. The legacy MySQL rollup table is retained for rollback and is no longer the write target.

Device API operation logging reuses the identity already resolved by request authentication, avoiding a second token lookup. File-based rate limiting avoids MySQL quota rows. Cleanup is bounded to one run per 15 minutes. Public anonymous HTML and map responses can be served from private filesystem cache before PDO bootstrap.

The account SQLite file is created lazily on the first authenticated account operation or dashboard summary. DCP Local sends cumulative monthly usage snapshots on its bounded sync cadence; complete totals therefore depend on each device checking in and synchronizing its current snapshot.

## AI website readiness baseline

The Hostinger AI-readiness audit supplied on 2026-12-03 scored the initial website **55/100**:

| Category | Baseline |
|---|---:|
| Crawl permission | 17/20 |
| Findability | 13/16 |
| Readability | 18/18 |
| Structured meaning | 0/14 |
| Commercial legibility | 2/12 |
| Agent-native content | 5/10 |
| Agent interaction | 0/10 |

The reusable implementation checklist is in [AI-WEBSITE-READINESS-STANDARD.md](AI-WEBSITE-READINESS-STANDARD.md).

DC17 now publishes Content Signals, truthful sitemap lastmod dates, JSON-LD for Organization/SoftwareApplication/WebSite/WebPage, machine-readable publisher contact information, public About/Contact/Privacy/Terms links, llms.txt, llms.md, Markdown content negotiation, HTTP Link headers, public read-only WebMCP tools and an MCP Server Card.

The MCP Server Card is published at /.well-known/mcp-server-card with application/mcp-server-card+json, CORS, ETag and conditional GET support. It is intentionally discovery-only, has no remotes, and explicitly states that remote MCP transport is not enabled. The Server Card extension remains experimental. The card must not be presented as a working remote MCP server or a completed marketplace integration. OAuth, remote MCP transport, authenticated account-scoped tools and marketplace submission remain future acceptance work.

The AI-readiness audit has not yet been re-run after deployment; do not claim a new score until the external audit produces one.

## Issues found and resolutions

| Issue | Resolution / status |
|---|---|
| Shared-host MySQL account hit the 500 connections/hour quota | Public anonymous caching, file-based rate limiting, SQLite usage/operations, bounded cleanup and reduced duplicate token lookups are implemented. MySQL remains necessary for authentication and control-plane state. |
| New UI and documentation were not visible on production | Deployment previously omitted root-level discovery artifacts and some files. DC17 deploy now stages the complete application plus favicon, map template, robots, sitemap, llms, Markdown docs and MCP discovery metadata. |
| Project secrets lived outside the agreed project root | Active .env now lives in .dcp-data/.env; old private directory was archived inside .dcp-data and removed from the home directory. |
| Operations dashboard did not aggregate device-local usage | Monthly snapshots are stored per device in the account SQLite database and aggregated across active linked devices. |
| AI readiness lacked structured data and agent discovery | Added JSON-LD, Content Signals, Markdown, Link headers, WebMCP read-only tools and honest MCP discovery metadata. |
| Mobile and dark-mode visual regressions | Responsive styles were preview-tested at a 500px mobile viewport. Dark-mode map dots and the DCP mark now retain blue while red remains red. Physical iOS/Android acceptance should still be completed. |

## Local contract tests

The following local contracts passed before deployment:

- file-rate-limiter-contract.php
- dc16-performance-usage-contract.php
- test-single-db-connection-contract.php
- tenant-sqlite-cache-contract.php
- tenant-account-store-contract.php

PHP lint and Node syntax checks passed for the changed Cloud files. Production smoke checks passed for HTTP status, Markdown negotiation, JSON-LD/Link headers, public AI files, 404 handling and private-path denial.

## Next acceptance gates

1. Open DCP Local on each registered device and allow its monthly usage snapshot to synchronize.
2. Confirm the signed-in dashboard shows the sum of all active linked devices.
3. Inspect each account's account.sqlite file after first use and verify that no account can read another account's file.
4. Re-run the external AI-readiness scan and record the measured score; do not infer score gains from local tests.
5. Implement and test the real authenticated MCP transport and OAuth authorization before marketplace submission.
6. Complete physical iOS/Android viewport testing and verify language/theme controls on real devices.
