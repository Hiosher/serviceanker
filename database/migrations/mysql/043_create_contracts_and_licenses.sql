-- ============================================================================
-- Migration: 043_create_contracts_and_licenses.sql (MySQL)
-- Feature: F-035 - IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für Verträge
CREATE TABLE IF NOT EXISTS `contracts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_number` VARCHAR(64) NOT NULL UNIQUE,
    `title` VARCHAR(255) NOT NULL,
    `contract_type` VARCHAR(64) NOT NULL COMMENT 'maintenance, leasing, saas, framework, support',
    `vendor_name` VARCHAR(150) NOT NULL,
    `cost_center` VARCHAR(64) NULL,
    `cost_amount` DECIMAL(12, 2) NULL,
    `cost_interval` VARCHAR(32) NOT NULL DEFAULT 'yearly' COMMENT 'monthly, yearly, one_time',
    `start_date` DATE NOT NULL,
    `end_date` DATE NULL,
    `cancellation_period_days` INT UNSIGNED NOT NULL DEFAULT 90,
    `auto_renewal_months` INT UNSIGNED NOT NULL DEFAULT 12,
    `status` VARCHAR(32) NOT NULL DEFAULT 'active' COMMENT 'active, terminating, expired, cancelled',
    `responsible_user_id` INT UNSIGNED NOT NULL,
    `notes` MEDIUMTEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_contract_status` (`status`),
    INDEX `idx_contract_end_date` (`end_date`),
    CONSTRAINT `fk_contract_user` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Verknüpfungstabelle zwischen Verträgen und CMDB-Assets
CREATE TABLE IF NOT EXISTS `contract_asset_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_id` INT UNSIGNED NOT NULL,
    `ci_item_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cal_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cal_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_contract_asset` (`contract_id`, `ci_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für Software-Lizenzen (Pools)
CREATE TABLE IF NOT EXISTS `software_licenses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(255) NOT NULL,
    `publisher` VARCHAR(150) NOT NULL,
    `license_model` VARCHAR(64) NOT NULL COMMENT 'named_user, device, per_core, site_enterprise',
    `total_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    `contract_id` INT UNSIGNED NULL,
    `expiry_date` DATE NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_lic_contract` (`contract_id`),
    CONSTRAINT `fk_lic_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabelle für Lizenzzuweisungen
CREATE TABLE IF NOT EXISTS `license_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `ci_item_id` INT UNSIGNED NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_la_license` (`license_id`),
    INDEX `idx_la_user` (`user_id`),
    INDEX `idx_la_asset` (`ci_item_id`),
    CONSTRAINT `fk_la_license` FOREIGN KEY (`license_id`) REFERENCES `software_licenses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_la_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_la_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabelle für DIN 66399 Entsorgungsnachweise
CREATE TABLE IF NOT EXISTS `asset_disposals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_item_id` INT UNSIGNED NOT NULL UNIQUE,
    `disposal_date` DATE NOT NULL,
    `disposal_company` VARCHAR(150) NOT NULL,
    `security_level` VARCHAR(32) NOT NULL DEFAULT 'H-5' COMMENT 'DIN 66399 Schutzklasse & Sicherheitsstufe',
    `certificate_number` VARCHAR(100) NOT NULL,
    `disposed_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ad_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ad_user` FOREIGN KEY (`disposed_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Modul-Setting in system_settings sicherstellen
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES ('module.contract_and_license_management.enabled', '1', 'IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 7. Berechtigungen registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('contract.view', 'contract_and_license_management', 'Verträge und zugehörige Assets/Lizenzen einsehen'),
('contract.create', 'contract_and_license_management', 'Neue Verträge anlegen'),
('contract.edit', 'contract_and_license_management', 'Bestehende Verträge bearbeiten und verknüpfen'),
('contract.delete', 'contract_and_license_management', 'Verträge löschen'),
('contract.manage', 'contract_and_license_management', 'Vollständige Vertragsverwaltung'),
('license.view', 'contract_and_license_management', 'Lizenzpools und Compliance-Dashboard einsehen'),
('license.assign', 'contract_and_license_management', 'Lizenzen an Benutzer oder CIs zuweisen oder entziehen'),
('license.manage', 'contract_and_license_management', 'Lizenzpools anlegen, bearbeiten und verwalten'),
('asset.dispose', 'contract_and_license_management', 'DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 8. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.delete', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
);

-- Teamlead: Anlegen, Bearbeiten, Zuweisen, Entsorgen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
);

-- Agent: Verträge ansehen, anlegen & bearbeiten (CIs verknüpfen), Lizenzen einsehen, Assets ausmustern
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'contract.view', 'contract.create', 'contract.edit', 'license.view', 'asset.dispose'
);

-- Revisor: Revisionssicherer Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'contract.view', 'license.view'
);

SET FOREIGN_KEY_CHECKS = 1;

