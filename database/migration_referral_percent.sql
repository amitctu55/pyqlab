-- Migration: Configurable Purchase Reward Percentage & Cap

ALTER TABLE `referral_settings`
  ADD COLUMN `purchase_reward_type` ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage' AFTER `referrer_purchase_points`,
  ADD COLUMN `purchase_reward_percent` DECIMAL(5,2) NOT NULL DEFAULT 10.00 AFTER `purchase_reward_type`,
  ADD COLUMN `purchase_reward_base` ENUM('net_paid','subtotal') NOT NULL DEFAULT 'net_paid' AFTER `purchase_reward_percent`,
  ADD COLUMN `min_reward_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `purchase_reward_base`,
  ADD COLUMN `max_reward_points` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `min_reward_order_amount`;
