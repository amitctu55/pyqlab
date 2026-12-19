-- ============================================================================
-- Email Gateway, Email Logs, Email OTP Login & Password Reset Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4)
-- ============================================================================

-- Standalone-safe users table (matches existing pyq_ai.users structure)
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(20) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active', 'suspended', 'pending') NOT NULL DEFAULT 'active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  KEY `idx_users_role_status` (`role_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1. Email Gateway Settings (single active configuration row or latest row)
CREATE TABLE IF NOT EXISTS `email_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `smtp_host` VARCHAR(255) NOT NULL,
  `smtp_port` SMALLINT UNSIGNED NOT NULL DEFAULT 587,
  `smtp_encryption` ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
  `smtp_username` VARCHAR(255) NOT NULL DEFAULT '',
  `smtp_password_encrypted` TEXT NOT NULL,
  `from_email` VARCHAR(160) NOT NULL,
  `from_name` VARCHAR(120) NOT NULL,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_self_signed_ssl` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_settings_enabled` (`is_enabled`),
  CONSTRAINT `fk_email_settings_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Email Delivery Logs
CREATE TABLE IF NOT EXISTS `email_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient_email` VARCHAR(160) NOT NULL,
  `sender_email` VARCHAR(255) NULL DEFAULT NULL,
  `subject` VARCHAR(255) NOT NULL,
  `email_type` ENUM('otp', 'password_reset', 'notification', 'test') NOT NULL DEFAULT 'notification',
  `status` ENUM('sent', 'failed') NOT NULL,
  `error_message` TEXT NULL,
  `body_html` LONGTEXT NULL,
  `body_text` TEXT NULL,
  `otp_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_logs_recipient` (`recipient_email`),
  KEY `idx_email_logs_recipient_sent` (`recipient_email`, `sent_at`),
  KEY `idx_email_logs_type_status` (`email_type`, `status`),
  KEY `idx_email_logs_sent_at` (`sent_at`),
  KEY `idx_email_logs_otp_id` (`otp_id`),
  CONSTRAINT `fk_email_logs_otp_id`
    FOREIGN KEY (`otp_id`) REFERENCES `otp_codes` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Email OTP Login Codes
CREATE TABLE IF NOT EXISTS `otp_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `user_role` VARCHAR(30) NOT NULL DEFAULT 'student',
  `purpose` VARCHAR(40) NOT NULL DEFAULT 'login',
  `code_hash` VARCHAR(255) NOT NULL,
  `otp_encrypted` TEXT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_email_active` (`email`, `is_used`, `expires_at`),
  KEY `idx_otp_email_purpose` (`email`, `purpose`, `is_used`, `expires_at`),
  KEY `idx_otp_email_purpose_created` (`email`, `purpose`, `created_at`),
  KEY `idx_otp_user_created` (`user_id`, `created_at`),
  KEY `idx_otp_expires_at` (`expires_at`),
  CONSTRAINT `fk_otp_codes_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Forgot Password Reset Tokens
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_password_resets_token_hash` (`token_hash`),
  KEY `idx_password_resets_email_active` (`email`, `is_used`, `expires_at`),
  KEY `idx_password_resets_expires_at` (`expires_at`),
  CONSTRAINT `fk_password_resets_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
