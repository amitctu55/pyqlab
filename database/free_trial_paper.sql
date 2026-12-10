-- Add 1st Paper Free support to sub_exams and year_wise_papers

ALTER TABLE `sub_exams`
  ADD COLUMN IF NOT EXISTS `first_paper_free` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_purchasable`;

ALTER TABLE `year_wise_papers`
  ADD COLUMN IF NOT EXISTS `is_free_trial` TINYINT(1) NOT NULL DEFAULT 0 AFTER `negative_marks`;

-- Mark the 2011 paper (1st paper) as 1st Paper Free by default
UPDATE `year_wise_papers` SET `is_free_trial` = 0;
UPDATE `year_wise_papers` SET `is_free_trial` = 1 WHERE `paper_year` = 2011;
