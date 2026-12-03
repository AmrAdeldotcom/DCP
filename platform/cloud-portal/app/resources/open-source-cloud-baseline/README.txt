DCP CLOUD — SHARED HOSTING PACKAGE
==================================

THIS IS ONE UPLOAD FOLDER. Upload the CONTENTS of this folder to the subdomain document root for dcp.amradel.com. Keep the folder structure intact.

1) In your hosting control panel create a MySQL database and a dedicated database user.
2) Open phpMyAdmin, select that database, and import schema.mysql.sql.
3) Copy .env.example to <project-root>/.dcp-data/.env INSIDE the protected project directory. Fill DB_HOST, DB_NAME, DB_USER, DB_PASSWORD. Set APP_KEY to a new random value of at least 64 hexadecimal characters. The front controller reads .dcp-data/.env.
4) Ensure PHP 8.1+ with PDO MySQL is enabled, HTTPS is active, and Apache allows .htaccess.
5) Open https://dcp.amradel.com/ and https://dcp.amradel.com/api/v1/health.

Upload index.php, FileRateLimiter.php and .htaccess into the public document root. Never upload .env, SQL schemas, README/DEPLOYMENT docs or ZIP archives. .htaccess is defense in depth only; the installer must verify direct HTTP access to .dcp-data is denied before deployment is accepted.

API (JSON):
POST /api/v1/register {email,password,display_name} — password minimum 12 characters; returns user access token.
POST /api/v1/login {email,password} — returns user access token (30 days).
POST /api/v1/devices/register {label,platform} with Authorization: Bearer USER_TOKEN — returns device token once.
GET /api/v1/devices with Authorization: Bearer USER_TOKEN.
POST /api/v1/devices/{uuid}/revoke with Authorization: Bearer USER_TOKEN.
POST /api/v1/devices/heartbeat with Authorization: Bearer DEVICE_TOKEN.
POST /api/v1/connections/request {target_device} with Authorization: Bearer DEVICE_TOKEN.
POST /api/v1/connections/{request_uuid}/signal {envelope} with Authorization: Bearer DEVICE_TOKEN.
GET /api/v1/connections/{request_uuid}/signals?after=0 with Authorization: Bearer DEVICE_TOKEN.

IMPORTANT SCOPE: This is a shared-hosting control-plane MVP. It supports account/device identity, device presence, approved paired-device discovery and short-lived signaling. DCP desktop clients now implement a source-side direct WebRTC DataChannel and target-side PTY agent in the local source tree; the matching terminal-specific Cloud routes below are source-only and have not yet been deployed to production. Cloud signaling messages remain metadata only; do not send files, commands, terminal input/output or application payloads here. Direct P2P can fail behind symmetric NAT/CGNAT/firewalls; this service does not silently relay user traffic. No TURN or payload relay is configured.


REMOTE TERMINAL PTY (2026-12-02 SOURCE UPDATE)
- Terminal-specific connection routes: POST /api/v1/terminal-connections/request; GET /api/v1/terminal-connections/inbox; GET/POST /api/v1/terminal-connections/{id}/signals|signal; GET /api/v1/terminal-connections/{id}/authorize.
- Every terminal peer connection requires both paired-device signaling and terminal.full grants. The target inbox only returns authorized source devices. The target revalidates the grant during the PTY session; revoked/expired grants stop target-side PTY execution.
- Cloud accepts only bounded SDP offer/answer envelopes (maximum 32 KB envelope / 24 KB SDP). It does not receive or relay terminal input, output, files or shell commands. Terminal bytes travel only over the direct encrypted WebRTC DataChannel between DCP endpoints.
- Direct connectivity uses STUN-only ICE. This Cloud release does not provide TURN, WebSocket relay or data relay. CGNAT, symmetric NAT and restrictive firewalls may prevent a direct peer connection. The client must report failure instead of sending terminal payloads through Cloud.
- Do not provision TURN on the existing Oracle servers; the owner has explicitly reserved those servers for their current workloads.
- Deploying these new Cloud routes requires a separately reviewed Cloud source deployment. Until then, local DCP clients will receive a route-not-found response when attempting the new peer PTY path.
