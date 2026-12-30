-- Migration: Idempotent support for question_image, option_a..d_image, and has_image_options
-- Safe to run repeatedly on both MySQL (5.7+/8.0+) and MariaDB (10.x+) for localhost -> live sync.

DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_question_option_images`;

DELIMITER $$
CREATE PROCEDURE `sp_pyqlab_migrate_question_option_images`()
BEGIN
    DECLARE db_name VARCHAR(128);
    SET db_name = DATABASE();

    -- 1. question_image (relative path or URL, e.g. uploads/questions/...)
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'question_image'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `question_image` VARCHAR(500) NULL DEFAULT NULL AFTER `image_alt`;
    END IF;

    -- 2. option_a_image
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'option_a_image'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `option_a_image` VARCHAR(500) NULL DEFAULT NULL AFTER `question_image`;
    END IF;

    -- 3. option_b_image
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'option_b_image'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `option_b_image` VARCHAR(500) NULL DEFAULT NULL AFTER `option_a_image`;
    END IF;

    -- 4. option_c_image
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'option_c_image'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `option_c_image` VARCHAR(500) NULL DEFAULT NULL AFTER `option_b_image`;
    END IF;

    -- 5. option_d_image
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'option_d_image'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `option_d_image` VARCHAR(500) NULL DEFAULT NULL AFTER `option_c_image`;
    END IF;

    -- 6. has_image_options (1 = options are image-based, 0 = text or mixed)
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'has_image_options'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `has_image_options` TINYINT(1) NOT NULL DEFAULT 0 AFTER `option_d_image`;
    END IF;

    -- Backfill question_image from legacy image_path where question_image is empty
    IF EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'image_path'
    ) THEN
        UPDATE `pyq_questions`
        SET `question_image` = `image_path`
        WHERE (`question_image` IS NULL OR `question_image` = '')
          AND `image_path` IS NOT NULL
          AND `image_path` <> '';
    END IF;
END$$
DELIMITER ;

CALL `sp_pyqlab_migrate_question_option_images`();
DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_question_option_images`;
