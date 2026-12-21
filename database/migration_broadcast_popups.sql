-- Migration: Admin Broadcast Composer, Web Popups, Dismissals & RBAC Permission

ALTER TABLE `notifications`
  MODIFY COLUMN `channel` ENUM('in_app','email','sms','popup') NOT NULL DEFAULT 'in_app',
  ADD COLUMN `is_popup` TINYINT(1) NOT NULL DEFAULT 0 AFTER `channel`,
  ADD COLUMN `popup_type` ENUM('info','success','warning','urgent') NULL DEFAULT NULL AFTER `is_popup`,
  ADD COLUMN `popup_mode` ENUM('show_once','until_dismissed') NOT NULL DEFAULT 'until_dismissed' AFTER `popup_type`,
  ADD COLUMN `cta_text` VARCHAR(80) NULL DEFAULT NULL AFTER `popup_mode`,
  ADD COLUMN `cta_url` VARCHAR(255) NULL DEFAULT NULL AFTER `cta_text`,
  ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `cta_url`,
  ADD COLUMN `scheduled_at` DATETIME NULL DEFAULT NULL AFTER `expires_at`,
  ADD COLUMN `sent_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `actor_user_id`,
  ADD COLUMN `audience_scope` VARCHAR(40) NULL DEFAULT NULL AFTER `sent_by`,
  ADD INDEX `idx_notif_popup_active` (`is_popup`, `expires_at`, `scheduled_at`),
  ADD INDEX `idx_notif_sent_by` (`sent_by`);

CREATE TABLE IF NOT EXISTS `notification_dismissals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `notification_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `dismissed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_notif_dismiss_user` (`notification_id`, `user_id`),
  KEY `idx_dismiss_user` (`user_id`),
  CONSTRAINT `fk_nd_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed RBAC permission for sending notifications & broadcasts
INSERT IGNORE INTO `permissions` (`module`, `action`, `slug`, `description`)
VALUES ('notifications_logs', 'create', 'send_notifications', 'Compose and broadcast In-App, Web Popup, Email, and SMS notifications');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.slug = 'send_notifications'
WHERE r.slug IN ('super_admin', 'admin');
