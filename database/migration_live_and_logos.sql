-- Migration: Add Live status flag to year_wise_papers and Exam Logo columns
ALTER TABLE year_wise_papers
  ADD COLUMN is_live TINYINT(1) NOT NULL DEFAULT 0 AFTER status;

UPDATE year_wise_papers
  SET is_live = 1
  WHERE status = 'published';

ALTER TABLE exam_categories
  ADD COLUMN logo VARCHAR(255) NULL DEFAULT NULL AFTER badge_icon;

ALTER TABLE exams
  ADD COLUMN logo VARCHAR(255) NULL DEFAULT NULL AFTER code;
