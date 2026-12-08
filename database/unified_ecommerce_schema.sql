-- Unified E-Commerce & Access Control Schema for PYQLAB (UTF-8mb4)
-- Preserves existing users, sub_course_pricing, pass_plans, and user_subscriptions tables.

SET NAMES utf8mb4;

-- 1. Unified Courses Table (synced from sub_course_pricing)
CREATE TABLE IF NOT EXISTS `courses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_category` VARCHAR(60) NOT NULL,
  `sub_course_name` VARCHAR(120) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(160) NOT NULL,
  `price_inr` DECIMAL(10,2) NOT NULL DEFAULT 499.00,
  `mrp_inr` DECIMAL(10,2) NOT NULL DEFAULT 999.00,
  `first_test_free` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_courses_exam_sub` (`exam_category`, `sub_course_name`),
  UNIQUE KEY `uk_courses_slug` (`slug`),
  KEY `idx_courses_active` (`is_active`, `exam_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Unified Pass Plans Table (synced from pass_plans)
CREATE TABLE IF NOT EXISTS `plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `duration_days` INT UNSIGNED NOT NULL,
  `price_inr` DECIMAL(10,2) NOT NULL,
  `mrp_inr` DECIMAL(10,2) NOT NULL,
  `badge` VARCHAR(50) NULL,
  `exam_scope` VARCHAR(40) NOT NULL DEFAULT 'All Exams Pass',
  `features_json` LONGTEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plans_slug` (`slug`),
  KEY `idx_plans_active_sort` (`is_active`, `sort_order`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Unified Persistent Cart Table (Session + User ID)
CREATE TABLE IF NOT EXISTS `cart` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `session_id` VARCHAR(128) NOT NULL,
  `item_type` ENUM('pass','course') NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `item_title` VARCHAR(200) NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cart_session_item` (`session_id`, `item_type`, `item_id`),
  KEY `idx_cart_user` (`user_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Unified Orders Table
CREATE TABLE IF NOT EXISTS `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_uid` VARCHAR(40) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `coupon_code` VARCHAR(40) NULL,
  `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(50) NULL DEFAULT 'Razorpay / UPI',
  `gateway_order_id` VARCHAR(100) NULL,
  `gateway_txn_id` VARCHAR(100) NULL,
  `status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orders_uid` (`order_uid`),
  KEY `idx_orders_user_status` (`user_id`, `status`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Order Line Items Table (supports mixed Passes + Individual Courses in one order)
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `item_type` ENUM('pass','course') NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `item_title` VARCHAR(200) NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oi_order` (`order_id`),
  KEY `idx_oi_item` (`item_type`, `item_id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed courses from sub_course_pricing
INSERT INTO `courses` (`exam_category`, `sub_course_name`, `title`, `slug`, `price_inr`, `mrp_inr`, `first_test_free`, `is_active`)
SELECT
  `exam_category`,
  `sub_course_name`,
  CONCAT(`exam_category`, ' ', `sub_course_name`, ' (2011–2026)'),
  LOWER(REPLACE(REPLACE(CONCAT(`exam_category`, '-', `sub_course_name`), ' ', '-'), '/', '-')),
  `selling_price`,
  `mrp_price`,
  1,
  `is_active`
FROM `sub_course_pricing`
ON DUPLICATE KEY UPDATE
  `price_inr` = VALUES(`price_inr`),
  `mrp_inr` = VALUES(`mrp_inr`),
  `is_active` = VALUES(`is_active`);

-- Seed plans from pass_plans
INSERT INTO `plans` (`id`, `name`, `slug`, `duration_days`, `price_inr`, `mrp_inr`, `badge`, `exam_scope`, `features_json`, `is_active`, `sort_order`)
SELECT `id`, `name`, `slug`, `duration_days`, `price_inr`, `mrp_inr`, `badge`, `exam_scope`, `features_json`, `is_active`, `sort_order`
FROM `pass_plans`
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `duration_days` = VALUES(`duration_days`),
  `price_inr` = VALUES(`price_inr`),
  `mrp_inr` = VALUES(`mrp_inr`),
  `badge` = VALUES(`badge`),
  `is_active` = VALUES(`is_active`);
