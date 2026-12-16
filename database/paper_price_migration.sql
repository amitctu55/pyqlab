-- 4-Level PYQ Hierarchy: Optional per-paper pricing on year_wise_papers
SET NAMES utf8mb4;

ALTER TABLE year_wise_papers
  ADD COLUMN IF NOT EXISTS paper_price DECIMAL(10,2) NULL DEFAULT NULL AFTER is_free_trial;
