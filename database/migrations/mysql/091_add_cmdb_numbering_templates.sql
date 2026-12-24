-- ============================================================================
-- Migration: 091_add_cmdb_numbering_templates.sql
-- Beschreibung: Konfigurierbare CMDB-Nummernkreise (CI-Nummer & Inventarnummer)
--               in Typ-Vorlagen inkl. persistenter Sequenz-Tabelle (F-107)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: cmdb_type_templates um Nummernkreis-Vorgaben
-- ----------------------------------------------------------------------------
SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'ci_number_pattern'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `ci_number_pattern` VARCHAR(80) NULL DEFAULT NULL COMMENT ''Nummernschema für CI-Nummer, z. B. CI-SRV-{JJ}#### (F-107)'' AFTER `schema_definition`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'ci_number_reset_period'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `ci_number_reset_period` VARCHAR(20) NOT NULL DEFAULT ''yearly'' COMMENT ''never | yearly | monthly (F-107)'' AFTER `ci_number_pattern`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'ci_number_allow_manual'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `ci_number_allow_manual` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''Manuelle Überschreibung bei Neuanlage erlaubt (F-107)'' AFTER `ci_number_reset_period`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'asset_tag_pattern'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `asset_tag_pattern` VARCHAR(80) NULL DEFAULT NULL COMMENT ''Optionales Nummernschema für Inventarnummer (asset_tag, F-107)'' AFTER `ci_number_allow_manual`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'asset_tag_reset_period'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `asset_tag_reset_period` VARCHAR(20) NOT NULL DEFAULT ''never'' COMMENT ''never | yearly | monthly (F-107)'' AFTER `asset_tag_pattern`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'asset_tag_counter_scope'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `asset_tag_counter_scope` VARCHAR(20) NOT NULL DEFAULT ''per_type'' COMMENT ''per_type | shared (F-107)'' AFTER `asset_tag_reset_period`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'asset_tag_allow_manual'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `asset_tag_allow_manual` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''Manuelle Überschreibung bei Neuanlage erlaubt (F-107)'' AFTER `asset_tag_counter_scope`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'asset_tag_auto_channels'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `asset_tag_auto_channels` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Inventarnummer auch auf automatischen Anlagewegen vergeben (F-107)'' AFTER `asset_tag_allow_manual`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 2. Neue Tabelle: cmdb_number_sequences (persistente atomare Zählerstände)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cmdb_number_sequences` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `field_type` VARCHAR(20) NOT NULL COMMENT 'ci_number | asset_tag',
    `scope_key` VARCHAR(40) NOT NULL COMMENT 'CiType-Wert oder _shared für gemeinsamen Inventar-Zählerkreis',
    `period_key` VARCHAR(16) NOT NULL COMMENT 'all | YYYY | YYYY-MM',
    `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_cmdb_num_seq_scope` (`field_type`, `scope_key`, `period_key`),
    INDEX `idx_cmdb_num_seq_field_scope` (`field_type`, `scope_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Standard-Vorlagen für CI-Nummern der 6 CI-Typen vorbelegen (Inventarnummer Opt-in)
-- ----------------------------------------------------------------------------
UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-SRV-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'server' AND `ci_number_pattern` IS NULL;

UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-WS-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'workstation' AND `ci_number_pattern` IS NULL;

UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-NET-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'network' AND `ci_number_pattern` IS NULL;

UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-SW-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'software' AND `ci_number_pattern` IS NULL;

UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-CLD-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'cloud_service' AND `ci_number_pattern` IS NULL;

UPDATE `cmdb_type_templates`
SET `ci_number_pattern` = 'CI-DB-{JJ}####', `ci_number_reset_period` = 'yearly'
WHERE `ci_type` = 'database' AND `ci_number_pattern` IS NULL;
