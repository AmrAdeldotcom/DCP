-- Historical design reference. The active deployable schema is ../database/migrations/005_oauth21_remote_mcp.sql.
-- Every bearer-like credential is stored as a keyed hash, never raw.
CREATE TABLE oauth_clients (
  client_id VARCHAR(128) NOT NULL PRIMARY KEY,
  client_name VARCHAR(160) NOT NULL,
  client_uri VARCHAR(512) NULL,
  logo_uri VARCHAR(512) NULL,
  redirect_uris_json JSON NOT NULL,
  grant_types_json JSON NOT NULL,
  response_types_json JSON NOT NULL,
  token_endpoint_auth_method VARCHAR(32) NOT NULL DEFAULT 'none',
  client_secret_hash CHAR(64) NULL,
  contacts_json JSON NULL,
  scope VARCHAR(2048) NOT NULL DEFAULT '',
  is_dynamic TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  disabled_at DATETIME NULL,
  KEY ix_oauth_clients_disabled (disabled_at,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE oauth_authorization_codes (
  id CHAR(36) NOT NULL PRIMARY KEY,
  code_hash CHAR(64) NOT NULL UNIQUE,
  client_id VARCHAR(128) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  redirect_uri VARCHAR(2048) NOT NULL,
  code_challenge CHAR(43) NOT NULL,
  code_challenge_method ENUM('S256') NOT NULL,
  scopes_json JSON NOT NULL,
  device_ids_json JSON NOT NULL,
  resource_audience VARCHAR(512) NOT NULL,
  nonce_hash CHAR(64) NULL,
  issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  consumed_at DATETIME NULL,
  KEY ix_oauth_codes_expiry (expires_at,consumed_at),
  KEY ix_oauth_codes_user (user_id,client_id,issued_at),
  CONSTRAINT fk_oauth_code_client FOREIGN KEY (client_id) REFERENCES oauth_clients(client_id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_code_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE oauth_consent_grants (
  id CHAR(36) NOT NULL PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  client_id VARCHAR(128) NOT NULL,
  scopes_json JSON NOT NULL,
  device_ids_json JSON NOT NULL,
  consented_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NULL,
  revoked_at DATETIME NULL,
  KEY ix_oauth_consent_user (user_id,client_id,revoked_at),
  CONSTRAINT fk_oauth_consent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_consent_client FOREIGN KEY (client_id) REFERENCES oauth_clients(client_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE oauth_access_tokens (
  id CHAR(36) NOT NULL PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  token_jti CHAR(36) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  client_id VARCHAR(128) NOT NULL,
  consent_id CHAR(36) NOT NULL,
  scopes_json JSON NOT NULL,
  device_ids_json JSON NOT NULL,
  resource_audience VARCHAR(512) NOT NULL,
  issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  refresh_family_id CHAR(36) NULL,
  KEY ix_oauth_access_user (user_id,client_id,expires_at),
  KEY ix_oauth_access_expiry (expires_at,revoked_at),
  CONSTRAINT fk_oauth_access_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_access_client FOREIGN KEY (client_id) REFERENCES oauth_clients(client_id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_access_consent FOREIGN KEY (consent_id) REFERENCES oauth_consent_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE oauth_refresh_tokens (
  id CHAR(36) NOT NULL PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  family_id CHAR(36) NOT NULL,
  parent_token_id CHAR(36) NULL,
  replaced_by_token_id CHAR(36) NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  client_id VARCHAR(128) NOT NULL,
  consent_id CHAR(36) NOT NULL,
  scopes_json JSON NOT NULL,
  device_ids_json JSON NOT NULL,
  resource_audience VARCHAR(512) NOT NULL,
  issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  reuse_detected_at DATETIME NULL,
  KEY ix_oauth_refresh_family (family_id,revoked_at),
  KEY ix_oauth_refresh_user (user_id,client_id,expires_at),
  KEY ix_oauth_refresh_expiry (expires_at,used_at,revoked_at),
  CONSTRAINT fk_oauth_refresh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_refresh_client FOREIGN KEY (client_id) REFERENCES oauth_clients(client_id) ON DELETE CASCADE,
  CONSTRAINT fk_oauth_refresh_consent FOREIGN KEY (consent_id) REFERENCES oauth_consent_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Refresh rotation must be transactional: mark the presented token used,
-- create its replacement in the same family, and revoke the entire family if
-- a previously-used refresh token is presented again.
