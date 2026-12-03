# DC17 — Account-local SQLite and MySQL budget

## Decision

DCP Cloud uses one private SQLite database file per account, stored at:

.dcp-data/tenants/<sha256(account-key)>/account.sqlite

The same file contains:
- runtime_cache: short-lived device snapshot cache.
- usage_monthly: cumulative per-device monthly API/MCP request snapshots.
- operations: account-scoped portal and device API operation history.
- store_meta: one-time import markers.

Each account directory is mode 0700 and its SQLite database is mode 0600. SQLite uses WAL, a bounded busy timeout and normal synchronous mode. The account key is hashed before it becomes a path component. Account queries filter by the device IDs still linked to that account.

## MySQL remains the identity/control plane

MySQL continues to hold:
- user identity and password hashes;
- API/device token hashes and revocation state;
- device/account ownership;
- pairing invitations, approvals, scopes and signaling metadata;
- short-lived coordination records that must be shared across devices.

High-volume account usage snapshots and new account operation history no longer write to MySQL. The authenticated API request resolves its account/device identity, then writes the small usage snapshot or operation record to that account's SQLite file.

The dashboard performs one bounded MySQL read to obtain the account's active linked-device IDs. Usage totals, portal actions and recent operation history are then read from SQLite.

## Backward-compatible usage migration

On the first account operations summary after deployment:
1. The application checks the tenant store's migration marker.
2. If missing, it reads that account's historical rows from cloud_device_usage_monthly.
3. It imports the counters into SQLite using monotonic MAX semantics.
4. It marks the import complete.
5. Future usage snapshots are written only to SQLite.

The legacy MySQL usage table is retained for rollback and historical safety; it is no longer the write target.

## Connection-budget safeguards

- Anonymous public HTML and the public map can return from a private filesystem cache before PDO bootstrap.
- File-based rate limiting avoids MySQL quota rows.
- Cleanup is throttled to one bounded run per 15 minutes.
- Device API operation logging reuses the identity resolved during request authentication instead of performing a second token lookup.
- Pairing PIN generation remains on the target device; Cloud stores only a short-lived hash received from that target.
- No Cloud worker or persistent tunnel is required.

## Rollback

Do not delete tenant SQLite files or the legacy MySQL usage table during rollback. Restore the backed-up project and MySQL dump together. The old runtime.sqlite cache file, if present from an earlier build, is disposable; the durable account database is account.sqlite.
