-- ============================================================================
-- Migration: 090_add_combined_certification_and_access_control.sql
-- Beschreibung: Dreiwertige CI-Berechtigungssystem-Klassifikation
--               (configuration_items.access_control_status), zweistufige
--               Kombi-Rezertifizierung (Soll-Soll + Soll-Ist) sowie
--               Soll-Nacherfassung & Null-Soll-Dokumentation (F-106)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: configuration_items.access_control_status
-- ----------------------------------------------------------------------------
SET @col_ci_acs_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'access_control_status'
);
SET @sql_ci_acs = IF(
    @col_ci_acs_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `access_control_status` VARCHAR(20) NOT NULL DEFAULT ''unknown'' COMMENT ''unknown | yes | no (F-106)'' AFTER `network_exposure`, ADD INDEX `idx_ci_access_control_status` (`access_control_status`)',
    'SELECT 1'
);
PREPARE stmt_ci_acs FROM @sql_ci_acs;
EXECUTE stmt_ci_acs;
DEALLOCATE PREPARE stmt_ci_acs;

-- Backfill: Bestehende CIs mit IRM-Berechtigungen, Turnus, Kampagnen oder Snapshots -> 'yes'
UPDATE `configuration_items`
SET `access_control_status` = 'yes'
WHERE `access_control_status` = 'unknown'
  AND (
      `id` IN (SELECT DISTINCT `ci_id` FROM `irm_entitlements`)
      OR `id` IN (SELECT DISTINCT `ci_id` FROM `irm_certification_schedules` WHERE `interval_type` <> 'none')
      OR `id` IN (SELECT DISTINCT `ci_id` FROM `irm_certification_campaigns`)
      OR `id` IN (SELECT DISTINCT `ci_id` FROM `irm_target_system_snapshots`)
  );

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: irm_certification_campaigns (Kombi-Typ, Phasen & Null-Soll)
-- ----------------------------------------------------------------------------
ALTER TABLE `irm_certification_campaigns`
    MODIFY COLUMN `campaign_type` VARCHAR(30) NOT NULL DEFAULT 'soll_soll';

SET @col_camp_phase_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'current_phase'
);
SET @sql_camp_phase = IF(
    @col_camp_phase_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `current_phase` VARCHAR(20) NOT NULL DEFAULT ''soll_soll'' COMMENT ''soll_soll | soll_ist (F-106)'' AFTER `campaign_type`',
    'SELECT 1'
);
PREPARE stmt_camp_phase FROM @sql_camp_phase;
EXECUTE stmt_camp_phase;
DEALLOCATE PREPARE stmt_camp_phase;

SET @col_camp_p1_at_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'phase1_completed_at'
);
SET @sql_camp_p1_at = IF(
    @col_camp_p1_at_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `phase1_completed_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''UTC-Abschlusszeitpunkt Phase 1 Soll-Soll (F-106)'' AFTER `current_phase`',
    'SELECT 1'
);
PREPARE stmt_camp_p1_at FROM @sql_camp_p1_at;
EXECUTE stmt_camp_p1_at;
DEALLOCATE PREPARE stmt_camp_p1_at;

SET @col_camp_p1_by_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'phase1_completed_by'
);
SET @sql_camp_p1_by = IF(
    @col_camp_p1_by_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `phase1_completed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `phase1_completed_at`, ADD CONSTRAINT `fk_camp_phase1_by` FOREIGN KEY (`phase1_completed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_camp_p1_by FROM @sql_camp_p1_by;
EXECUTE stmt_camp_p1_by;
DEALLOCATE PREPARE stmt_camp_p1_by;

SET @col_camp_zero_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_campaigns'
      AND column_name = 'zero_soll_justification'
);
SET @sql_camp_zero = IF(
    @col_camp_zero_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` ADD COLUMN `zero_soll_justification` TEXT NULL COMMENT ''Begründung für bestätigtes Null-Soll in Phase 1 (F-106)'' AFTER `phase1_completed_by`',
    'SELECT 1'
);
PREPARE stmt_camp_zero FROM @sql_camp_zero;
EXECUTE stmt_camp_zero;
DEALLOCATE PREPARE stmt_camp_zero;

UPDATE `irm_certification_campaigns`
SET `current_phase` = 'soll_ist'
WHERE `campaign_type` = 'soll_ist' AND `current_phase` = 'soll_soll';

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: irm_certification_items (Phase, Auto-Übernahme, Nacherfassung)
-- ----------------------------------------------------------------------------
SET @col_item_phase_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_items'
      AND column_name = 'review_phase'
);
SET @sql_item_phase = IF(
    @col_item_phase_exists = 0,
    'ALTER TABLE `irm_certification_items` ADD COLUMN `review_phase` VARCHAR(20) NOT NULL DEFAULT ''soll_soll'' COMMENT ''soll_soll | soll_ist (F-106)'' AFTER `campaign_id`, ADD INDEX `idx_cert_items_camp_phase` (`campaign_id`, `review_phase`)',
    'SELECT 1'
);
PREPARE stmt_item_phase FROM @sql_item_phase;
EXECUTE stmt_item_phase;
DEALLOCATE PREPARE stmt_item_phase;

SET @col_item_auto_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_items'
      AND column_name = 'is_auto_resolved'
);
SET @sql_item_auto = IF(
    @col_item_auto_exists = 0,
    'ALTER TABLE `irm_certification_items` ADD COLUMN `is_auto_resolved` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Automatisch aus Phase 1 in Phase 2 übernommen (F-106)'' AFTER `is_override`',
    'SELECT 1'
);
PREPARE stmt_item_auto FROM @sql_item_auto;
EXECUTE stmt_item_auto;
DEALLOCATE PREPARE stmt_item_auto;

SET @col_item_cap_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_certification_items'
      AND column_name = 'is_captured_in_review'
);
SET @sql_item_cap = IF(
    @col_item_cap_exists = 0,
    'ALTER TABLE `irm_certification_items` ADD COLUMN `is_captured_in_review` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Fehlende Soll-Berechtigung im Soll-Soll-Review nacherfasst (F-106)'' AFTER `is_auto_resolved`',
    'SELECT 1'
);
PREPARE stmt_item_cap FROM @sql_item_cap;
EXECUTE stmt_item_cap;
DEALLOCATE PREPARE stmt_item_cap;

UPDATE `irm_certification_items`
SET `review_phase` = 'soll_ist'
WHERE `review_phase` = 'soll_soll'
  AND `campaign_id` IN (
      SELECT `id` FROM `irm_certification_campaigns` WHERE `campaign_type` = 'soll_ist'
  );
