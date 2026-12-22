-- Migration: SEO Manager & SMO (Social Media Optimization) Manager
-- Tables: seo_settings, smo_settings + RBAC permissions (manage_seo, manage_smo)

CREATE TABLE IF NOT EXISTS `seo_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` ENUM('global','page','exam','sub_exam','paper') NOT NULL DEFAULT 'global',
  `entity_id` VARCHAR(80) NOT NULL DEFAULT '',
  `meta_title` VARCHAR(160) NULL DEFAULT NULL,
  `meta_description` VARCHAR(320) NULL DEFAULT NULL,
  `meta_keywords` VARCHAR(500) NULL DEFAULT NULL,
  `canonical_url` VARCHAR(500) NULL DEFAULT NULL,
  `robots_directive` VARCHAR(60) NOT NULL DEFAULT 'index,follow',
  `schema_json` MEDIUMTEXT NULL DEFAULT NULL,
  `ga4_id` VARCHAR(64) NULL DEFAULT NULL,
  `gsc_verification` VARCHAR(255) NULL DEFAULT NULL,
  `meta_pixel_id` VARCHAR(64) NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_seo_entity` (`entity_type`, `entity_id`),
  KEY `idx_seo_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `smo_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` ENUM('global','page','exam','sub_exam','paper') NOT NULL DEFAULT 'global',
  `entity_id` VARCHAR(80) NOT NULL DEFAULT '',
  `og_title` VARCHAR(160) NULL DEFAULT NULL,
  `og_description` VARCHAR(320) NULL DEFAULT NULL,
  `og_image` VARCHAR(500) NULL DEFAULT NULL,
  `og_type` VARCHAR(40) NOT NULL DEFAULT 'website',
  `twitter_card` VARCHAR(40) NOT NULL DEFAULT 'summary_large_image',
  `twitter_title` VARCHAR(160) NULL DEFAULT NULL,
  `twitter_description` VARCHAR(320) NULL DEFAULT NULL,
  `twitter_image` VARCHAR(500) NULL DEFAULT NULL,
  `twitter_site` VARCHAR(80) NULL DEFAULT NULL,
  `social_youtube` VARCHAR(255) NULL DEFAULT NULL,
  `social_telegram` VARCHAR(255) NULL DEFAULT NULL,
  `social_instagram` VARCHAR(255) NULL DEFAULT NULL,
  `social_twitter` VARCHAR(255) NULL DEFAULT NULL,
  `social_linkedin` VARCHAR(255) NULL DEFAULT NULL,
  `social_facebook` VARCHAR(255) NULL DEFAULT NULL,
  `social_whatsapp` VARCHAR(255) NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_smo_entity` (`entity_type`, `entity_id`),
  KEY `idx_smo_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `permissions` (`module`, `action`, `slug`, `description`) VALUES
  ('seo', 'edit', 'manage_seo', 'Manage SEO metadata, Sitemap, and Robots.txt'),
  ('smo', 'edit', 'manage_smo', 'Manage SMO Open Graph, Twitter Cards, and Social Profiles');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.slug IN ('manage_seo', 'manage_smo')
WHERE r.slug IN ('super_admin', 'admin');

INSERT IGNORE INTO `seo_settings` (`entity_type`, `entity_id`, `meta_title`, `meta_description`, `meta_keywords`, `robots_directive`) VALUES
  ('global', '', 'PYQLAB — Bilingual UPSC, State PCS, UP Police & UGC NET PYQ Practice', 'Practice authentic bilingual Previous Year Questions (PYQs) with real CBT mock tests, All-India Rank analytics, and 1:1 mentor guidance on PYQLAB.', 'PYQLAB, UPSC PYQ, UPPSC PYQ, BPSC PYQ, MPPSC PYQ, UP Police PYQ, UGC NET PYQ, CBT Mock Test', 'index,follow');

INSERT IGNORE INTO `smo_settings` (`entity_type`, `entity_id`, `og_title`, `og_description`, `og_type`, `twitter_card`) VALUES
  ('global', '', 'PYQLAB — Bilingual PYQ Practice & Real CBT Mock Tests', 'Decode UPSC, State PCS, UP Police & UGC NET Previous Year Questions with instant bilingual EN/HI mode and AIR analytics.', 'website', 'summary_large_image');
