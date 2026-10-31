-- ============================================================================
-- Migration: 042_create_canned_responses_and_macros.sql
-- Feature: F-032 - Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für Textbausteine (Canned Responses)
CREATE TABLE IF NOT EXISTS `canned_responses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NULL COMMENT 'NULL = global für alle Service-Center',
    `category` VARCHAR(64) NOT NULL DEFAULT 'Allgemein',
    `title` VARCHAR(150) NOT NULL,
    `shortcut` VARCHAR(32) NULL UNIQUE COMMENT 'z. B. /pwdreset für Schnellauswahl',
    `content` MEDIUMTEXT NOT NULL COMMENT 'Inhalt mit {{placeholder}} Syntax',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cr_sc_active` (`service_center_id`, `is_active`),
    INDEX `idx_cr_category` (`category`),
    CONSTRAINT `fk_cr_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cr_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für Aktions-Makros
CREATE TABLE IF NOT EXISTS `ticket_macros` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NULL COMMENT 'NULL = global',
    `name` VARCHAR(150) NOT NULL,
    `description` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_macro_sc_active` (`service_center_id`, `is_active`),
    CONSTRAINT `fk_macro_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_macro_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für Einzelschritte eines Makros
CREATE TABLE IF NOT EXISTS `ticket_macro_actions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `macro_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(64) NOT NULL COMMENT 'set_status, assign_user, set_priority, add_comment, send_email, transfer_service_center',
    `action_value` JSON NOT NULL COMMENT 'Parameter der Aktion',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX `idx_tma_macro_order` (`macro_id`, `sort_order`),
    CONSTRAINT `fk_tma_macro` FOREIGN KEY (`macro_id`) REFERENCES `ticket_macros` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Modul-Setting in system_settings sicherstellen
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES ('module.canned_responses_macros.enabled', '1', 'Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 5. Berechtigungen registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('canned_response.view', 'canned_responses_macros', 'Textbausteine (Canned Responses) einsehen'),
('canned_response.use', 'canned_responses_macros', 'Textbausteine im Ticket-Editor und E-Mail-Composer verwenden'),
('canned_response.manage', 'canned_responses_macros', 'Textbausteine erstellen, bearbeiten und löschen'),
('macro.view', 'canned_responses_macros', '1-Klick-Aktions-Makros und deren Aktionsketten einsehen'),
('macro.use', 'canned_responses_macros', '1-Klick-Aktions-Makros auf Tickets ausführen'),
('macro.manage', 'canned_responses_macros', '1-Klick-Aktions-Makros erstellen, bearbeiten und löschen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
);

-- Teamlead: Alle Arbeits- und Verwaltungsfunktionen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
);

-- Agent: Nutzen von Textbausteinen und Makros
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'canned_response.view', 'canned_response.use',
    'macro.view', 'macro.use'
);

-- Revisor: Revisionssicherer Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'canned_response.view', 'macro.view'
);

SET FOREIGN_KEY_CHECKS = 1;

