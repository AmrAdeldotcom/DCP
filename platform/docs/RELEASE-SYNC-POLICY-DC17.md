# DC17 Release Synchronization Policy

**Owner direction:** Every successful DCP Cloud update must be synchronized across the Mac source, GitHub and the actual Hostinger production installation. A source commit alone is not a production deployment.

## Canonical endpoints

- Mac source: `/Volumes/Data/DiGiPL/DCP/DCP-Source`
- Active development branch: `dc17-ai-readiness-storage-20261203`
- GitHub repository: `AmrAdeldotcom/DCP`
- Hostinger document root: `/home/u163155085/domains/digipl.com/public_html/dcp`
- Canonical project runtime data remains inside the approved `.dcp-data/` root.

## Required release order

1. **Mac source:** preserve unrelated dirty work; review the exact diff; run focused tests, full Cloud contracts, PHP lint, JavaScript syntax, Design System quality gate and `git diff --check`.
2. **GitHub:** stage only reviewed files; commit with a scoped message; push the active branch; fetch and verify local HEAD equals remote HEAD. Do not use `git add -A` while unrelated work exists.
3. **Hostinger preflight:** confirm MySQL quota recovery without speculative DB probes; verify a fresh full file + database backup and its SHA-256/GZIP/archive integrity; check available disk space and current live root.
4. **Deploy:** publish only the reviewed release manifest's allow-listed files. Preserve `.dcp-data/.env`, database, SQLite tenant files, cache, PIN verifiers, rate-limit state, tokens, user data and uploads. Never sync with an unbounded `rsync --delete`.
5. **Production verification:** compare deployed file hashes with the release manifest; run read-only HTTP smoke checks for home, auth, OAuth metadata, MCP, docs and health; verify expected schema/migration version; inspect PHP error log. Never report a release complete from a successful upload alone.
6. **Record:** update release notes, deployment manifest, GitHub commit/tag as appropriate, and MemoryVault handoff with exact source/remote/production hashes and test evidence.

## Stop conditions

- MySQL `max_connections_per_hour=500` quota recovery has not been confirmed.
- Fresh backup is missing, incomplete or fails checksum/integrity.
- The live root or deployment mapping is uncertain.
- Migration order is not confirmed.
- Any source test, PHP lint, asset syntax, design quality gate or production smoke check fails.
- Runtime secrets or user data would be overwritten.

When a stop condition occurs, keep the Mac and GitHub source state intact, record production as **not synchronized**, and do not claim the live Cloud is current.

## Current DC17 baseline — 2026-12-03

- Branch: `dc17-ai-readiness-storage-20261203`
- Last verified GitHub commit: `9a161cf8c9ab0b33e5e0e1455e2707259abdd2e6`
- Cloud contract suite: PASS; 80 PHP files linted; mobile UX 7/7; DiGiPL Design System integration PASS.
- DCP Local full platform suite: PASS, exit 0.
- Local MCP HTTP bearer-auth smoke: PASS; temporary read-only token revoked.
- Hostinger pre-deploy backup `dc17-predeploy-20261203T185852Z`: SHA-256 manifest, GZIP integrity and archive listing verified.
- Hostinger live source is **not synchronized** with the Mac source: root `index.php`, `.htaccess`, `llms.txt`, `llms.md` and `sitemap.xml` hashes differ.
- Production OAuth discovery last returned HTTP 403; `/mcp` last returned HTTP 404.
- Hostinger MySQL quota recovery is still unconfirmed. Do not run DB-backed probes, migrations or deployment until the hosting limit is confirmed recovered.
