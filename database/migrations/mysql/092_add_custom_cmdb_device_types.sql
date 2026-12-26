-- ============================================================================
-- Migration: 092_add_custom_cmdb_device_types.sql
-- Beschreibung: Benutzerdefinierte CMDB-Gerätetypen (Anzeigename, Symbol,
--               Systemtyp-Kennzeichnung) in cmdb_type_templates (F-109)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: cmdb_type_templates um Metadaten für eigene Gerätetypen
-- ----------------------------------------------------------------------------
SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'label'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `label` VARCHAR(100) NULL DEFAULT NULL COMMENT ''Benutzerdefinierter Anzeigename; NULL nutzt Standard-i18n für Systemtypen (F-109)'' AFTER `ci_type`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'icon'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `icon` VARCHAR(40) NULL DEFAULT NULL COMMENT ''SVG-Symbolschlüssel aus IconHelper-Allowlist (F-109)'' AFTER `label`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_type_templates' AND column_name = 'is_system'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = eingebauter Standard-Gerätetyp (nicht löschbar, F-109)'' AFTER `icon`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 2. Bestehende 6 Standard-Gerätetypen als geschützte Systemtypen markieren
-- ----------------------------------------------------------------------------
UPDATE `cmdb_type_templates`
SET `is_system` = 1
WHERE `ci_type` IN ('server', 'workstation', 'network', 'software', 'cloud_service', 'database');
