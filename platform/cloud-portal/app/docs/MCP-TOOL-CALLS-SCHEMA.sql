-- PLANNED ONLY: do not apply until OAuth/MCP and the DCP Local signed-envelope
-- transport are implemented. No plaintext arguments, file contents or output.
CREATE TABLE mcp_tool_calls (
  id CHAR(36) NOT NULL PRIMARY KEY,
  tenant_user_id BIGINT UNSIGNED NOT NULL,
  device_id CHAR(36) NOT NULL,
  oauth_client_id VARCHAR(128) NOT NULL,
  tool_name VARCHAR(80) NOT NULL,
  idempotency_key CHAR(64) NULL,
  args_digest CHAR(64) NOT NULL,
  args_ciphertext MEDIUMBLOB NULL,
  result_digest CHAR(64) NULL,
  result_ciphertext MEDIUMBLOB NULL,
  status ENUM('queued','running','pending_approval','completed','failed','expired','revoked') NOT NULL DEFAULT 'queued',
  error_code VARCHAR(64) NULL,
  attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  device_nonce CHAR(48) NOT NULL,
  policy_version VARCHAR(64) NOT NULL,
  grant_version BIGINT UNSIGNED NOT NULL,
  signature_key_id CHAR(64) NOT NULL,
  request_signature VARBINARY(128) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  claimed_at DATETIME NULL,
  completed_at DATETIME NULL,
  lease_expires_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  UNIQUE KEY uq_mcp_tenant_idempotency (tenant_user_id,idempotency_key),
  UNIQUE KEY uq_mcp_device_nonce (device_id,device_nonce),
  KEY ix_mcp_tenant_created (tenant_user_id,created_at),
  KEY ix_mcp_device_status_expiry (device_id,status,expires_at),
  KEY ix_mcp_status_expiry (status,expires_at),
  KEY ix_mcp_client_created (oauth_client_id,created_at),
  CONSTRAINT fk_mcp_call_user FOREIGN KEY (tenant_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_mcp_call_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Retention policy (executed opportunistically in bounded batches, not as a
-- permanent worker): delete expired calls and their ciphertext after 15–30 min.
-- DELETE FROM mcp_tool_calls WHERE expires_at < NOW() ORDER BY expires_at LIMIT 200;
