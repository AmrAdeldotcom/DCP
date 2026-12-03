# DCP DC16 — Production Deployment & Rollback Runbook

## Production paths
- Public root: /home/u163155085/domains/digipl.com/public_html/dcp
- Private application: /home/u163155085/domains/digipl.com/public_html/dcp/app
- Private environment: /home/u163155085/domains/digipl.com/public_html/dcp/.dcp-data/.env
- PIN secret: No separate Cloud PIN secret; target publishes short-lived PIN hashes.
- Private backups: /home/u163155085/dcp-backups/

## Verified backup before DC16 changes
Directory: /home/u163155085/dcp-backups/2026-12-03-dc16-pre-deploy

- cloud-db.sql.gz — full MySQL dump made with single-transaction, routines and triggers.
- cloud-app-public.tar.gz — private PHP application and public DCP document root; excludes .env and PIN secret.
- Both files have mode 0600; directory mode 0700.
- SHA-256:
  - cloud-app-public.tar.gz: 28c514dd67a858e25dc62dac87d52926de68c99fbcee3ac80bf58be15766ac03
  - cloud-db.sql.gz: e381f686c3c4b4ed15a04dfaf670591b8e489528c5f5e2b8e006b58ec69a204c
- Local verified copies are under /Volumes/Data/DiGiPL/DCP/DCP-Cloud-Official/production-backup-dc16.

## Rules before each deployment
1. Check the production health endpoint and database availability.
2. Create a fresh private code + database backup. Do not rely on the older pre-platform backup.
3. Review every file diff. Do not overwrite .env, pairing-pin.secret, user/device/token/pairing rows or the existing database.
4. Apply only additive, reversible migrations after verifying the current schema and migration ledger.
5. Deploy the smallest set of changed files; keep old copies and hashes.
6. Run PHP lint before upload, then smoke-test public pages, auth redirects, device APIs, health, map endpoint and private-path blocking.
7. If a health check fails, restore the previous application files first. Restore the database only if a migration actually changed it and the rollback plan explicitly requires it.

## Current operational note
A transient MySQL max_user_connections limit was observed during DC16 inspection (error 1226; configured limit reported as 500). It cleared without any restart or mutation. Subsequent /api/v1/health returned HTTP 200 with database/schema ok. Monitor this before a release; do not kill or restart services without evidence.


## DC16 follow-up — 2026-12-03 07:17 UTC

The earlier transient max_user_connections incident above was a separate observation. The latest controlled CLI bootstrap probe returned MySQL error 1226 specifically for max_connections_per_hour (configured value 500), and DB-backed HTTP routes returned 500 at that time. This is not yet confirmed cleared. Static assets and public text files remained available; private paths remained blocked. Do not repeat DB health probes or attempt a deployment until Hostinger's hourly quota has recovered or support confirms the quota state.

A UI/auth/connection-efficiency patch is staged privately at /home/u163155085/dcp-staging/dc16-ui-auth-patch. Exact file hashes and verification results are recorded in DC16-UI-AUTH-PATCH-MANIFEST.md. The patch is not deployed. Before deployment, take a fresh private code + DB backup, verify the staged diff, and follow the rollback rules above.


## DC17 single-root deployment rule (2026-12-03)

The only live project root is /home/u163155085/domains/digipl.com/public_html/dcp. Application code, API adapters, assets, documentation and protected runtime data remain under this tree so the Hostinger daily project backup covers the complete installation. Runtime secrets and disposable cache data live under /dcp/.dcp-data/. The root .htaccess denies this path and the directory has its own deny rule and inert index.php. The .dcp-data/.env file is mode 0600 and the directory is mode 0700. SQLite tenant caches, PIN verifier hashes, HTTP cache and file rate-limit counters live below this directory.

The previous /home/u163155085/dcp-private directory is legacy migration input only. The DC17 backup/deploy scripts preserve it for rollback, copy only reviewed runtime state into .dcp-data, and do not delete it. Removal requires a separate dependency review and owner approval. Do not create a new dcp-private directory or put new application files outside the canonical project root.

A deployment is not accepted until direct HTTP requests to /.dcp-data/, /.dcp-data/.env, and a representative SQLite/cache file are confirmed denied (403/404), while the app and health endpoints work. If the host does not enforce the deny rules, deployment is blocked; do not expose secrets or database files.
