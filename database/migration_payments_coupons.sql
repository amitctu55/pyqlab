-- Safe Idempotent Migration for Payment Gateway & Admin Coupon System (PYQLAB)
-- Charset: utf8mb4

CREATE TABLE IF NOT EXISTS `coupons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `discount_type` ENUM('percentage','flat','percent') NOT NULL DEFAULT 'percentage',
  `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 10.00,
  `max_discount_amount` DECIMAL(10,2) NULL DEFAULT NULL,
  `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `usage_limit` INT UNSIGNED NULL DEFAULT NULL,
  `per_user_limit` INT UNSIGNED NOT NULL DEFAULT 1,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `applicable_scope` ENUM('all','sub_exam','pass') NOT NULL DEFAULT 'all',
  `applicable_ids` TEXT NULL DEFAULT NULL,
  `valid_from` DATETIME NULL DEFAULT NULL,
  `valid_until` DATETIME NULL DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_coupon_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupon_usages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `coupon_id` INT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `discount_applied` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `used_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cu_coupon_user` (`coupon_id`, `user_id`),
  KEY `idx_cu_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gateway_mode` ENUM('test','live') NOT NULL DEFAULT 'test',
  `active_gateway` ENUM('razorpay','cashfree','demo_test') NOT NULL DEFAULT 'demo_test',
  `api_key_id` VARCHAR(191) NULL DEFAULT NULL,
  `api_key_secret` TEXT NULL DEFAULT NULL,
  `webhook_secret` TEXT NULL DEFAULT NULL,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'INR',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `payment_settings` (`id`, `gateway_mode`, `active_gateway`, `currency`)
SELECT 1, 'test', 'demo_test', 'INR'
WHERE NOT EXISTS (SELECT 1 FROM `payment_settings` WHERE `id` = 1);
