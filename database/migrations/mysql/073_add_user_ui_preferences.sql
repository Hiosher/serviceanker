-- ============================================================================
-- Migration 073: Persönliche UI-Präferenzen pro Benutzerkonto (F-076)
-- Ziel-DBMS: MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci, UTC)
-- ============================================================================

SET @col_user_ui_prefs = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'ui_preferences'
);
SET @sql_user_ui_prefs = IF(
    @col_user_ui_prefs = 0,
    'ALTER TABLE `users` ADD COLUMN `ui_preferences` TEXT NULL DEFAULT NULL COMMENT ''JSON-kodierte persönliche UI-Präferenzen (z.B. Tabellen-Spalten & Reihenfolge)'' AFTER `locale`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_user_ui_prefs; EXECUTE stmt; DEALLOCATE PREPARE stmt;
