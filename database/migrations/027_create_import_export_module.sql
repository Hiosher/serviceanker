-- ============================================================================
-- Migration: 027_create_import_export_module.sql
-- Feature: 017 - Konfigurierbares Import- & Export-Modul (F-017)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: import_export_templates (Vorlagen-Definitionen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `import_export_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `type` ENUM('import', 'export') NOT NULL,
    `domain` VARCHAR(64) NOT NULL COMMENT 'z. B. cmdb, irm, knowledge, users',
    `entity_type` VARCHAR(64) NOT NULL COMMENT 'z. B. configuration_item, irm_entitlement, org_position',
    `format` ENUM('csv', 'json') NOT NULL DEFAULT 'csv',
    `matching_key` VARCHAR(64) NULL COMMENT 'Eindeutiger Identifikator fuer Updates, z. B. asset_tag, code, name',
    `field_mappings` JSON NOT NULL COMMENT 'Array: [{source_column, target_field, default_value, is_required, is_identifier}]',
    `filter_criteria` JSON NULL COMMENT 'Optionale Filterkriterien fuer Exporte (z. B. status, ci_type)',
    `description` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_iet_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_iet_domain_type` (`domain`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: import_jobs (Import-Historie, Logs & Pruefberichte)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `import_jobs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `template_id` INT UNSIGNED NULL,
    `domain` VARCHAR(64) NOT NULL,
    `entity_type` VARCHAR(64) NOT NULL,
    `mode` ENUM('upsert', 'insert_only', 'update_only') NOT NULL DEFAULT 'upsert',
    `transaction_mode` ENUM('rollback_on_error', 'skip_errors') NOT NULL DEFAULT 'rollback_on_error',
    `status` ENUM('previewed', 'running', 'completed', 'failed', 'rolled_back') NOT NULL DEFAULT 'previewed',
    `source_filename` VARCHAR(255) NOT NULL,
    `stored_filepath` VARCHAR(255) NOT NULL COMMENT 'Relativer Pfad in storage/imports/',
    `file_hash_sha256` CHAR(64) NOT NULL,
    `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `inserted_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `skipped_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `failed_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `error_summary` JSON NULL COMMENT 'Uebersicht/Details fehlerhafter Zeilen',
    `error_filepath` VARCHAR(255) NULL COMMENT 'Pfad zur generierten Fehler-CSV fuer Download',
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` TIMESTAMP NULL,
    CONSTRAINT `fk_ij_template` FOREIGN KEY (`template_id`) REFERENCES `import_export_templates` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ij_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_ij_domain_status` (`domain`, `status`),
    INDEX `idx_ij_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Berechtigungen (Permissions) eintragen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('data.templates.manage', 'data', 'Import- und Export-Vorlagen fuer alle Bereiche verwalten'),
('data.history.view',     'data', 'Verlauf und Pruefprotokolle aller Datenimporte einsehen'),
('data.cmdb.import',      'data', 'Configuration Items und Inventardaten importieren'),
('data.cmdb.export',      'data', 'Configuration Items und Inventardaten exportieren'),
('data.irm.import',       'data', 'Stellen und Berechtigungen (IRM) importieren'),
('data.irm.export',       'data', 'Stellen und Berechtigungen (IRM) exportieren')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen Rollen initial zuweisen
-- ----------------------------------------------------------------------------
-- Admin: Vollzugriff auf alle Daten-Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`module` = 'data';

-- Teamlead: Verlauf einsehen & Exporte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN ('data.history.view', 'data.cmdb.export', 'data.irm.export');

-- Revisor: Verlauf und Pruefberichte einsehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` = 'data.history.view';

SET FOREIGN_KEY_CHECKS = 1;
