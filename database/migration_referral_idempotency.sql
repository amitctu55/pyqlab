-- Migration: Referral Reward Idempotency & Reversal Integrity

ALTER TABLE `referral_point_ledger`
  MODIFY COLUMN `source` ENUM('signup_bonus','purchase_reward','checkout_redeem','payout_request','payout_refund','admin_adjustment','coupon_generated','coupon_refunded','reward_reversal') NOT NULL,
  ADD COLUMN `event_key` VARCHAR(120) NULL DEFAULT NULL AFTER `reference_id`,
  ADD UNIQUE KEY `uk_rpl_event_key` (`event_key`);

ALTER TABLE `referrals`
  MODIFY COLUMN `status` ENUM('pending','converted','flagged','reversed') NOT NULL DEFAULT 'pending';
