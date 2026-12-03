# DCP Cloud deployment (Hostinger)

## Before uploading

1. Open Hostinger hPanel and confirm the MySQL host, database name, username and port.
2. Keep the existing `.env` file private. Production currently stores it inside the protected .dcp-data directory within the project root at `<project-root>/.dcp-data/.env`. For key rotation, set a new random `APP_KEY` and retain the old value as `APP_KEY_PREVIOUS`; existing device/account tokens are accepted through the previous key and lazily re-hashed with the new key. Remove `APP_KEY_PREVIOUS` only after all clients have migrated. Never upload or publish `.env`.
3. Back up the current database before applying a migration.

## Existing DCP Cloud installation

The current installation already has users, API tokens and devices. Preserve them.

1. Open phpMyAdmin or the MySQL console for the existing DCP Cloud database.
2. Import **`schema.migrate.sql`** before uploading matching PHP code. It is designed to be safe to re-run; existing account/device rows, pairing scopes, revocation state and token hashes are preserved.
3. Verify the required columns, especially `device_pairings.presence_paused_at DATETIME NULL` and the API-token scope fields.
4. Do not configure a Cloud-side PIN secret. DCP Local generates the six-digit, 30-second PIN from its protected UserData key and registers it over authenticated HTTPS. Cloud stores only a keyed hash and expiry in a private file cache.
5. Verify an authenticated target can POST /api/v1/pairing-pin with pin and expires_at; expect registered: true. A successful database connection alone does not prove that the schema is current.
4. In Hostinger File Manager, open the actual document root for `dcp.amradel.com`.
6. Upload the updated `index.php`, `token.php` and `.htaccess` from this folder. Keep `index.php` and `token.php` mode 600 and `.htaccess` mode 644 so LiteSpeed can read the rewrite rules; the helper `token.php` is explicitly denied to direct HTTP requests.
6. Do not replace `.env`, and do not re-import `schema.mysql.sql` into the existing database. Keep schema files, deployment notes and archives inside the protected .dcp-data directory within the project root.

## Brand-new installation

1. Create a MySQL database and user in hPanel.
2. Import **`schema.mysql.sql`**.
3. Copy `.env.example` to `.env` inside the protected .dcp-data directory within the project root and set the exact Hostinger DB host, port, database name, username and password. Generate `APP_KEY` with `openssl rand -base64 48` (or another unique random printable secret of at least 32 characters); never use the example placeholder.
4. Upload `index.php`, `token.php` and the routing `.htaccess` into the domain document root. Keep schema files, deployment notes, archives and environment files outside it; deny direct HTTP access to `token.php`.

## Verify deployment

Open `https://dcp.amradel.com/api/v1/health`. A successful deployment must return HTTP 200 and JSON containing:

```json
{
  "ok": true,
  "database": "ok",
  "schema": "ok",
  "service": "DCP Cloud",
  "relay": false,
  "transport": "signaling-only"
}
```

If the response is HTTP 503, check the Hostinger PHP error log and confirm that `schema.migrate.sql` was imported before the updated `index.php` was uploaded. Then register an anonymous device and verify an authenticated device snapshot; do not rely on the health endpoint alone.

## Device identity and pairing behavior

- Each DCP installation automatically registers a device identity with a unique device ID and a long-lived device token. The token is stored encrypted in the local DCP database and is never displayed or copied.
- To pair devices, the owner creates a 24-hour invitation code/URL that can be used once. The requester must also enter the owner device ID and the current rotating six-digit PIN; the PIN expires after 30 seconds. The established connection/session lease is independent from both invitation and PIN expiry.
- The second device enters the code and sends a pairing request. The first device must approve or reject it.
- The owner chooses the supported permissions at approval time: device presence and signaling.
- Either paired endpoint may pause/resume the shared presence view only when presence was granted. Pausing hides online/last-seen state but does not revoke the pairing or change signaling permission; Revoke remains the separate full-access removal action.
- Email is optional for device pairing. Users can optionally create or sign into a DCP Cloud account inside the desktop app to link the device identity to a persistent account.
- Signing out unlinks the account but preserves the device identity and existing pairings.

## Windows PHP TLS

- Managed Windows PHP is built against OpenSSL and requires an explicit trusted CA bundle.
- `platform/resources/certs/cacert.pem` is the Mozilla CA bundle distributed by the official curl project. `CloudService` supplies it through `CURLOPT_CAINFO` on Windows; the managed PHP installer also configures `curl.cainfo` and `openssl.cafile`.
- Keep peer and hostname verification enabled. Never solve certificate problems by disabling TLS verification.
- Refresh the bundle from `https://curl.se/ca/cacert.pem` and update the recorded SHA-256 in `platform/resources/certs/README.md`.

## Relay limitation

A successful heartbeat proves Cloud API connectivity and device presence only. The currently deployed Cloud service remains signaling-only. The source tree includes terminal-specific SDP signaling routes for direct WebRTC PTY sessions, but these routes are not deployed yet. No TURN or payload relay is configured; keep health reporting `relay=false` and `transport=signaling-only` until a separately approved relay architecture is deployed and independently tested.

## Production incident record — 2026-11-26

Cloud heartbeat returned `cloud_backend_unavailable` because production `device_pairings` lacked `presence_paused_at`, although the heartbeat code selected it. Applied the matching nullable `DATETIME` column from `schema.migrate.sql`, verified its type/nullability, then confirmed successful Cloud device snapshots from Windows and Ubuntu VMs.


## Direct Remote PTY source update (2026-12-02)
The source tree now includes terminal-specific signaling endpoints for persistent remote PTY sessions. Before this feature can be tested against dcp.amradel.com, deploy and verify the matching `cloud/index.php` source revision. These endpoints require both `signaling` and `terminal.full`, and only carry SDP offer/answer metadata. They do not relay terminal payloads. Client uses direct WebRTC DataChannel with STUN only; no TURN service is configured. Direct P2P can fail behind CGNAT/symmetric NAT/firewalls. Do not use or modify the owner's Oracle servers for TURN. Cloud deployment was not performed as part of the source implementation session.


## Single-root storage policy

The project root is the only permanent deployment root. Runtime secrets, PIN verifier hashes, file rate limits and SQLite caches live in the hidden .dcp-data directory beneath it. Set the directory to 0700 and .dcp-data/.env to 0600. The root .htaccess and the directory-level .htaccess must deny all direct HTTP access; verify .dcp-data, .dcp-data/.env and a representative SQLite file return 403/404 before accepting deployment.
