# DCP Cloud — Public Baseline vs Official Cloud Boundary

**Owner decision:** 2026-12-03
**Status:** policy for all future source changes and releases.

## Public DCP repository — self-hostable connection baseline only

The public repository should contain only what a developer needs to connect their own DCP Local devices to a cloud endpoint they control:

- A small, documented Cloud base URL setting in DCP Local; default value is https://dcp.digipl.com.
- A portable PHP/MySQL connection baseline for device identity, authentication tokens, heartbeat/presence, invitations/pairing, bilateral device connections and minimal signaling metadata.
- A minimal schema for those basic connection functions.
- Setup documentation and a small environment example for a developer's own host.
- No production credentials, signing secrets, private keys, customer data or deployment backup.

The self-hosted baseline must remain compatible with Windows, macOS and Ubuntu DCP Local clients. The developer may change one environment/config value to point DCP Local at their own Cloud host.

## Proprietary DCP Cloud Official — never publish to the public repository

Keep these features and their implementation/schema in the private DCP Cloud Official workspace and production deployment:

- Multi-tenant official account portal, roles, Cloud CMS, public marketing site and content.
- DCP Operations ledger, usage analytics, commercial plans and future billing.
- Official rotating PIN service, browser invitation portal, approval workflow and browser-only fallback.
- External AI gateway and encrypted browser/agent messaging.
- OAuth authorization server, DCR/CIMD support, PKCE, token issuance/rotation/revocation and provider-specific integrations.
- MCP Streamable HTTP server, MCP tool registry, async job queue and result store.
- Device map consent/analytics and proprietary geolocation aggregation.
- Proprietary audit, orchestration, abuse controls and market-review support features.
- Production deployment docs, internal API details, private migrations, signing material and private operational procedures.

## Repository audit finding — action required before any future push

The currently checked-out public DCP repository already tracks the following files under platform/cloud on origin/main:

- external-agent-api.php
- external-agent-portal.php
- terminal-signing.php
- McpService.php
- schema.mysql.sql and schema.migrate.sql
- index.php

Some of these expose capabilities beyond the newly clarified minimal self-hosted baseline. They must be reviewed and reduced to the owner-approved public contract before a future public release. Do not push additional changes from the current dirty working tree. Do not delete or rewrite the user's unrelated modified/untracked files. Preserve the current public source in Git history; prepare a separate reviewed baseline commit that removes proprietary runtime/API/schema features from the current branch tip while retaining the basic connection contract.

## Separation rules

1. Private Cloud Official source lives outside the public Git working tree.
2. Private production migrations must never be copied into the public baseline schema.
3. A public self-hosting migration must not create tables for CMS, operations billing, MCP OAuth, agent portal, browser terminal, analytics or proprietary audit.
4. DCP Local defaults to the official domain, but all Cloud URL overrides must be explicit and documented.
5. Never make a commit or push containing private Cloud code or schema. Review the staged file list and diff before every commit.
6. Public docs may describe protocol compatibility and the basic self-hosted connection contract, but must not disclose private implementation internals.

## Current status

- Official Cloud source is staged privately at /Volumes/Data/DiGiPL/DCP/DCP-Cloud-Official/workspace.
- A read-only production snapshot is preserved at live-snapshot.
- A verified pre-deploy backup is stored outside the public document root on Hostinger and copied locally.
- No public repository file was changed or pushed during this DC16 pass.
