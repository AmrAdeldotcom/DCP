CREATE TABLE IF NOT EXISTS cloud_device_usage_monthly (
  device_id CHAR(36) NOT NULL,
  month CHAR(7) NOT NULL,
  request_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (device_id, month),
  INDEX idx_cloud_device_usage_month (month, updated_at),
  CONSTRAINT fk_cloud_device_usage_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
