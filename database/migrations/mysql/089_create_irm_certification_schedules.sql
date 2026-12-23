-- ============================================================================
-- Migration: 089_create_irm_certification_schedules.sql
-- Beschreibung: Rezertifizierungs-Turnus an Anwendungen / CIs
--               (irm_certification_schedules) sowie Herkunftskennzeichnung,
--               Planungs-Stichtag und Abschlusszeitstempel an Kampagnen (F-105)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: irm_certification_campaigns (Herkunft, Stichtag, Abschluss)
-- ----------------------------------------------------------------------------
SET @col_camp_trigger_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'trigger_source'
);
SET @sql_camp_trigger = IF(
    @col_camp_trigger_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `trigger_source` VARCHAR(20) NOT NULL DEFAULT ''manual'' COMMENT ''manual | scheduled (F-105)'' AFTER `target_snapshot_id`',
    'SELECT 1'
);
PREPARE stmt_camp_trigger FROM @sql_camp_trigger;
EXECUTE stmt_camp_trigger;
DEALLOCATE PREPARE stmt_camp_trigger;

SET @col_camp_due_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'scheduled_due_date'
);
SET @sql_camp_due = IF(
    @col_camp_due_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `scheduled_due_date` DATE NULL DEFAULT NULL COMMENT ''Erfüllter Planungs-Stichtag aus dem CI-Turnus (F-105)'' AFTER `trigger_source`',
    'SELECT 1'
);
PREPARE stmt_camp_due FROM @sql_camp_due;
EXECUTE stmt_camp_due;
DEALLOCATE PREPARE stmt_camp_due;

SET @col_camp_completed_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'completed_at'
);
SET @sql_camp_completed = IF(
    @col_camp_completed_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `completed_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''UTC-Abschlusszeitpunkt der Kampagne (F-105)'' AFTER `scheduled_due_date`',
    'SELECT 1'
);
PREPARE stmt_camp_completed FROM @sql_camp_completed;
EXECUTE stmt_camp_completed;
DEALLOCATE PREPARE stmt_camp_completed;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: irm_certification_schedules (1:1 Rezertifizierungs-Turnus je CI)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_certification_schedules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `interval_type` VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT 'none | quarterly | semi_annual | annual',
    `campaign_type` VARCHAR(20) NOT NULL DEFAULT 'soll_soll' COMMENT 'soll_soll | soll_ist',
    `next_due_date` DATE NULL DEFAULT NULL COMMENT 'Festes Stichtags-/Ankerdatum der nächsten Fälligkeit',
    `default_reviewer_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Optionaler Standard-Rezertifizierer (sonst Stellen-Fallback)',
    `deadline_days_override` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Optionale Bearbeitungsfrist in Tagen je CI',
    `auto_start_on_fresh_snapshot` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Bei Soll-Ist automatisch starten, wenn frischer Snapshot vorliegt',
    `last_completed_at` TIMESTAMP NULL DEFAULT NULL,
    `last_completed_campaign_id` INT UNSIGNED NULL DEFAULT NULL,
    `last_blocker_code` VARCHAR(60) NULL DEFAULT NULL,
    `last_blocker_message` TEXT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_irm_cert_sched_ci` (`ci_id`),
    INDEX `idx_irm_cert_sched_due` (`interval_type`, `next_due_date`),
    CONSTRAINT `fk_irm_cert_sched_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_irm_cert_sched_reviewer` FOREIGN KEY (`default_reviewer_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_irm_cert_sched_campaign` FOREIGN KEY (`last_completed_campaign_id`) REFERENCES `irm_certification_campaigns`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_irm_cert_sched_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
