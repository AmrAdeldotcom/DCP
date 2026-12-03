# DCP Cloud Portal database migrations

Apply migrations in ascending order after importing the approved baseline schema. Do not run these against production until the Hostinger MySQL connection quota has recovered and fresh, verified database and project backups exist.

1. `001_official_portal.sql`
2. `002_account_scoped_usage.sql`
3. `003_public_device_map.sql`
4. `004_email_verification.sql`
5. `005_oauth21_remote_mcp.sql`

Migration 004 adds one-time email-verification fields to `users` and marks accounts that existed before this migration as verified. New registrations remain unverified until a single-use link is redeemed within 24 hours.

Migration 005 creates the DCP OAuth 2.1 authorization-code + PKCE tables for dynamic client registration, consent, short-lived access tokens, rotating refresh tokens and token-family reuse detection. It must be applied only after migration 004.

The baseline schema intentionally does not duplicate migration 004 columns. Apply 004 and 005 once to both existing and newly provisioned databases after the baseline and migrations 001–003.

## Production safety gate

- Confirm Hostinger MySQL quota recovery; the last verified failure was MySQL 1226 with `max_connections_per_hour=500`.
- Create and verify a fresh full database backup.
- Create and verify a full project backup.
- Review migration SQL and application diff.
- Verify `.dcp-data` is outside web-readable paths and protected by deny rules.
- Apply migrations once, then run the Cloud contract suite and login/registration checks.
- Never place SMTP passwords, bearer tokens, database credentials or runtime data in Git.
