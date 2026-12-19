-- Migration: Mentor Chat Connecting Status & System Messages
-- Safe to run multiple times (idempotent)

ALTER TABLE `mentorship_requests`
  ADD COLUMN IF NOT EXISTS `chat_connection_status` ENUM('idle','connecting','connected') NOT NULL DEFAULT 'idle',
  ADD COLUMN IF NOT EXISTS `connecting_updated_at` DATETIME NULL DEFAULT NULL;

ALTER TABLE `mentorship_messages`
  ADD COLUMN IF NOT EXISTS `message_type` ENUM('text','system_connecting') NOT NULL DEFAULT 'text';
