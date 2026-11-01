-- ============================================================================
-- Migration: 040_create_problem_management.sql
-- Feature: F-031 - Problem Management & Ursachenanalyse (RCA / Root Cause Analysis)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für Problem-Tickets
CREATE TABLE IF NOT EXISTS `problems` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'Format PRB#YYYY-MM-DD-xxxx',
    `service_center_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` MEDIUMTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'draft' COMMENT 'draft, under_investigation, workaround_found, known_error, resolved, closed',
    `priority` VARCHAR(32) NOT NULL DEFAULT 'p3_medium',
    `assigned_user_id` INT UNSIGNED NULL,
    `root_cause` MEDIUMTEXT NULL COMMENT 'Dokumentierte Grundursache',
    `five_whys` JSON NULL COMMENT 'Strukturierte 5-Why Kette als JSON-Array',
    `workaround` MEDIUMTEXT NULL COMMENT 'Temporäre Umgehungslösung',
    `workaround_published_at` TIMESTAMP NULL,
    `resolution` MEDIUMTEXT NULL COMMENT 'Endgültige Behebung',
    `resolved_at` TIMESTAMP NULL,
    `closed_at` TIMESTAMP NULL,
    `kedb_article_id` INT UNSIGNED NULL COMMENT 'Verknüpfter KEDB-Artikel',
    `change_ticket_id` INT UNSIGNED NULL COMMENT 'Verknüpfter Change Request (tickets.id)',
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_problems_status` (`status`),
    INDEX `idx_problems_sc` (`service_center_id`),
    INDEX `idx_problems_assignee` (`assigned_user_id`),
    INDEX `idx_problems_created_at` (`created_at`),
    CONSTRAINT `fk_problem_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_problem_assignee` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_problem_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_problem_kedb` FOREIGN KEY (`kedb_article_id`) REFERENCES `known_errors` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_problem_change` FOREIGN KEY (`change_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Verknüpfungstabelle n:m zwischen Incidents und Problems
CREATE TABLE IF NOT EXISTS `problem_incident_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_id` INT UNSIGNED NOT NULL,
    `incident_id` INT UNSIGNED NOT NULL,
    `linked_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pil_incident` (`incident_id`),
    CONSTRAINT `fk_pil_problem` FOREIGN KEY (`problem_id`) REFERENCES `problems` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pil_incident` FOREIGN KEY (`incident_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pil_user` FOREIGN KEY (`linked_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    UNIQUE KEY `uk_problem_incident` (`problem_id`, `incident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Verknüpfungstabelle zwischen Problems und CMDB-Assets
CREATE TABLE IF NOT EXISTS `problem_asset_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_id` INT UNSIGNED NOT NULL,
    `ci_item_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pal_asset` (`ci_item_id`),
    CONSTRAINT `fk_pal_problem` FOREIGN KEY (`problem_id`) REFERENCES `problems` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pal_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_problem_asset` (`problem_id`, `ci_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Modul-Setting in system_settings sicherstellen
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES ('module.problem_management.enabled', '1', 'Problem Management & Ursachenanalyse (RCA)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 5. Berechtigungen registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('problem.view', 'problem', 'Problem-Tickets und Ursachenanalysen einsehen'),
('problem.create', 'problem', 'Neue Problem-Tickets erstellen'),
('problem.edit', 'problem', 'Problem-Tickets und RCA bearbeiten'),
('problem.broadcast', 'problem', 'Workaround an verknüpfte Incidents verteilen'),
('problem.link_incident', 'problem', 'Incidents mit Problems verknüpfen und lösen'),
('problem.close', 'problem', 'Problem-Tickets schließen'),
('problem.manage', 'problem', 'Problem-Management vollumfänglich verwalten'),
('problem.delete', 'problem', 'Problem-Tickets unwiderruflich löschen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close', 'problem.manage', 'problem.delete'
);

-- Teamlead: Alle Arbeitsfunktionen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close'
);

-- Agent: Erstellen, Ansehen, Bearbeiten (RCA, Workaround, KEDB, Change), Workaround broadcasten, Incidents verknüpfen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast', 'problem.link_incident'
);

-- Revisor: Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN ('problem.view');

SET FOREIGN_KEY_CHECKS = 1;
