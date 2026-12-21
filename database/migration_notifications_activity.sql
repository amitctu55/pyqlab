-- Migration: Unified Notifications, Activity IP Logs & RBAC Permission

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `recipient` VARCHAR(180) NULL DEFAULT NULL,
  `recipient_role` ENUM('student','mentor','staff','admin','super_admin','system') NOT NULL DEFAULT 'student',
  `type` ENUM('system','email','sms','booking','payment','dispute','security','activity') NOT NULL DEFAULT 'system',
  `channel` ENUM('in_app','email','sms') NOT NULL DEFAULT 'in_app',
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('sent','failed','queued') NOT NULL DEFAULT 'sent',
  `action_url` VARCHAR(255) NULL DEFAULT NULL,
  `channel_status` LONGTEXT NULL DEFAULT NULL,
  `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `error_log` TEXT NULL DEFAULT NULL,
  `read_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`recipient_user_id`, `is_read`, `created_at`),
  KEY `idx_notif_role_read` (`recipient_role`, `is_read`, `created_at`),
  KEY `idx_notif_type` (`type`, `created_at`),
  KEY `idx_notif_channel` (`channel`, `created_at`),
  KEY `idx_notif_is_read` (`is_read`, `created_at`),
  KEY `idx_notif_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `actor_name` VARCHAR(150) NULL DEFAULT NULL,
  `actor_email` VARCHAR(160) NULL DEFAULT NULL,
  `role` VARCHAR(40) NOT NULL DEFAULT 'student',
  `action` VARCHAR(100) NOT NULL,
  `details` TEXT NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_act_user_created` (`user_id`, `created_at`),
  KEY `idx_act_role_created` (`role`, `created_at`),
  KEY `idx_act_ip` (`ip_address`),
  KEY `idx_act_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alter existing tables safely if upgrading from earlier schema
ALTER TABLE `notifications`
  MODIFY COLUMN `recipient_role` ENUM('student','mentor','staff','admin','super_admin','system') NOT NULL DEFAULT 'student',
  ADD COLUMN IF NOT EXISTS `recipient` VARCHAR(180) NULL DEFAULT NULL AFTER `recipient_user_id`,
  ADD COLUMN IF NOT EXISTS `channel` ENUM('in_app','email','sms') NOT NULL DEFAULT 'in_app' AFTER `type`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('sent','failed','queued') NOT NULL DEFAULT 'sent' AFTER `message`,
  ADD COLUMN IF NOT EXISTS `error_log` TEXT NULL DEFAULT NULL AFTER `is_read`;

ALTER TABLE `notifications`
  ADD INDEX IF NOT EXISTS `idx_notif_channel` (`channel`, `created_at`),
  ADD INDEX IF NOT EXISTS `idx_notif_is_read` (`is_read`, `created_at`),
  ADD INDEX IF NOT EXISTS `idx_notif_created` (`created_at`);

UPDATE `notifications` SET `channel` = 'email' WHERE `type` = 'email' AND `channel` = 'in_app';
UPDATE `notifications` SET `channel` = 'sms' WHERE `type` = 'sms' AND `channel` = 'in_app';

ALTER TABLE `activity_logs`
  ADD COLUMN IF NOT EXISTS `actor_name` VARCHAR(150) NULL DEFAULT NULL AFTER `user_id`,
  ADD COLUMN IF NOT EXISTS `actor_email` VARCHAR(160) NULL DEFAULT NULL AFTER `actor_name`;

ALTER TABLE `activity_logs`
  ADD INDEX IF NOT EXISTS `idx_act_created` (`created_at`);

-- Seed RBAC permission for Notifications & Activity IP Logs
INSERT IGNORE INTO `permissions` (`module`, `action`, `slug`, `description`)
VALUES ('notifications_logs', 'view', 'view_notifications_logs', 'View Notifications & Activity IP Logs');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.slug = 'view_notifications_logs'
WHERE r.slug IN ('super_admin', 'admin');
