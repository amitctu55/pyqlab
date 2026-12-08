-- Humanities PYQ Exam Platform - MySQL 8.0 / MariaDB 10.4+ Schema
-- Supports UPSC, UPPSC, BPSC, and UGC NET with Bilingual (EN/HI) & Granular RBAC

CREATE DATABASE IF NOT EXISTS `pyq_ai`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `pyq_ai`;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- 1. RBAC & USERS
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(60) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(60) NOT NULL,
  `action` ENUM('view', 'create', 'edit', 'delete', 'publish', 'export') NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_permissions_slug` (`slug`),
  KEY `idx_permissions_module` (`module`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(20) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `preferred_exam` VARCHAR(40) NULL DEFAULT 'UPSC',
  `preferred_lang` ENUM('en', 'hi') NOT NULL DEFAULT 'en',
  `status` ENUM('active', 'suspended', 'pending') NOT NULL DEFAULT 'active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  KEY `idx_users_phone` (`phone`),
  KEY `idx_users_role_status` (`role_id`, `status`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` VARCHAR(64) NULL,
  `details_json` JSON NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`, `entity_id`),
  KEY `idx_audit_user_time` (`user_id`, `created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. ACADEMIC TAXONOMY
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `exams` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `code` VARCHAR(30) NOT NULL,
  `description` TEXT NULL,
  `year_range` VARCHAR(30) NULL DEFAULT '2010-2026',
  `default_negative_ratio` DECIMAL(5,3) NOT NULL DEFAULT 0.333,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exams_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exam_stages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_stage_exam_slug` (`exam_id`, `slug`),
  CONSTRAINT `fk_stages_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `name_hi` VARCHAR(160) NULL,
  `slug` VARCHAR(80) NOT NULL,
  `icon` VARCHAR(60) NULL DEFAULT 'book-open',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_subjects_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `topics` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NULL,
  `name` VARCHAR(150) NOT NULL,
  `name_hi` VARCHAR(180) NULL,
  `slug` VARCHAR(100) NOT NULL,
  `level` ENUM('unit', 'topic', 'subtopic') NOT NULL DEFAULT 'topic',
  PRIMARY KEY (`id`),
  KEY `idx_topics_subject` (`subject_id`, `parent_id`),
  CONSTRAINT `fk_topics_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_topics_parent` FOREIGN KEY (`parent_id`) REFERENCES `topics` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. PYQ QUESTION BANK & TEST BUILDER
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `questions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id` INT UNSIGNED NOT NULL,
  `stage_id` INT UNSIGNED NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `topic_id` INT UNSIGNED NULL,
  `exam_year` SMALLINT UNSIGNED NOT NULL,
  `exam_shift` VARCHAR(60) NULL,
  `question_type` ENUM('mcq', 'assertion_reason', 'match_following', 'comprehension') NOT NULL DEFAULT 'mcq',
  `question_en` TEXT NOT NULL,
  `question_hi` TEXT NULL,
  `options_en` JSON NOT NULL,
  `options_hi` JSON NULL,
  `correct_option` CHAR(1) NOT NULL,
  `explanation_en` TEXT NULL,
  `explanation_hi` TEXT NULL,
  `difficulty` ENUM('easy', 'medium', 'hard') NOT NULL DEFAULT 'medium',
  `marks` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
  `negative_marks` DECIMAL(5,2) NOT NULL DEFAULT 0.66,
  `status` ENUM('draft', 'pending_review', 'published', 'rejected') NOT NULL DEFAULT 'draft',
  `created_by` BIGINT UNSIGNED NULL,
  `reviewed_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_q_filter` (`exam_id`, `subject_id`, `exam_year`, `status`),
  KEY `idx_q_topic` (`topic_id`, `difficulty`),
  KEY `idx_q_status` (`status`, `created_at`),
  CONSTRAINT `fk_q_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`),
  CONSTRAINT `fk_q_stage` FOREIGN KEY (`stage_id`) REFERENCES `exam_stages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_q_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `fk_q_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_q_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_q_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `title_hi` VARCHAR(240) NULL,
  `slug` VARCHAR(160) NOT NULL,
  `description` TEXT NULL,
  `test_type` ENUM('year_wise', 'topic_wise', 'mock') NOT NULL DEFAULT 'year_wise',
  `exam_id` INT UNSIGNED NOT NULL,
  `stage_id` INT UNSIGNED NULL,
  `subject_id` INT UNSIGNED NULL,
  `exam_year` SMALLINT UNSIGNED NULL,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 60,
  `total_marks` DECIMAL(7,2) NOT NULL DEFAULT 100.00,
  `negative_marking_ratio` DECIMAL(5,3) NOT NULL DEFAULT 0.333,
  `shuffle_questions` TINYINT(1) NOT NULL DEFAULT 0,
  `shuffle_options` TINYINT(1) NOT NULL DEFAULT 0,
  `access_type` ENUM('free', 'paid') NOT NULL DEFAULT 'free',
  `status` ENUM('draft', 'scheduled', 'published') NOT NULL DEFAULT 'draft',
  `publish_at` TIMESTAMP NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tests_slug` (`slug`),
  KEY `idx_tests_lookup` (`exam_id`, `subject_id`, `status`, `access_type`),
  CONSTRAINT `fk_tests_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`),
  CONSTRAINT `fk_tests_stage` FOREIGN KEY (`stage_id`) REFERENCES `exam_stages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tests_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tests_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `test_questions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `test_id` BIGINT UNSIGNED NOT NULL,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
  `marks_override` DECIMAL(5,2) NULL,
  `negative_marks_override` DECIMAL(5,2) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tq_pair` (`test_id`, `question_id`),
  KEY `idx_tq_order` (`test_id`, `sort_order`),
  CONSTRAINT `fk_tq_test` FOREIGN KEY (`test_id`) REFERENCES `tests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tq_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. STUDENT ATTEMPTS, ANSWERS, BOOKMARKS & DISPUTES
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `test_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `test_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `status` ENUM('in_progress', 'submitted', 'auto_submitted') NOT NULL DEFAULT 'in_progress',
  `language` ENUM('en', 'hi') NOT NULL DEFAULT 'en',
  `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `submitted_at` TIMESTAMP NULL DEFAULT NULL,
  `time_remaining_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `score` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `correct_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `incorrect_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `unattempted_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `accuracy_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `percentile` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `air_rank` INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_user` (`user_id`, `test_id`, `status`),
  KEY `idx_attempts_leaderboard` (`test_id`, `status`, `score`),
  CONSTRAINT `fk_att_test` FOREIGN KEY (`test_id`) REFERENCES `tests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_answers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `attempt_id` BIGINT UNSIGNED NOT NULL,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `selected_option` CHAR(1) NULL,
  `palette_state` ENUM('not_visited', 'not_answered', 'answered', 'marked_review', 'answered_marked') NOT NULL DEFAULT 'not_visited',
  `time_spent_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_correct` TINYINT(1) NULL DEFAULT NULL,
  `marks_awarded` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sa_attempt_q` (`attempt_id`, `question_id`),
  CONSTRAINT `fk_sa_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `test_attempts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sa_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bookmarks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bookmark_uq` (`user_id`, `question_id`),
  CONSTRAINT `fk_bm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bm_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `question_reports` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `attempt_id` BIGINT UNSIGNED NULL,
  `reason` ENUM('wrong_answer_key', 'translation_error', 'typo_formatting', 'out_of_syllabus', 'other') NOT NULL DEFAULT 'wrong_answer_key',
  `details` TEXT NULL,
  `status` ENUM('open', 'under_review', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
  `resolved_by` BIGINT UNSIGNED NULL,
  `resolution_note` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_qr_status` (`status`, `created_at`),
  CONSTRAINT `fk_qr_q` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_qr_u` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_qr_att` FOREIGN KEY (`attempt_id`) REFERENCES `test_attempts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_qr_res` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. TEST SERIES, PYQLAB PASS PLANS & SUBSCRIPTIONS
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `test_series` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(160) NOT NULL,
  `exam_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NULL,
  `description` TEXT NULL,
  `total_tests_count` INT UNSIGNED NOT NULL DEFAULT 10,
  `free_tests_count` INT UNSIGNED NOT NULL DEFAULT 2,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('draft', 'published') NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ts_slug` (`slug`),
  KEY `idx_ts_exam` (`exam_id`, `status`),
  CONSTRAINT `fk_ts_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ts_subj` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sub_course_pricing` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_category` VARCHAR(40) NOT NULL,
  `sub_course_name` VARCHAR(120) NOT NULL,
  `selling_price` DECIMAL(8,2) NOT NULL DEFAULT 499.00,
  `mrp_price` DECIMAL(8,2) NOT NULL DEFAULT 999.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_scp_exam_sub` (`exam_category`, `sub_course_name`),
  KEY `idx_scp_perf` (`exam_category`, `is_active`, `sub_course_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pass_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(60) NOT NULL,
  `duration_days` INT UNSIGNED NOT NULL,
  `price_inr` DECIMAL(8,2) NOT NULL,
  `mrp_inr` DECIMAL(8,2) NOT NULL,
  `badge` VARCHAR(50) NULL,
  `badge_theme` VARCHAR(20) NOT NULL DEFAULT 'amber',
  `exam_scope` VARCHAR(40) NOT NULL DEFAULT 'All Exams Pass',
  `features_json` JSON NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pass_slug` (`slug`),
  KEY `idx_pp_active_sort` (`is_active`, `sort_order`),
  KEY `idx_pp_active_sort_id` (`is_active`, `sort_order`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `coupon_code` VARCHAR(40) NULL,
  `amount_paid` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
  `starts_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sub_user` (`user_id`, `status`),
  CONSTRAINT `fk_sub_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sub_plan` FOREIGN KEY (`plan_id`) REFERENCES `pass_plans` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `discount_type` ENUM('percent', 'flat') NOT NULL DEFAULT 'percent',
  `discount_value` DECIMAL(8,2) NOT NULL DEFAULT 10.00,
  `max_uses` INT UNSIGNED NOT NULL DEFAULT 1000,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATE NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_coupons_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_uid` VARCHAR(40) NOT NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `student_name` VARCHAR(120) NOT NULL,
  `student_email` VARCHAR(160) NOT NULL,
  `student_phone` VARCHAR(20) NULL,
  `item_type` ENUM('pass', 'sub_course') NOT NULL DEFAULT 'sub_course',
  `item_id` VARCHAR(80) NOT NULL,
  `item_title` VARCHAR(200) NOT NULL,
  `coupon_code` VARCHAR(40) NULL,
  `discount_amount` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `amount_inr` DECIMAL(8,2) NOT NULL,
  `payment_method` VARCHAR(40) NULL DEFAULT 'UPI / Razorpay',
  `gateway_txn_id` VARCHAR(100) NULL,
  `status` ENUM('pending', 'success', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_po_uid` (`order_uid`),
  KEY `idx_po_status` (`status`, `created_at`),
  CONSTRAINT `fk_po_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. GALLERY, ACHIEVEMENTS, OUR ACHIEVERS & FAQS
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `gallery_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title_en` VARCHAR(160) NOT NULL,
  `title_hi` VARCHAR(200) NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Events',
  `image_url` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `achievements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `stat_number` VARCHAR(40) NOT NULL,
  `title_en` VARCHAR(140) NOT NULL,
  `title_hi` VARCHAR(180) NULL,
  `description` VARCHAR(255) NULL,
  `icon` VARCHAR(40) NOT NULL DEFAULT 'award',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `achievers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `exam_year` VARCHAR(80) NOT NULL,
  `rank_badge` VARCHAR(60) NOT NULL,
  `optional_subject` VARCHAR(100) NULL,
  `quote_en` TEXT NULL,
  `quote_hi` TEXT NULL,
  `photo_url` VARCHAR(255) NULL,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `faqs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question_en` VARCHAR(255) NOT NULL,
  `question_hi` VARCHAR(300) NULL,
  `answer_en` TEXT NOT NULL,
  `answer_hi` TEXT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_faqs_visible_sort` (`is_visible`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. LANDING PAGE & APP CMS SETTINGS
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `cms_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `setting_value_hi` TEXT NULL,
  `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_by` BIGINT UNSIGNED NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cms_key` (`setting_key`),
  CONSTRAINT `fk_cms_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cms_mentors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_label` VARCHAR(60) NOT NULL,
  `mentor_name` VARCHAR(120) NOT NULL,
  `credentials` VARCHAR(200) NOT NULL DEFAULT '',
  `bio` TEXT NOT NULL,
  `strategy_title` VARCHAR(180) NOT NULL DEFAULT '',
  `strategy_desc` TEXT NOT NULL,
  `initials` VARCHAR(8) NOT NULL DEFAULT 'PM',
  `ribbon_class` VARCHAR(60) NOT NULL DEFAULT 'ribbon-emerald',
  `pill_bg` VARCHAR(80) NOT NULL DEFAULT 'bg-emerald-50 border-emerald-200',
  `prompt_text` VARCHAR(255) NOT NULL DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mentors_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
