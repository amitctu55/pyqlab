-- Migration: Idempotent support for persisting Smart Re-Attempt Mode on test_attempts
-- Safe to run repeatedly on both MySQL (5.7+/8.0+) and MariaDB (10.x+) for localhost -> live sync.

DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_reattempt_mode`;

DELIMITER $$
CREATE PROCEDURE `sp_pyqlab_migrate_reattempt_mode`()
BEGIN
    DECLARE db_name VARCHAR(128);
    SET db_name = DATABASE();

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = db_name AND TABLE_NAME = 'test_attempts' AND COLUMN_NAME = 'reattempt_mode'
    ) THEN
        ALTER TABLE `test_attempts`
            ADD COLUMN `reattempt_mode` TINYINT(1) NOT NULL DEFAULT 0 AFTER `pause_count`;
    END IF;
END$$
DELIMITER ;

CALL `sp_pyqlab_migrate_reattempt_mode`();
DROP PROCEDURE IF EXISTS `sp_pyqlab_migrate_reattempt_mode`;
