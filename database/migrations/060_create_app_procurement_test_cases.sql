-- ============================================================================
-- Migration: 060_create_app_procurement_test_cases.sql
-- Feature: F-047 - Anwendungsbeschaffung Test- & Qualitätssicherungs-Dokumentation
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für einzelne dokumentierte Testfälle / Testzeilen
CREATE TABLE IF NOT EXISTS `app_procurement_test_cases` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `test_case_title` VARCHAR(255) NOT NULL COMMENT 'Funktionsbezeichnung / Testfall',
    `expected_behavior` TEXT NULL COMMENT 'Erwartetes Verhalten',
    `test_status` VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT 'pending, passed, passed_with_conditions, failed',
    `actual_result` TEXT NULL COMMENT 'Festgestelltes Ergebnis / Bemerkung',
    `executed_by_user_id` INT UNSIGNED NULL COMMENT 'Benutzer, der den Test durchgeführt / protokolliert hat',
    `executed_at` DATETIME(3) NULL,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_tc_proc` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_tc_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_tc_exec` FOREIGN KEY (`executed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_tc_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_proc_tc_gate_status` (`gate_instance_id`, `test_status`),
    INDEX `idx_proc_tc_proc` (`procurement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Zuordnung von Screenshot-Anhängen zu konkreten Testfällen
SET @col_tc_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_attachments' AND column_name = 'test_case_id'
);
SET @sql_add_tc = IF(
    @col_tc_exists = 0,
    'ALTER TABLE `app_procurement_attachments` ADD COLUMN `test_case_id` INT UNSIGNED NULL AFTER `gate_instance_id`, ADD CONSTRAINT `fk_proc_att_tc` FOREIGN KEY (`test_case_id`) REFERENCES `app_procurement_test_cases` (`id`) ON DELETE CASCADE',
    'SELECT 1'
);
PREPARE stmt_add_tc FROM @sql_add_tc;
EXECUTE stmt_add_tc;
DEALLOCATE PREPARE stmt_add_tc;

SET FOREIGN_KEY_CHECKS = 1;
