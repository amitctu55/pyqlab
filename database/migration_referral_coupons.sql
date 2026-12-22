-- Migration: Convert Referral Points to One-Time Checkout Coupons

ALTER TABLE `coupons`
  MODIFY COLUMN `status` ENUM('active','inactive','used','expired','cancelled') NOT NULL DEFAULT 'active',
  ADD COLUMN `source` ENUM('admin','referral_points') NOT NULL DEFAULT 'admin' AFTER `discount_value`,
  ADD COLUMN `owner_student_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `source`,
  ADD COLUMN `points_spent` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `owner_student_id`,
  ADD COLUMN `used_by_student_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `used_count`,
  ADD COLUMN `used_on_order_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `used_by_student_id`,
  ADD COLUMN `used_at` DATETIME NULL DEFAULT NULL AFTER `expires_at`,
  ADD INDEX `idx_coupons_source_status` (`source`, `status`),
  ADD INDEX `idx_coupons_owner` (`owner_student_id`);

ALTER TABLE `referral_point_ledger`
  MODIFY COLUMN `source` ENUM('signup_bonus','purchase_reward','checkout_redeem','payout_request','payout_refund','admin_adjustment','coupon_generated','coupon_refunded') NOT NULL;

ALTER TABLE `referral_settings`
  ADD COLUMN `min_coupon_points` INT UNSIGNED NOT NULL DEFAULT 10 AFTER `min_redeem_points`,
  ADD COLUMN `coupon_expiry_days` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `min_coupon_points`;
