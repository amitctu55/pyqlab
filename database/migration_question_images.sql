-- Migration: Add has_image flag to pyq_questions (if not already present)
ALTER TABLE `pyq_questions`
  ADD COLUMN `has_image` TINYINT(1) NOT NULL DEFAULT 0 AFTER `passage_hi`;

UPDATE `pyq_questions`
SET `has_image` = 1
WHERE (`image_path` IS NOT NULL AND `image_path` <> '')
   OR (`image_alt` IS NOT NULL AND `image_alt` <> '');
