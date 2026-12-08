-- PYQLAB Question Palette Toggle & Server-Synced Pause/Resume Timer Migration

ALTER TABLE `exam_papers`
  ADD COLUMN IF NOT EXISTS `disable_question_palette` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `allow_test_pause` TINYINT(1) NOT NULL DEFAULT 1 AFTER `disable_question_palette`,
  ADD COLUMN IF NOT EXISTS `max_pauses` INT NOT NULL DEFAULT 0 AFTER `allow_test_pause`;

ALTER TABLE `tests`
  ADD COLUMN IF NOT EXISTS `disable_question_palette` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `allow_test_pause` TINYINT(1) NOT NULL DEFAULT 1 AFTER `disable_question_palette`,
  ADD COLUMN IF NOT EXISTS `max_pauses` INT NOT NULL DEFAULT 0 AFTER `allow_test_pause`;

ALTER TABLE `test_attempts`
  ADD COLUMN IF NOT EXISTS `timer_status` ENUM('running', 'paused', 'submitted') NOT NULL DEFAULT 'running' AFTER `time_remaining_seconds`,
  ADD COLUMN IF NOT EXISTS `last_tick_at` DATETIME NULL AFTER `timer_status`,
  ADD COLUMN IF NOT EXISTS `paused_at` DATETIME NULL AFTER `last_tick_at`,
  ADD COLUMN IF NOT EXISTS `pause_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `paused_at`;
