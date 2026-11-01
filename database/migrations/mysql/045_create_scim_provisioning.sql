-- ============================================================================
-- Migration: 045_create_scim_provisioning.sql (MySQL)
-- Feature: F-034 - SCIM 2.0 Enterprise Identity Provisioning API (RFC 7643 / RFC 7644)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für SCIM API-Tokens
CREATE TABLE IF NOT EXISTS `scim_api_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'z. B. Entra ID Provisioning Agent',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 Hash des Bearer Tokens',
    `token_prefix` VARCHAR(16) NOT NULL COMMENT 'Sichtbare Anfangszeichen für Erkennung',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` TIMESTAMP NULL,
    `last_used_at` TIMESTAMP NULL,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_scim_token_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für SCIM Gruppen- und Rollen-Mappings
CREATE TABLE IF NOT EXISTS `scim_group_mappings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `scim_group_name` VARCHAR(150) NOT NULL UNIQUE COMMENT 'Name der Gruppe im IdP',
    `target_role_id` INT UNSIGNED NOT NULL,
    `target_service_center_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_scim_map_role` FOREIGN KEY (`target_role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_scim_map_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Erweiterung der users-Tabelle um SCIM External ID
ALTER TABLE `users`
    ADD COLUMN `scim_external_id` VARCHAR(191) NULL UNIQUE AFTER `oidc_sub`;

-- 4. Modul-Default-Einstellung in system_settings
INSERT INTO `system_settings` (`setting_key`, `setting_value`)
VALUES ('module.scim.enabled', '0')
ON DUPLICATE KEY UPDATE `setting_value` = `setting_value`;

-- 5. RBAC-Berechtigungen für SCIM 2.0 registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('scim.manage', 'scim', 'SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten'),
('scim.view', 'scim', 'SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'scim.manage', 'scim.view'
);

-- Revisor: Revisionssicherer Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'scim.view'
);

SET FOREIGN_KEY_CHECKS = 1;

