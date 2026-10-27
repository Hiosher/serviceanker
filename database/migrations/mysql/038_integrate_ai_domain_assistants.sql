-- ============================================================================
-- Migration: 038_integrate_ai_domain_assistants.sql (MySQL)
-- Feature: F-028 - Einbindung der aufgabenspezifischen KI-Module in die ITSM-Fachbereiche
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Governance auf Service-Center-Ebene (Leitplanke 6)
SET @col_sc_ai_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'service_centers' AND column_name = 'ai_enabled'
);
SET @sql_col_sc_ai = IF(
    @col_sc_ai_exists = 0,
    'ALTER TABLE `service_centers` ADD COLUMN `ai_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 = KI-Assistenten aktiv, 0 = gesperrt\' AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_col_sc_ai FROM @sql_col_sc_ai;
EXECUTE stmt_col_sc_ai;
DEALLOCATE PREPARE stmt_col_sc_ai;

-- 2. Caching für Ticket-Zusammenfassungen (Leitplanke 3 & Performance)
SET @col_t_summary_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'ai_summary'
);
SET @sql_col_t_summary = IF(
    @col_t_summary_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `ai_summary` TEXT NULL COMMENT \'Gecachte KI-Zusammenfassung\' AFTER `resolution_summary`, ADD COLUMN `ai_summary_generated_at` TIMESTAMP NULL DEFAULT NULL COMMENT \'Zeitstempel der Zusammenfassung\' AFTER `ai_summary`',
    'SELECT 1'
);
PREPARE stmt_col_t_summary FROM @sql_col_t_summary;
EXECUTE stmt_col_t_summary;
DEALLOCATE PREPARE stmt_col_t_summary;

SET FOREIGN_KEY_CHECKS = 1;
