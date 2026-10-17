-- ============================================================================
-- Migration: 006_extend_templates_and_catalog.sql
-- Beschreibung: Erweiterung der Service-Katalog-Vorlagen für Incidents,
--               Standard-Texte, Sortierung, Sichtbarkeit und RBAC-Berechtigungen (F-001)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle service_catalog_items erweitern
-- ----------------------------------------------------------------------------

-- Spalte template_type (incident vs service_request)
SET @col_template_type_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'template_type'
);
SET @sql_col_template_type = IF(
    @col_template_type_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `template_type` VARCHAR(30) NOT NULL DEFAULT \'service_request\' COMMENT \'Backed Enum TicketType: incident, service_request\' AFTER `slug`',
    'SELECT 1'
);
PREPARE stmt_col_template_type FROM @sql_col_template_type;
EXECUTE stmt_col_template_type;
DEALLOCATE PREPARE stmt_col_template_type;

-- Spalte default_title_prefix
SET @col_default_title_prefix_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'default_title_prefix'
);
SET @sql_col_default_title_prefix = IF(
    @col_default_title_prefix_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `default_title_prefix` VARCHAR(150) NULL COMMENT \'Optionaler Vorlagen-Betreff für Ticket-Erstellung\' AFTER `description`',
    'SELECT 1'
);
PREPARE stmt_col_default_title_prefix FROM @sql_col_default_title_prefix;
EXECUTE stmt_col_default_title_prefix;
DEALLOCATE PREPARE stmt_col_default_title_prefix;

-- Spalte default_description_template
SET @col_default_desc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'default_description_template'
);
SET @sql_col_default_desc = IF(
    @col_default_desc_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `default_description_template` TEXT NULL COMMENT \'Vorausgefüllter Text / Checkliste für die Beschreibung\' AFTER `default_title_prefix`',
    'SELECT 1'
);
PREPARE stmt_col_default_desc FROM @sql_col_default_desc;
EXECUTE stmt_col_default_desc;
DEALLOCATE PREPARE stmt_col_default_desc;

-- Spalte is_public
SET @col_is_public_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'is_public'
);
SET @sql_col_is_public = IF(
    @col_is_public_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `is_public` TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 = Im Self-Service sichtbar, 0 = Nur intern für Agents\' AFTER `requires_approval`',
    'SELECT 1'
);
PREPARE stmt_col_is_public FROM @sql_col_is_public;
EXECUTE stmt_col_is_public;
DEALLOCATE PREPARE stmt_col_is_public;

-- Spalte sort_order
SET @col_sort_order_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'sort_order'
);
SET @sql_col_sort_order = IF(
    @col_sort_order_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `sort_order` INT UNSIGNED NOT NULL DEFAULT 100 AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_col_sort_order FROM @sql_col_sort_order;
EXECUTE stmt_col_sort_order;
DEALLOCATE PREPARE stmt_col_sort_order;

-- Index idx_catalog_type_active_sort
SET @idx_catalog_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND index_name = 'idx_catalog_type_active_sort'
);
SET @sql_idx_catalog = IF(
    @idx_catalog_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD INDEX `idx_catalog_type_active_sort` (`template_type`, `is_active`, `sort_order`)',
    'SELECT 1'
);
PREPARE stmt_idx_catalog FROM @sql_idx_catalog;
EXECUTE stmt_idx_catalog;
DEALLOCATE PREPARE stmt_idx_catalog;

-- ----------------------------------------------------------------------------
-- 2. Neue RBAC-Berechtigungen für F-001
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES 
    ('template.manage', 'admin', 'Ticket- und Service-Katalog-Vorlagen verwalten'),
    ('template.use',    'ticket', 'Vorlagen für Incidents und Service Requests anwenden'),
    ('template.view',   'audit',  'Vorlagen-Konfiguration und Änderungen einsehen')
ON DUPLICATE KEY UPDATE 
    `module` = VALUES(`module`), 
    `description` = VALUES(`description`);

-- Rollen-Zuweisungen (Matrix)
-- Admin erhält template.manage, template.use, template.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('template.manage', 'template.use', 'template.view');

-- Teamlead erhält template.manage, template.use, template.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN ('template.manage', 'template.use', 'template.view');

-- Agent erhält template.use, template.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN ('template.use', 'template.view');

-- Revisor erhält template.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` = 'template.view';

SET FOREIGN_KEY_CHECKS = 1;
