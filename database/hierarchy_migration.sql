-- PYQLAB 4-Level Relational Exam Hierarchy Schema & Seed Data
-- Level 1: exam_categories -> Level 2: sub_exams -> Level 3: year_wise_papers -> Level 4: pyq_questions

CREATE TABLE IF NOT EXISTS `exam_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_name` VARCHAR(120) NOT NULL,
  `exam_code` VARCHAR(40) NOT NULL,
  `badge_icon` VARCHAR(32) NOT NULL DEFAULT 'graduation-cap',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exam_cat_code` (`exam_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sub_exams` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_category_id` INT UNSIGNED NOT NULL,
  `sub_exam_code` VARCHAR(40) NOT NULL,
  `sub_exam_full_name` VARCHAR(180) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sub_exam_cat_code` (`exam_category_id`, `sub_exam_code`),
  KEY `idx_sub_exam_cat` (`exam_category_id`),
  CONSTRAINT `fk_sub_exams_category` FOREIGN KEY (`exam_category_id`) REFERENCES `exam_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `year_wise_papers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_category_id` INT UNSIGNED NOT NULL,
  `sub_exam_id` INT UNSIGNED NOT NULL,
  `paper_year` SMALLINT UNSIGNED NOT NULL,
  `paper_title` VARCHAR(220) NOT NULL,
  `duration_mins` INT UNSIGNED NOT NULL DEFAULT 120,
  `total_marks` DECIMAL(7,2) NOT NULL DEFAULT 200.00,
  `negative_marks` DECIMAL(5,2) NOT NULL DEFAULT 0.66,
  `pdf_asset_url` VARCHAR(255) NULL,
  `status` ENUM('draft','published') NOT NULL DEFAULT 'draft',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_year_paper_sub_year` (`sub_exam_id`, `paper_year`, `paper_title`),
  KEY `idx_ywp_cat_sub` (`exam_category_id`, `sub_exam_id`, `paper_year`),
  CONSTRAINT `fk_ywp_category` FOREIGN KEY (`exam_category_id`) REFERENCES `exam_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ywp_sub_exam` FOREIGN KEY (`sub_exam_id`) REFERENCES `sub_exams` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pyq_questions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_category_id` INT UNSIGNED NOT NULL,
  `sub_exam_id` INT UNSIGNED NOT NULL,
  `paper_id` BIGINT UNSIGNED NOT NULL,
  `question_number` VARCHAR(20) NOT NULL DEFAULT 'Q1',
  `subject_name` ENUM('History','Polity','Geography','Economy','Science and Technology','Environment','Current Affairs') NOT NULL DEFAULT 'Current Affairs',
  `question_type` ENUM('MCQ','ASSERTION_REASON','MATCH_FOLLOWING') NOT NULL DEFAULT 'MCQ',
  `question_en` TEXT NOT NULL,
  `question_hi` TEXT NULL,
  `options_json` LONGTEXT NOT NULL,
  `correct_option` CHAR(1) NOT NULL DEFAULT 'A',
  `explanation_en` TEXT NULL,
  `explanation_hi` TEXT NULL,
  `status` ENUM('draft','published') NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pyq_paper` (`paper_id`),
  KEY `idx_pyq_hierarchy` (`exam_category_id`, `sub_exam_id`, `subject_name`),
  CONSTRAINT `fk_pyq_category` FOREIGN KEY (`exam_category_id`) REFERENCES `exam_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pyq_sub_exam` FOREIGN KEY (`sub_exam_id`) REFERENCES `sub_exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pyq_paper` FOREIGN KEY (`paper_id`) REFERENCES `year_wise_papers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Level 1: Exam Categories
INSERT IGNORE INTO `exam_categories` (`id`, `exam_name`, `exam_code`, `badge_icon`, `is_active`) VALUES
(1, 'UPSC PYQs', 'UPSC', 'landmark', 1),
(2, 'UPPSC PYQs', 'UPPSC', 'building', 1),
(3, 'BPSC PYQs', 'BPSC', 'book-open', 1),
(4, 'UGC NET PYQs', 'UGC_NET', 'graduation-cap', 1);

-- Seed Level 2: Sub-Exams
INSERT IGNORE INTO `sub_exams` (`id`, `exam_category_id`, `sub_exam_code`, `sub_exam_full_name`, `is_active`) VALUES
(1, 1, 'CSE', 'Civil Services Examination', 1),
(2, 1, 'CSAT', 'Civil Services Aptitude Test', 1),
(3, 1, 'CAPF', 'Central Armed Police Forces', 1),
(4, 1, 'NDA', 'National Defence Academy', 1),
(5, 1, 'CDS', 'Combined Defence Services', 1),
(6, 2, 'PCS', 'UPPSC Combined State / Upper Subordinate', 1),
(7, 2, 'RO_ARO', 'Review Officer / Assistant Review Officer', 1),
(8, 3, 'CCE', 'BPSC Combined Competitive Examination', 1),
(9, 4, 'PAPER_1', 'UGC NET General Paper 1 (Teaching & Research)', 1),
(10, 4, 'HISTORY', 'UGC NET History Paper 2', 1);

-- Seed Level 3: Year-Wise Papers (2011-2026) for UPSC CSE
INSERT IGNORE INTO `year_wise_papers` (`exam_category_id`, `sub_exam_id`, `paper_year`, `paper_title`, `duration_mins`, `total_marks`, `negative_marks`, `status`) VALUES
(1, 1, 2026, 'UPSC CSE 2026 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2025, 'UPSC CSE 2025 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2024, 'UPSC CSE 2024 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2023, 'UPSC CSE 2023 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2022, 'UPSC CSE 2022 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2021, 'UPSC CSE 2021 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2020, 'UPSC CSE 2020 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2019, 'UPSC CSE 2019 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2018, 'UPSC CSE 2018 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2017, 'UPSC CSE 2017 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2016, 'UPSC CSE 2016 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2015, 'UPSC CSE 2015 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2014, 'UPSC CSE 2014 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2013, 'UPSC CSE 2013 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2012, 'UPSC CSE 2012 Paper', 120, 200.00, 0.66, 'published'),
(1, 1, 2011, 'UPSC CSE 2011 Paper', 120, 200.00, 0.66, 'published');
