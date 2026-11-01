-- ============================================================================
-- Migration: mysql/044_create_oidc_and_mfa.sql
-- Feature: F-007 - OIDC / OAuth2 Single Sign-On (SSO) & Multi-Faktor-Authentifizierung (MFA)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `oidc_configs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider_name` VARCHAR(100) NOT NULL DEFAULT 'Enterprise SSO',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `discovery_url` VARCHAR(255) NOT NULL COMMENT 'Well-Known OpenID Configuration URL',
    `client_id` VARCHAR(150) NOT NULL,
    `client_secret_encrypted` TEXT NOT NULL COMMENT 'AES-256-GCM verschlüsselt',
    `scopes` VARCHAR(255) NOT NULL DEFAULT 'openid profile email',
    `claim_mapping` JSON NOT NULL COMMENT 'Zuordnung für email, name, first_name, last_name, groups, roles',
    `default_role_id` INT UNSIGNED NOT NULL,
    `enforce_mfa_roles` JSON NULL COMMENT 'Array von Rollen-Slugs mit MFA-Zwang bei lokalem Login',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_oidc_role` FOREIGN KEY (`default_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `users`
    ADD COLUMN `oidc_sub` VARCHAR(191) NULL UNIQUE AFTER `ldap_guid`,
    ADD COLUMN `totp_secret_encrypted` TEXT NULL AFTER `oidc_sub`,
    ADD COLUMN `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `totp_secret_encrypted`,
    ADD COLUMN `totp_recovery_codes_hash` JSON NULL AFTER `totp_enabled`;

INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('auth_security.manage', 'auth_security', 'OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen'),
('auth_security.view', 'auth_security', 'Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen'),
('user.self_mfa', 'auth_security', 'Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'auth_security.manage', 'auth_security.view', 'user.self_mfa'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'auth_security.view', 'user.self_mfa'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('teamlead', 'agent', 'approver', 'requester') AND p.`slug` IN (
    'user.self_mfa'
);

SET FOREIGN_KEY_CHECKS = 1;

