-- ============================================================================
-- Migration: 064_add_procurement_slas_and_reporting.sql
-- Feature: F-053 - Procurement-SLAs, Stakeholder-Zeittracking & Reporting
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. app_procurement_blueprints: SLA-Ziel und Eskalationskonfiguration
-- ----------------------------------------------------------------------------
SET @col_bp_sla_target = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'target_completion_days'
);
SET @sql_bp_sla_target = IF(
    @col_bp_sla_target = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `target_completion_days` INT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_bp_sla_target FROM @sql_bp_sla_target;
EXECUTE stmt_bp_sla_target;
DEALLOCATE PREPARE stmt_bp_sla_target;

SET @col_bp_sla_prof = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'sla_profile_id'
);
SET @sql_bp_sla_prof = IF(
    @col_bp_sla_prof = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `sla_profile_id` INT UNSIGNED NULL DEFAULT NULL',
    'ALTER TABLE `app_procurement_blueprints` MODIFY COLUMN `sla_profile_id` INT UNSIGNED NULL DEFAULT NULL'
);
PREPARE stmt_bp_sla_prof FROM @sql_bp_sla_prof;
EXECUTE stmt_bp_sla_prof;
DEALLOCATE PREPARE stmt_bp_sla_prof;

SET @fk_bp_sla_prof = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND constraint_name = 'fk_proc_bp_sla_profile'
);
SET @sql_fk_bp_sla_prof = IF(
    @fk_bp_sla_prof = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD CONSTRAINT `fk_proc_bp_sla_profile` FOREIGN KEY (`sla_profile_id`) REFERENCES `sla_profiles`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk_bp_sla_prof FROM @sql_fk_bp_sla_prof;
EXECUTE stmt_fk_bp_sla_prof;
DEALLOCATE PREPARE stmt_fk_bp_sla_prof;

SET @col_bp_esc_conf = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'escalation_config'
);
SET @sql_bp_esc_conf = IF(
    @col_bp_esc_conf = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `escalation_config` LONGTEXT NULL COMMENT \'JSON-Array mehrstufiger Eskalationsregeln\'',
    'SELECT 1'
);
PREPARE stmt_bp_esc_conf FROM @sql_bp_esc_conf;
EXECUTE stmt_bp_esc_conf;
DEALLOCATE PREPARE stmt_bp_esc_conf;

-- ----------------------------------------------------------------------------
-- 2. app_procurement_requests: Erweiterung um SLA-Fristen, Liegezeiten & Eskalation
-- ----------------------------------------------------------------------------
SET @col_req_sla_target_days = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'sla_target_days'
);
SET @sql_req_sla_target_days = IF(
    @col_req_sla_target_days = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_target_days` INT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_req_sla_target_days FROM @sql_req_sla_target_days;
EXECUTE stmt_req_sla_target_days;
DEALLOCATE PREPARE stmt_req_sla_target_days;

SET @col_req_sla_due = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'sla_due_at'
);
SET @sql_req_sla_due = IF(
    @col_req_sla_due = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_due_at` DATETIME NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_req_sla_due FROM @sql_req_sla_due;
EXECUTE stmt_req_sla_due;
DEALLOCATE PREPARE stmt_req_sla_due;

SET @col_req_app_wait = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'total_applicant_wait_minutes'
);
SET @sql_req_app_wait = IF(
    @col_req_app_wait = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `total_applicant_wait_minutes` INT UNSIGNED NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt_req_app_wait FROM @sql_req_app_wait;
EXECUTE stmt_req_app_wait;
DEALLOCATE PREPARE stmt_req_app_wait;

SET @col_req_sla_esc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'sla_escalation_level'
);
SET @sql_req_sla_esc = IF(
    @col_req_sla_esc = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_escalation_level` INT NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt_req_sla_esc FROM @sql_req_sla_esc;
EXECUTE stmt_req_sla_esc;
DEALLOCATE PREPARE stmt_req_sla_esc;

SET @col_req_last_sla_esc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'last_sla_escalated_at'
);
SET @sql_req_last_sla_esc = IF(
    @col_req_last_sla_esc = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `last_sla_escalated_at` DATETIME NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_req_last_sla_esc FROM @sql_req_last_sla_esc;
EXECUTE stmt_req_last_sla_esc;
DEALLOCATE PREPARE stmt_req_last_sla_esc;

-- ----------------------------------------------------------------------------
-- 3. app_procurement_gate_instances: Ziellaufzeit in Tagen, Netto-Minuten & Eskalation
-- ----------------------------------------------------------------------------
SET @col_gate_target_days = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'target_duration_days'
);
SET @sql_gate_target_days = IF(
    @col_gate_target_days = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `target_duration_days` INT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_gate_target_days FROM @sql_gate_target_days;
EXECUTE stmt_gate_target_days;
DEALLOCATE PREPARE stmt_gate_target_days;

SET @col_gate_net_proc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'net_processing_minutes'
);
SET @sql_gate_net_proc = IF(
    @col_gate_net_proc = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `net_processing_minutes` INT UNSIGNED NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt_gate_net_proc FROM @sql_gate_net_proc;
EXECUTE stmt_gate_net_proc;
DEALLOCATE PREPARE stmt_gate_net_proc;

SET @col_gate_esc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'escalation_level'
);
SET @sql_gate_esc = IF(
    @col_gate_esc = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `escalation_level` INT NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt_gate_esc FROM @sql_gate_esc;
EXECUTE stmt_gate_esc;
DEALLOCATE PREPARE stmt_gate_esc;

SET @col_gate_last_esc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'last_escalated_at'
);
SET @sql_gate_last_esc = IF(
    @col_gate_last_esc = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `last_escalated_at` DATETIME NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_gate_last_esc FROM @sql_gate_last_esc;
EXECUTE stmt_gate_last_esc;
DEALLOCATE PREPARE stmt_gate_last_esc;

-- ----------------------------------------------------------------------------
-- 4. app_procurement_sla_pauses: Stopwatch-Pauseintervalle je Gate / Antrag
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_sla_pauses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NULL,
    `pause_reason` VARCHAR(50) NOT NULL COMMENT 'clarification, applicant_task, maintenance',
    `clarification_id` INT UNSIGNED NULL,
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME NULL,
    `net_paused_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_proc_sla_pause` (`procurement_id`, `gate_instance_id`),
    CONSTRAINT `fk_proc_pause_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_pause_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. RBAC Permission procurement.reporting
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('procurement.reporting', 'app_procurement', 'Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead') AND p.`slug` = 'procurement.reporting';

SET FOREIGN_KEY_CHECKS = 1;
