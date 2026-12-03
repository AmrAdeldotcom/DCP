# DCP Cloud — Email and contact operations

## Official sender
- SMTP host: `smtp.titan.email`
- Port: `465`
- Transport: implicit SSL/TLS with certificate verification
- Sender mailbox: `info@dcp.digipl.com`
- Admin recipient: `dcp@AmrAdel.com`

The mailbox password that was pasted into a chat must be rotated before production use. Do not reuse or store that exposed value. Enter the newly rotated password only in **Admin → Mail** after signing in as account ID 1 with role `owner_admin`.

## Credential storage
The admin form writes an AES-256-GCM encrypted password to `.dcp-data/smtp-settings.json`, derives its encryption key from the server `APP_KEY`, and applies owner-only file permissions. The file is not part of the web root's public content, and the password is never rendered back to the dashboard, written to logs or committed to Git. A blank password field preserves the existing encrypted value.

The SMTP test authenticates with Titan but deliberately sends no message. Actual email delivery must be tested only after the mailbox password has been rotated and saved.

## Registration verification
- New registrations are not signed in automatically.
- The system sends a one-time verification URL from the official sender.
- Verification tokens are random 256-bit values; only an HMAC hash is stored.
- Links expire after 24 hours and are consumed once.
- Existing accounts are preserved as verified by migration 004.
- Resend requests are rate-limited and return a generic response to avoid account enumeration.

## Contact form
The public `/contact` form validates input, checks CSRF, uses a honeypot and file-backed rate limit, and sends directly to the fixed administrator recipient. The submitter's validated email is used only as Reply-To. Contact messages are not written to a public database or exposed in the dashboard.

## Production activation
The feature remains inactive until migration 004 is applied, the owner has rotated the mailbox password, saved it through Admin → Mail and passed the SMTP authentication test. Do not deploy while the MySQL quota or backup gate is unresolved.
