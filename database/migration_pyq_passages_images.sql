-- Migration: Support Bilingual Passages, Embedded Images, Custom Marks & CSAT Subjects in pyq_questions

ALTER TABLE `pyq_questions`
  MODIFY COLUMN `subject_name` VARCHAR(100) NOT NULL DEFAULT 'General',
  MODIFY COLUMN `question_type` VARCHAR(60) NOT NULL DEFAULT 'MCQ',
  ADD COLUMN `passage_id` VARCHAR(40) NULL DEFAULT NULL AFTER `question_type`,
  ADD COLUMN `passage_en` MEDIUMTEXT NULL DEFAULT NULL AFTER `passage_id`,
  ADD COLUMN `passage_hi` MEDIUMTEXT NULL DEFAULT NULL AFTER `passage_en`,
  ADD COLUMN `image_path` VARCHAR(500) NULL DEFAULT NULL AFTER `passage_hi`,
  ADD COLUMN `image_alt` VARCHAR(500) NULL DEFAULT NULL AFTER `image_path`,
  ADD COLUMN `marks` DECIMAL(6,2) NULL DEFAULT NULL AFTER `explanation_hi`,
  ADD COLUMN `negative_marks` DECIMAL(6,2) NULL DEFAULT NULL AFTER `marks`,
  ADD COLUMN `notes` TEXT NULL DEFAULT NULL AFTER `negative_marks`,
  ADD KEY `idx_pq_paper_qno` (`paper_id`, `question_number`);
