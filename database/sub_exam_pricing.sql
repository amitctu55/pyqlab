-- Sub-Exam Individual Pricing & Payment Migration
-- Extends `sub_exams` with access_type, selling_price, mrp_price, validity_days, is_purchasable, updated_at

ALTER TABLE `sub_exams`
  ADD COLUMN IF NOT EXISTS `access_type` ENUM('paid','free') NOT NULL DEFAULT 'paid' AFTER `sub_exam_full_name`,
  ADD COLUMN IF NOT EXISTS `selling_price` DECIMAL(10,2) NOT NULL DEFAULT 499.00 AFTER `access_type`,
  ADD COLUMN IF NOT EXISTS `mrp_price` DECIMAL(10,2) NOT NULL DEFAULT 999.00 AFTER `selling_price`,
  ADD COLUMN IF NOT EXISTS `validity_days` INT NOT NULL DEFAULT 365 AFTER `mrp_price`,
  ADD COLUMN IF NOT EXISTS `is_purchasable` TINYINT(1) NOT NULL DEFAULT 1 AFTER `validity_days`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `is_active`;

-- Seed default pricing for UPSC Sub-Exams
UPDATE `sub_exams` SET `access_type` = 'paid', `selling_price` = 790.00, `mrp_price` = 1499.00, `validity_days` = 365, `is_purchasable` = 1 WHERE `sub_exam_code` = 'CSE';
UPDATE `sub_exams` SET `access_type` = 'paid', `selling_price` = 499.00, `mrp_price` = 999.00, `validity_days` = 365, `is_purchasable` = 1 WHERE `sub_exam_code` = 'CSAT';
UPDATE `sub_exams` SET `access_type` = 'paid', `selling_price` = 499.00, `mrp_price` = 999.00, `validity_days` = 365, `is_purchasable` = 1 WHERE `sub_exam_code` = 'CAPF';
UPDATE `sub_exams` SET `access_type` = 'paid', `selling_price` = 499.00, `mrp_price` = 999.00, `validity_days` = 365, `is_purchasable` = 1 WHERE `sub_exam_code` = 'NDA';
UPDATE `sub_exams` SET `access_type` = 'paid', `selling_price` = 499.00, `mrp_price` = 999.00, `validity_days` = 365, `is_purchasable` = 1 WHERE `sub_exam_code` = 'CDS';

-- Sync UPSC CSE price in courses table as well
UPDATE `courses` SET `price_inr` = 790.00, `mrp_inr` = 1499.00 WHERE `exam_category` = 'UPSC' AND `sub_course_name` = 'CSE';
