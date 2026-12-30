-- Migration: Idempotent support for separate Hindi question diagram (image_hi)
-- Keeps existing image_path / question_image as the English image.

DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_question_image_hi`;

DELIMITER $$
CREATE PROCEDURE `sp_pyqlab_migrate_question_image_hi`()
BEGIN
    DECLARE db_name VARCHAR(128);
    SET db_name = DATABASE();

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'pyq_questions' AND COLUMN_NAME = 'image_hi'
    ) THEN
        ALTER TABLE `pyq_questions`
            ADD COLUMN `image_hi` VARCHAR(500) NULL DEFAULT NULL AFTER `image_path`;
    END IF;
END$$
DELIMITER ;

CALL `sp_pyqlab_migrate_question_image_hi`();
DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_question_image_hi`;
