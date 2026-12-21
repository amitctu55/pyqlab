-- Localhost Outbox Queue Table (runs on Localhost DB)
CREATE TABLE IF NOT EXISTS `sync_outbox` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_uuid` CHAR(36) NOT NULL,
  `table_name` VARCHAR(64) NOT NULL,
  `operation` ENUM('INSERT','UPDATE','DELETE') NOT NULL,
  `pk_column` VARCHAR(64) NOT NULL,
  `pk_value` VARCHAR(128) NOT NULL,
  `payload_json` LONGTEXT NULL,
  `status` ENUM('pending','synced','failed') NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_error` TEXT NULL,
  `next_retry_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `synced_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sync_event_uuid` (`event_uuid`),
  KEY `idx_sync_poll` (`status`, `next_retry_at`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotency Log Table (runs on Target/Remote DB)
-- Tracks processed event_uuid values so retries never double-apply.
CREATE TABLE IF NOT EXISTS `sync_applied_events` (
  `event_uuid` CHAR(36) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
