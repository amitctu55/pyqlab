-- Migration: Staff Monthly Sales Targets & Commission Payouts
-- Safe to run multiple times (idempotent)

CREATE TABLE IF NOT EXISTS `staff_targets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id` BIGINT UNSIGNED NOT NULL,
  `month_year` CHAR(7) NOT NULL COMMENT 'Format: YYYY-MM',
  `target_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `commission_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Percentage e.g. 5.00',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_staff_month_target` (`staff_id`, `month_year`),
  KEY `idx_st_month` (`month_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_payouts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id` BIGINT UNSIGNED NOT NULL,
  `month_year` CHAR(7) NOT NULL COMMENT 'Format: YYYY-MM',
  `total_sales_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `commission_earned` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payout_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('pending','partial','paid') NOT NULL DEFAULT 'pending',
  `paid_at` DATETIME NULL DEFAULT NULL,
  `payment_reference` VARCHAR(120) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_staff_month_payout` (`staff_id`, `month_year`),
  KEY `idx_sp_month_status` (`month_year`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
