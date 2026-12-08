-- PYQLAB Bulk Paper CSV Schema Update (MySQL 8 / MariaDB)
-- Parent `exam_papers` table + Child `questions` (`paper_id`, `question_order`, nullable `subject_id` & `topic_id`)

CREATE TABLE IF NOT EXISTS `exam_papers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id` INT UNSIGNED NOT NULL,
  `sub_course` VARCHAR(80) NOT NULL DEFAULT 'General',
  `exam_year` SMALLINT UNSIGNED NOT NULL,
  `title` VARCHAR(220) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 120,
  `marks_per_question` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
  `negative_marks` DECIMAL(5,2) NOT NULL DEFAULT 0.66,
  `total_questions` INT UNSIGNED NOT NULL DEFAULT 0,
  `access_type` ENUM('free', 'paid') NOT NULL DEFAULT 'paid',
  `status` ENUM('draft', 'pending_review', 'published') NOT NULL DEFAULT 'draft',
  `test_id` BIGINT UNSIGNED NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exam_papers_slug` (`slug`),
  KEY `idx_exam_papers_lookup` (`exam_id`, `exam_year`, `status`),
  CONSTRAINT `fk_exam_papers_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `questions`
  MODIFY COLUMN `subject_id` INT UNSIGNED NULL DEFAULT NULL,
  MODIFY COLUMN `topic_id` INT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `paper_id` BIGINT UNSIGNED NULL AFTER `topic_id`,
  ADD COLUMN IF NOT EXISTS `question_order` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `paper_id`,
  ADD INDEX IF NOT EXISTS `idx_q_paper` (`paper_id`, `question_order`),
  ADD CONSTRAINT `fk_q_paper` FOREIGN KEY (`paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL;
