# Anonymous Trial Tenant Lifecycle — DC18

## Accepted owner architecture

- MySQL is the identity and coordination control plane only.
- Every anonymous trial identity receives its own private SQLite tenant under `.dcp-data/trials/<sha256(trial-identity)>/trial.sqlite`.
- Every registered account keeps its own private SQLite tenant under `.dcp-data/tenants/<sha256(account-key)>/account.sqlite`.
- Trial device capacity is supplied to the store by deployment configuration. The numeric cap is intentionally unset; no environment binding or anonymous provisioning route is wired yet, so production trial provisioning remains disabled.
- Registration promotes the trial data and device identities into the account. Promotion must be retry-safe, preserve device UUIDs, avoid duplicate devices and never add cumulative usage counters twice.

## Implemented in this slice

`TrialTenantStore` provisions isolated SQLite files, enforces a constructor-supplied cap atomically, records trial device IDs, monotonic monthly usage and request-id-idempotent operations. Files/directories use 0600/0700 permissions and WAL mode. It exports a bounded snapshot and records a promotion marker.

`TenantAccountStore::importTrialSnapshot` imports usage with MAX semantics and operations with unique request IDs under one SQLite transaction. A per-trial marker makes a repeated import a no-op.

## Explicitly not complete yet

- No anonymous browser identity cookie/session issuer is wired to this store.
- No MySQL trial-device ownership/pairing model or registration-time transfer is wired yet.
- No controller/service path provisions or promotes trial identities end-to-end.
- No production configuration value for the trial device cap has been chosen.
- No production deployment or database migration was performed for this slice.

The next integration step must inspect the actual device registration and `devices.user_id` schema, then implement a service that imports the SQLite snapshot, transfers MySQL device ownership in a retry-safe transaction, and marks the trial promoted only after both sides are verified. Never delete the source trial DB as part of promotion; retain it for a bounded rollback/forensics window.

## Verification

`tests/trial-tenant-store-contract.php` covers isolation, configured cap, duplicate device registration, monotonic usage import, request-id idempotency, promotion marker and private file permissions. Full acceptance remains pending until the anonymous identity, MySQL ownership transfer and account-registration path are connected.
