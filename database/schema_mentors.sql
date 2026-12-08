-- PYQLAB Mentor Guidance System Schema (MySQL 8 / MariaDB)

CREATE TABLE IF NOT EXISTS `mentors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `full_name` VARCHAR(140) NOT NULL,
  `title_bio` VARCHAR(255) NOT NULL,
  `exams_csv` VARCHAR(160) NOT NULL DEFAULT 'UPSC',
  `subjects_csv` VARCHAR(255) NOT NULL DEFAULT 'Prelims Strategy,Answer Writing',
  `experience_years` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `rating` DECIMAL(3,2) NOT NULL DEFAULT 4.90,
  `sessions_completed` INT UNSIGNED NOT NULL DEFAULT 0,
  `slot_status` ENUM('Available', 'Limited Slots', 'Busy') NOT NULL DEFAULT 'Available',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mentors_active` (`is_active`, `slot_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mentorship_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` BIGINT UNSIGNED NOT NULL,
  `mentor_id` BIGINT UNSIGNED NOT NULL,
  `target_exam` VARCHAR(40) NOT NULL DEFAULT 'UPSC',
  `session_type` VARCHAR(80) NOT NULL DEFAULT '1-on-1 Call/Video',
  `preferred_slot` VARCHAR(120) NOT NULL,
  `attempt_id` BIGINT UNSIGNED NULL,
  `topic_summary` TEXT NOT NULL,
  `status` ENUM('Pending Approval', 'Scheduled', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending Approval',
  `mentor_notes` TEXT NULL,
  `meeting_link` VARCHAR(255) NULL,
  `student_rating` TINYINT UNSIGNED NULL,
  `student_feedback` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mr_student` (`student_id`, `status`),
  KEY `idx_mr_mentor` (`mentor_id`, `status`),
  CONSTRAINT `fk_mr_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mr_mentor` FOREIGN KEY (`mentor_id`) REFERENCES `mentors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mentorship_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` BIGINT UNSIGNED NOT NULL,
  `sender_user_id` BIGINT UNSIGNED NOT NULL,
  `sender_role` ENUM('STUDENT', 'MENTOR', 'ADMIN') NOT NULL DEFAULT 'STUDENT',
  `message_text` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mm_request` (`request_id`, `id`),
  CONSTRAINT `fk_mm_request` FOREIGN KEY (`request_id`) REFERENCES `mentorship_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed initial mentors if table is empty
INSERT INTO `mentors` (`full_name`, `title_bio`, `exams_csv`, `subjects_csv`, `experience_years`, `rating`, `sessions_completed`, `slot_status`, `is_active`)
SELECT * FROM (
  SELECT 'Dr. Raghavendra Kulkarni' AS full_name, '3x UPSC Interview • History & Polity PYQ Strategist' AS title_bio, 'UPSC,UPPSC' AS exams_csv, 'Prelims Strategy,Answer Writing,Optional/Humanities' AS subjects_csv, 7 AS experience_years, 4.95 AS rating, 420 AS sessions_completed, 'Available' AS slot_status, 1 AS is_active
  UNION ALL
  SELECT 'Anjali Srivastava', 'UPPSC Top Ranker • GS1 & RO/ARO Fact-Check Specialist', 'UPPSC,UPSC', 'Prelims Strategy,Answer Writing,Interview/DAF', 5, 4.90, 310, 'Available', 1
  UNION ALL
  SELECT 'Vivek Kumar Jha', 'BPSC Selected • GS & Bihar Special Trend Analyst', 'BPSC,UPPSC', 'Prelims Strategy,Optional/Humanities', 6, 4.88, 265, 'Limited Slots', 1
  UNION ALL
  SELECT 'Prof. Nandini Chatterjee', 'UGC NET JRF (99.8%ile) • Humanities & Paper 1 Mentor', 'UGC NET', 'Optional/Humanities,Prelims Strategy', 8, 4.97, 540, 'Available', 1
) AS seed_data
WHERE NOT EXISTS (SELECT 1 FROM `mentors` LIMIT 1);
