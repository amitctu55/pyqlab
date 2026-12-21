-- Migration v2: Students referral columns & trigger_event / redemption limits

ALTER TABLE `students`
  ADD COLUMN `referral_code` VARCHAR(24) NULL DEFAULT NULL,
  ADD COLUMN `referred_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN `referral_points` INT NOT NULL DEFAULT 0,
  ADD UNIQUE KEY `uk_students_referral_code` (`referral_code`),
  ADD KEY `idx_students_referred_by` (`referred_by`);

ALTER TABLE `users`
  ADD COLUMN `referral_points` INT NOT NULL DEFAULT 0 AFTER `referred_by`;

ALTER TABLE `referral_settings`
  ADD COLUMN `min_redeem_points` INT UNSIGNED NOT NULL DEFAULT 10 AFTER `point_value_inr`,
  ADD COLUMN `max_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 50.00 AFTER `min_redeem_points`,
  ADD COLUMN `trigger_event` ENUM('signup','first_purchase') NOT NULL DEFAULT 'first_purchase' AFTER `max_discount_percent`;
