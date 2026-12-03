CREATE TABLE IF NOT EXISTS pairing_requests (
 id CHAR(36) PRIMARY KEY,
 pairing_code_id CHAR(36) NOT NULL,
 owner_device CHAR(36) NOT NULL,
 requester_device CHAR(36) NOT NULL,
 status ENUM('pending','accepted','rejected','expired') NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL,
 decided_at DATETIME NULL,
 FOREIGN KEY(pairing_code_id) REFERENCES pairing_codes(id) ON DELETE CASCADE,
 FOREIGN KEY(owner_device) REFERENCES devices(id) ON DELETE CASCADE,
 FOREIGN KEY(requester_device) REFERENCES devices(id) ON DELETE CASCADE,
 UNIQUE KEY uq_pairing_code_request(pairing_code_id),
 INDEX(owner_device,status,expires_at),
 INDEX(requester_device,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @dcp_presence_paused_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='device_pairings' AND COLUMN_NAME='presence_paused_at');
SET @dcp_presence_pause_ddl = IF(@dcp_presence_paused_column_exists=0,'ALTER TABLE device_pairings ADD COLUMN presence_paused_at DATETIME NULL AFTER scopes','DO 0');
PREPARE dcp_presence_pause_stmt FROM @dcp_presence_pause_ddl;
EXECUTE dcp_presence_pause_stmt;
DEALLOCATE PREPARE dcp_presence_pause_stmt;

CREATE TABLE IF NOT EXISTS external_agent_gateways (
 device_id CHAR(36) PRIMARY KEY,
 public_key MEDIUMTEXT NOT NULL,
 key_id CHAR(64) NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 kill_switch_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(device_id) REFERENCES devices(id) ON DELETE CASCADE,
 INDEX(enabled,kill_switch_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS external_agent_pin_uses (
 device_id CHAR(36) NOT NULL,
 pin_slot BIGINT NOT NULL,
 source_hash CHAR(64) NOT NULL,
 session_id CHAR(36) NOT NULL,
 used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(device_id,pin_slot),
 UNIQUE KEY(session_id),
 FOREIGN KEY(device_id) REFERENCES devices(id) ON DELETE CASCADE,
 INDEX(used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS external_agent_sessions (
 id CHAR(36) PRIMARY KEY,
 owner_device CHAR(36) NOT NULL,
 agent_identity VARCHAR(120) NOT NULL,
 agent_label VARCHAR(120) NOT NULL,
 requested_scopes_json JSON NOT NULL,
 granted_scopes_json JSON NULL,
 session_token_hash CHAR(64) NOT NULL UNIQUE,
 wrapped_session_key MEDIUMTEXT NOT NULL,
 status ENUM('pending','approved','denied','revoked','expired') NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 approved_at DATETIME NULL,
 last_activity_at DATETIME NULL,
 expires_at DATETIME NOT NULL,
 idle_expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 FOREIGN KEY(owner_device) REFERENCES devices(id) ON DELETE CASCADE,
 INDEX(owner_device,status,expires_at),
 INDEX(status,expires_at,idle_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS external_agent_messages (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 request_id CHAR(36) NOT NULL,
 session_id CHAR(36) NOT NULL,
 direction ENUM('agent_request','agent_result') NOT NULL,
 ciphertext MEDIUMBLOB NOT NULL,
 iv VARCHAR(32) NOT NULL,
 status ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 completed_at DATETIME NULL,
 FOREIGN KEY(session_id) REFERENCES external_agent_sessions(id) ON DELETE CASCADE,
 UNIQUE KEY(request_id,direction),
 INDEX(session_id,direction,status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS external_agent_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id CHAR(36) NULL,
 owner_device CHAR(36) NOT NULL,
 agent_identity VARCHAR(120) NOT NULL,
 capability VARCHAR(64) NOT NULL,
 target VARCHAR(512) NOT NULL DEFAULT '',
 result VARCHAR(24) NOT NULL,
 duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
 details_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(session_id) REFERENCES external_agent_sessions(id) ON DELETE SET NULL,
 FOREIGN KEY(owner_device) REFERENCES devices(id) ON DELETE CASCADE,
 INDEX(owner_device,created_at),
 INDEX(session_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
