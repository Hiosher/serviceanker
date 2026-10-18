-- ============================================================================
-- Migration: 023_create_ssl_settings.sql
-- Feature: SSL/TLS-Zertifikatsverwaltung & HTTPS-Erzwingung (HSTS)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: system_settings vorbereiten
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
    `setting_value` TEXT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standardwerte für SSL/TLS & HTTPS-Erzwingung
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES
    ('ssl.certificate_installed', '0', 'Gibt an, ob ein valides SSL/TLS-Zertifikat installiert ist (0/1)'),
    ('ssl.certificate_pem', NULL, 'X.509-Zertifikat im PEM-Format'),
    ('ssl.private_key_pem', NULL, 'Privater Schlüssel zum Zertifikat (AES-256-GCM verschlüsselt)'),
    ('ssl.chain_pem', NULL, 'Optionale CA- oder Intermediate-Zertifikatskette'),
    ('ssl.force_https', '0', 'Erzwingt systemweite HTTPS-Weiterleitung (301) aller Anfragen (0/1)'),
    ('ssl.hsts_enabled', '1', 'HTTP Strict Transport Security (HSTS) Header mitsenden (0/1)'),
    ('ssl.hsts_max_age', '31536000', 'HSTS max-age Gültigkeitsdauer in Sekunden (Standard: 31536000 = 1 Jahr)'),
    ('ssl.hsts_include_subdomains', '1', 'HSTS includeSubDomains Flag mitsenden (0/1)'),
    ('ssl.hsts_preload', '0', 'HSTS preload Flag mitsenden (0/1)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- 2. Berechtigung ssl.manage anlegen und Administrator zuweisen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES ('ssl.manage', 'admin', 'SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'administrator' AND p.`slug` = 'ssl.manage';

SET FOREIGN_KEY_CHECKS = 1;
