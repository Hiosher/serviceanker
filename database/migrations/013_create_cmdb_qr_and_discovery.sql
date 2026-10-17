-- ============================================================================
-- Migration: 013_create_cmdb_qr_and_discovery.sql
-- Feature: F-010 – Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung configuration_items um Barcode-, Tag- und Discovery-Felder
-- ----------------------------------------------------------------------------
ALTER TABLE `configuration_items`
    ADD COLUMN `asset_tag` VARCHAR(60) NULL UNIQUE AFTER `ci_number`,
    ADD COLUMN `barcode_data` VARCHAR(100) NULL AFTER `asset_tag`,
    ADD COLUMN `last_discovery_sync_at` TIMESTAMP NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `discovery_source` VARCHAR(50) NULL DEFAULT NULL AFTER `last_discovery_sync_at`,
    ADD INDEX `idx_ci_asset_tag` (`asset_tag`),
    ADD INDEX `idx_ci_discovery_sync` (`last_discovery_sync_at`);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: cmdb_api_keys (Authentifizierung für automatisierte Scanner)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cmdb_api_keys` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `api_key_hash` VARCHAR(64) NOT NULL UNIQUE,
    `allowed_ci_types` JSON NULL COMMENT 'Optionale Einschränkung auf CI-Typen, z.B. ["server", "workstation"]',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cmdb_api_key_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('cmdb.manage',     'cmdb', 'Configuration Items, QR-Labels und Asset-Tags verwalten'),
    ('cmdb.api_ingest', 'cmdb', 'CMDB Ingest-API für Discovery-Scanner nutzen'),
    ('cmdb.view',       'cmdb', 'Configuration Items und Asset-Historie einsehen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- Rolle Asset Manager anlegen falls noch nicht vorhanden
INSERT IGNORE INTO `roles` (`name`, `slug`, `description`)
VALUES
    ('Asset Manager', 'asset_manager', 'CMDB- und Asset-Lifecycle-Verwaltung');

-- Admin erhält alle CMDB-Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view');

-- Asset Manager erhält alle CMDB-Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'asset_manager' AND p.`slug` IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view');

-- Agent, Teamlead und Revisor erhalten cmdb.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('agent', 'teamlead', 'revisor') AND p.`slug` = 'cmdb.view';

SET FOREIGN_KEY_CHECKS = 1;
