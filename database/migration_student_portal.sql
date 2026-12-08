-- Step 1: Unified Student Portal Schema Updates
-- Links `test_attempts` to `exam_papers` and adds `student_bookmarks` with revision tracking

ALTER TABLE `test_attempts`
  ADD COLUMN IF NOT EXISTS `paper_id` BIGINT UNSIGNED NULL AFTER `test_id`,
  ADD INDEX IF NOT EXISTS `idx_ta_user_status` (`user_id`, `status`);

CREATE TABLE IF NOT EXISTS `student_bookmarks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `paper_id` BIGINT UNSIGNED NULL,
  `personal_note` TEXT NULL,
  `revision_status` ENUM('to_revise', 'mastered') NOT NULL DEFAULT 'to_revise',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sb_user_question` (`user_id`, `question_id`),
  KEY `idx_sb_user_status` (`user_id`, `revision_status`),
  CONSTRAINT `fk_sb_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sb_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrate any legacy `bookmarks` rows into `student_bookmarks`
INSERT IGNORE INTO `student_bookmarks` (`user_id`, `question_id`, `paper_id`, `personal_note`, `revision_status`, `created_at`)
SELECT b.user_id, b.question_id, q.paper_id, b.note, 'to_revise', b.created_at
FROM `bookmarks` b
JOIN `questions` q ON q.id = b.question_id;
