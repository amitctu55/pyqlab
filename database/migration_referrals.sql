-- Migration: Referral, Points & Payout Management System

ALTER TABLE `users`
  ADD COLUMN `referral_code` VARCHAR(24) NULL DEFAULT NULL AFTER `status`,
  ADD COLUMN `referred_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `referral_code`,
  ADD UNIQUE KEY `uk_users_referral_code` (`referral_code`),
  ADD KEY `idx_users_referred_by` (`referred_by`);

ALTER TABLE `orders`
  ADD COLUMN `referral_points_used` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `discount_amount`,
  ADD COLUMN `referral_discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `referral_points_used`;

CREATE TABLE IF NOT EXISTS `referral_settings` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `signup_bonus_points` INT UNSIGNED NOT NULL DEFAULT 25,
  `referrer_purchase_points` INT UNSIGNED NOT NULL DEFAULT 100,
  `referee_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `referee_bonus_points` INT UNSIGNED NOT NULL DEFAULT 25,
  `point_value_inr` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `min_payout_amount` DECIMAL(10,2) NOT NULL DEFAULT 200.00,
  `max_points_per_order` INT UNSIGNED NOT NULL DEFAULT 200,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `referral_settings`
  (`id`, `is_enabled`, `signup_bonus_points`, `referrer_purchase_points`, `referee_discount_percent`, `referee_bonus_points`, `point_value_inr`, `min_payout_amount`, `max_points_per_order`)
VALUES (1, 1, 25, 100, 0.00, 25, 1.00, 200.00, 200);

CREATE TABLE IF NOT EXISTS `referrals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `referrer_id` BIGINT UNSIGNED NOT NULL,
  `referee_id` BIGINT UNSIGNED NOT NULL,
  `referral_code` VARCHAR(24) NOT NULL,
  `status` ENUM('pending','converted','flagged') NOT NULL DEFAULT 'pending',
  `order_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `points_awarded` INT UNSIGNED NOT NULL DEFAULT 0,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `converted_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ref_referee` (`referee_id`),
  KEY `idx_ref_referrer` (`referrer_id`, `status`),
  KEY `idx_ref_code` (`referral_code`),
  KEY `idx_ref_ip` (`ip_address`),
  KEY `idx_ref_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `referral_point_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `type` ENUM('credit','debit') NOT NULL,
  `points` INT UNSIGNED NOT NULL,
  `balance_after` INT NOT NULL DEFAULT 0,
  `source` ENUM('signup_bonus','purchase_reward','checkout_redeem','payout_request','payout_refund','admin_adjustment') NOT NULL,
  `reference_id` VARCHAR(64) NULL DEFAULT NULL,
  `note` VARCHAR(255) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rpl_user_created` (`user_id`, `created_at`),
  KEY `idx_rpl_source` (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `referral_payouts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `points_used` INT UNSIGNED NOT NULL,
  `amount_inr` DECIMAL(10,2) NOT NULL,
  `payout_method` ENUM('upi','bank') NOT NULL,
  `payout_details` TEXT NOT NULL,
  `status` ENUM('pending','approved','paid','rejected') NOT NULL DEFAULT 'pending',
  `transaction_ref` VARCHAR(120) NULL DEFAULT NULL,
  `admin_note` VARCHAR(255) NULL DEFAULT NULL,
  `processed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rp_user_status` (`user_id`, `status`),
  KEY `idx_rp_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed RBAC permission for Referral Manager
INSERT IGNORE INTO `permissions` (`module`, `action`, `slug`, `description`)
VALUES ('referrals', 'edit', 'manage_referrals', 'Manage referral settings, payouts, user points, and activity');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.slug = 'manage_referrals'
WHERE r.slug IN ('super_admin', 'admin');
