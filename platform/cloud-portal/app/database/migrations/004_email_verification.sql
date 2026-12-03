-- DCP Cloud migration 004: email verification
-- Existing accounts remain verified; new registrations must verify their email before sign-in.
ALTER TABLE users
  ADD COLUMN email_verified_at DATETIME NULL AFTER created_at,
  ADD COLUMN email_verification_token_hash CHAR(64) NULL AFTER email_verified_at,
  ADD COLUMN email_verification_expires_at DATETIME NULL AFTER email_verification_token_hash,
  ADD UNIQUE KEY uq_users_email_verification_token (email_verification_token_hash);

UPDATE users
SET email_verified_at = COALESCE(email_verified_at, created_at)
WHERE email_verified_at IS NULL;
