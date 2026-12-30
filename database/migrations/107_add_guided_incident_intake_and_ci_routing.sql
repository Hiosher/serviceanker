-- ============================================================================
-- Migration: 107_add_guided_incident_intake_and_ci_routing.sql
-- Feature: F-127 - Service-Center-Support-Level (1st/2nd-Level),
--                  CI-1st/2nd-Level-Routing (inkl. Typ-Vorlagen-Vererbung),
--                  Admin-konfigurierbare Störungs-Einstiegsbereiche &
--                  geführte 3-stufige Störungserfassung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: service_centers um support_level (first_level | second_level)
-- ----------------------------------------------------------------------------
SET @col_sc_support_level_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_centers'
      AND column_name = 'support_level'
);
SET @sql_sc_support_level = IF(
    @col_sc_support_level_exists = 0,
    'ALTER TABLE `service_centers` ADD COLUMN `support_level` VARCHAR(20) NOT NULL DEFAULT ''first_level'' COMMENT ''ServiceCenterSupportLevel: first_level | second_level (F-127)'' AFTER `is_active`, ADD INDEX `idx_sc_support_level` (`support_level`, `is_active`)',
    'SELECT 1'
);
PREPARE stmt_sc_support_level FROM @sql_sc_support_level;
EXECUTE stmt_sc_support_level;
DEALLOCATE PREPARE stmt_sc_support_level;

-- ----------------------------------------------------------------------------
-- 2. Neue Tabelle: incident_intake_areas (Stufe-1-Einstiegsbereiche, Admin-only)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `incident_intake_areas` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(60) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `icon` VARCHAR(40) NOT NULL DEFAULT 'help-circle',
    `ci_types_json` TEXT NULL DEFAULT NULL COMMENT 'Optionales JSON-Array passender CI-Typ-Schlüssel (z. B. ["workstation","network"])',
    `default_service_center_id` INT UNSIGNED NULL DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 100,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_intake_areas_active_sort` (`is_active`, `sort_order`, `name`),
    CONSTRAINT `fk_intake_areas_default_sc`
        FOREIGN KEY (`default_service_center_id`) REFERENCES `service_centers` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Einstiegsbereiche idempotent anlegen (schlank, max. 8 aktive Bereiche im Service begrenzt)
INSERT INTO `incident_intake_areas` (`slug`, `name`, `description`, `icon`, `ci_types_json`, `sort_order`, `is_active`)
SELECT 'hardware', 'Hardware & Arbeitsplatz', 'PC, Notebook, Monitor, Drucker, Telefon oder Zubehör', 'monitor', '["workstation","network"]', 10, 1
WHERE NOT EXISTS (SELECT 1 FROM `incident_intake_areas` WHERE `slug` = 'hardware');

INSERT INTO `incident_intake_areas` (`slug`, `name`, `description`, `icon`, `ci_types_json`, `sort_order`, `is_active`)
SELECT 'software', 'Software & Anwendungen', 'Programme, E-Mail, Fachanwendungen, Zugriffe oder Cloud-Dienste', 'layers', '["software","cloud_service"]', 20, 1
WHERE NOT EXISTS (SELECT 1 FROM `incident_intake_areas` WHERE `slug` = 'software');

INSERT INTO `incident_intake_areas` (`slug`, `name`, `description`, `icon`, `ci_types_json`, `sort_order`, `is_active`)
SELECT 'other', 'Sonstiges', 'Allgemeine Störungen oder wenn kein Bereich eindeutig passt', 'help-circle', NULL, 90, 1
WHERE NOT EXISTS (SELECT 1 FROM `incident_intake_areas` WHERE `slug` = 'other');

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: service_catalog_items um intake_area_id (optional für Incidents)
-- ----------------------------------------------------------------------------
SET @col_sci_intake_area_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'intake_area_id'
);
SET @sql_sci_intake_area = IF(
    @col_sci_intake_area_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `intake_area_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Störungs-Einstiegsbereich für Incident-Vorlagen (F-127)'' AFTER `default_service_center_id`, ADD INDEX `idx_sci_intake_area` (`intake_area_id`), ADD CONSTRAINT `fk_sci_intake_area` FOREIGN KEY (`intake_area_id`) REFERENCES `incident_intake_areas` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_sci_intake_area FROM @sql_sci_intake_area;
EXECUTE stmt_sci_intake_area;
DEALLOCATE PREPARE stmt_sci_intake_area;

-- 3b. service_catalog_items.default_service_center_id optional (NULL) erlauben (F-127: Vorlagen ohne Service-Center)
SET @sci_default_sc_nullable = (
    SELECT IS_NULLABLE
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'default_service_center_id'
    LIMIT 1
);
SET @sql_sci_default_sc_null = IF(
    @sci_default_sc_nullable = 'NO',
    'ALTER TABLE `service_catalog_items` MODIFY COLUMN `default_service_center_id` INT UNSIGNED NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_sci_default_sc_null FROM @sql_sci_default_sc_null;
EXECUTE stmt_sci_default_sc_null;
DEALLOCATE PREPARE stmt_sci_default_sc_null;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: cmdb_type_templates um Standard-1st/2nd-Level-SC & Melder-Sichtbarkeit
-- ----------------------------------------------------------------------------
SET @col_tpl_1st_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'cmdb_type_templates'
      AND column_name = 'default_first_level_service_center_id'
);
SET @sql_tpl_1st_sc = IF(
    @col_tpl_1st_sc_exists = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `default_first_level_service_center_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Standard-1st-Level-Service-Center für diesen CI-Typ (F-127)'' AFTER `supports_personal_assignment`, ADD INDEX `idx_cmdb_tpl_1st_sc` (`default_first_level_service_center_id`), ADD CONSTRAINT `fk_cmdb_tpl_1st_sc` FOREIGN KEY (`default_first_level_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_tpl_1st_sc FROM @sql_tpl_1st_sc;
EXECUTE stmt_tpl_1st_sc;
DEALLOCATE PREPARE stmt_tpl_1st_sc;

SET @col_tpl_2nd_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'cmdb_type_templates'
      AND column_name = 'default_second_level_service_center_id'
);
SET @sql_tpl_2nd_sc = IF(
    @col_tpl_2nd_sc_exists = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `default_second_level_service_center_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Standard-2nd-Level-Service-Center für diesen CI-Typ (F-127)'' AFTER `default_first_level_service_center_id`, ADD INDEX `idx_cmdb_tpl_2nd_sc` (`default_second_level_service_center_id`), ADD CONSTRAINT `fk_cmdb_tpl_2nd_sc` FOREIGN KEY (`default_second_level_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_tpl_2nd_sc FROM @sql_tpl_2nd_sc;
EXECUTE stmt_tpl_2nd_sc;
DEALLOCATE PREPARE stmt_tpl_2nd_sc;

SET @col_tpl_intake_vis_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'cmdb_type_templates'
      AND column_name = 'incident_intake_visible'
);
SET @sql_tpl_intake_vis = IF(
    @col_tpl_intake_vis_exists = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `incident_intake_visible` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Aktive CIs dieses Typs als gemeinsame Systeme für Melder auswählbar (F-127)'' AFTER `default_second_level_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_tpl_intake_vis FROM @sql_tpl_intake_vis;
EXECUTE stmt_tpl_intake_vis;
DEALLOCATE PREPARE stmt_tpl_intake_vis;

UPDATE `cmdb_type_templates`
SET `incident_intake_visible` = 1
WHERE `ci_type` IN ('software', 'cloud_service');

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: configuration_items um 1st/2nd-Level-SC & incident_selectable
-- ----------------------------------------------------------------------------
SET @col_ci_1st_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'first_level_service_center_id'
);
SET @sql_ci_1st_sc = IF(
    @col_ci_1st_sc_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `first_level_service_center_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Zuständiges 1st-Level-Service-Center für Störungen (F-127)'' AFTER `assigned_user_id`, ADD INDEX `idx_ci_1st_sc` (`first_level_service_center_id`), ADD CONSTRAINT `fk_ci_1st_sc` FOREIGN KEY (`first_level_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_ci_1st_sc FROM @sql_ci_1st_sc;
EXECUTE stmt_ci_1st_sc;
DEALLOCATE PREPARE stmt_ci_1st_sc;

SET @col_ci_2nd_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'second_level_service_center_id'
);
SET @sql_ci_2nd_sc = IF(
    @col_ci_2nd_sc_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `second_level_service_center_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Zuständiges 2nd-Level-Service-Center für Eskalation/Fallback (F-127)'' AFTER `first_level_service_center_id`, ADD INDEX `idx_ci_2nd_sc` (`second_level_service_center_id`), ADD CONSTRAINT `fk_ci_2nd_sc` FOREIGN KEY (`second_level_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_ci_2nd_sc FROM @sql_ci_2nd_sc;
EXECUTE stmt_ci_2nd_sc;
DEALLOCATE PREPARE stmt_ci_2nd_sc;

SET @col_ci_inc_sel_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'incident_selectable'
);
SET @sql_ci_inc_sel = IF(
    @col_ci_inc_sel_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `incident_selectable` TINYINT(1) NULL DEFAULT NULL COMMENT ''NULL = Typ-Vorlage erben, 1 = für Melder auswählbar, 0 = ausgeblendet (F-127)'' AFTER `second_level_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_ci_inc_sel FROM @sql_ci_inc_sel;
EXECUTE stmt_ci_inc_sel;
DEALLOCATE PREPARE stmt_ci_inc_sel;

-- ----------------------------------------------------------------------------
-- 6. Erweiterung: tickets um intake_area_id (Störungs-Einstiegsbereich)
-- ----------------------------------------------------------------------------
SET @col_tickets_intake_area_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'tickets'
      AND column_name = 'intake_area_id'
);
SET @sql_tickets_intake_area = IF(
    @col_tickets_intake_area_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `intake_area_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Gewählter Störungs-Einstiegsbereich (F-127)'' AFTER `catalog_item_id`, ADD INDEX `idx_tickets_intake_area` (`intake_area_id`), ADD CONSTRAINT `fk_tickets_intake_area` FOREIGN KEY (`intake_area_id`) REFERENCES `incident_intake_areas` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_tickets_intake_area FROM @sql_tickets_intake_area;
EXECUTE stmt_tickets_intake_area;
DEALLOCATE PREPARE stmt_tickets_intake_area;

SET FOREIGN_KEY_CHECKS = 1;
