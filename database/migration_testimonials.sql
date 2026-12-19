-- Migration: Create testimonials table + seed sample records + CMS visibility flag
CREATE TABLE IF NOT EXISTS testimonials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  category ENUM('student', 'officer') NOT NULL DEFAULT 'student',
  designation_or_exam VARCHAR(150) NOT NULL,
  photo VARCHAR(255) NULL DEFAULT NULL,
  quote TEXT NOT NULL,
  rating TINYINT NOT NULL DEFAULT 5,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  display_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_testimonials_active_order (is_active, display_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO cms_settings (setting_key, setting_value)
VALUES ('show_testimonials_section', '1');

INSERT INTO testimonials (name, category, designation_or_exam, quote, rating, is_active, display_order)
SELECT * FROM (
  SELECT 'Aarav Verma' AS name, 'officer' AS category, 'IAS, AIR 42 (UPSC CSE)' AS designation_or_exam,
         'Solving 16 years of authentic UPSC Prelims PYQs in the timed bilingual simulator helped me spot recurring elimination patterns and clear Prelims with a comfortable margin.' AS quote,
         5 AS rating, 1 AS is_active, 1 AS display_order
  UNION ALL
  SELECT 'Priya Deshmukh', 'officer', 'IPS, AIR 118 (UPSC CSE)',
         'The instant negative-marking analytics and Most Wrong Questions tracker turned my weak Polity and Environment topics into scoring areas before the final exam.',
         5, 1, 2
  UNION ALL
  SELECT 'Rohan Singhania', 'officer', 'CAPF Assistant Commandant',
         'Having bilingual EN/हिंदी papers side-by-side with concise official explanations saved me months of scattered searching.',
         5, 1, 3
  UNION ALL
  SELECT 'Ananya Sharma', 'student', 'UPSC CSE & CSAT Aspirant',
         'The exam-first test series layout and per-paper solutions make daily revision super structured. My accuracy jumped from 58% to 79% in six weeks.',
         5, 1, 4
  UNION ALL
  SELECT 'Vikramaditya Patel', 'student', 'UPPSC PCS Aspirant',
         'Real exam timer, question palette, and bookmarking tough statement questions for weekend revision is exactly what serious aspirants need.',
         5, 1, 5
  UNION ALL
  SELECT 'Sneha Kulkarni', 'student', 'UPSC CSE Prelims Aspirant',
         'Attempting the 1st free paper convinced me immediately—no clutter, fast interface, and rock-solid Hindi & English translations.',
         5, 1, 6
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM testimonials LIMIT 1);
