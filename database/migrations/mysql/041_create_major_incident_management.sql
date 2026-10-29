-- ============================================================================
-- Migration: 041_create_major_incident_management.sql (MySQL)
-- Feature: F-033 - Major Incident Management (MIM) & Live-War-Room
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für Major Incidents (Kopplung an ein Basis-Ticket)
CREATE TABLE IF NOT EXISTS `major_incidents` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL UNIQUE COMMENT 'Basis-Ticket (type=incident)',
    `commander_user_id` INT UNSIGNED NOT NULL COMMENT 'Operativer Krisenleiter',
    `bridge_url` VARCHAR(255) NULL COMMENT 'Konferenz-Link (Teams/Webex/Zoom)',
    `business_impact` MEDIUMTEXT NOT NULL COMMENT 'Fachliche Auswirkung auf Geschäftsprozesse',
    `current_status` VARCHAR(32) NOT NULL DEFAULT 'active' COMMENT 'active, monitoring, mitigated, resolved, closed',
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `mitigated_at` TIMESTAMP NULL,
    `resolved_at` TIMESTAMP NULL,
    `next_broadcast_due_at` TIMESTAMP NULL,
    `pir_summary` MEDIUMTEXT NULL COMMENT 'Post-Incident Review Zusammenfassung',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mi_status` (`current_status`),
    INDEX `idx_mi_started_at` (`started_at`),
    CONSTRAINT `fk_mi_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mi_commander` FOREIGN KEY (`commander_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für beteiligte Swarm-Mitglieder (Krisenteam)
CREATE TABLE IF NOT EXISTS `major_incident_responders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `major_incident_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role_in_incident` VARCHAR(64) NOT NULL DEFAULT 'tech_lead' COMMENT 'commander, tech_lead, communications, scribe',
    `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mir_mi` FOREIGN KEY (`major_incident_id`) REFERENCES `major_incidents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mir_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_mi_responder` (`major_incident_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für die sekundengenaue Krisen-Timeline
CREATE TABLE IF NOT EXISTS `major_incident_timeline` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `major_incident_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `event_type` VARCHAR(32) NOT NULL DEFAULT 'status_update' COMMENT 'status_update, action_taken, finding, decision, broadcast_sent',
    `message` MEDIUMTEXT NOT NULL,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_mit_mi` (`major_incident_id`),
    INDEX `idx_mit_created_at` (`created_at`),
    CONSTRAINT `fk_mit_mi` FOREIGN KEY (`major_incident_id`) REFERENCES `major_incidents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Modul-Setting in system_settings sicherstellen
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES ('module.major_incidents.enabled', '1', 'Major Incident Management & Live-War-Room')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 5. Berechtigungen registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('major_incident.view', 'major_incidents', 'Major Incidents und War-Rooms einsehen'),
('major_incident.declare', 'major_incidents', 'Incidents zu Major Incidents hochstufen'),
('major_incident.contribute', 'major_incidents', 'Im War-Room mitwirken und Timeline-Einträge verfassen'),
('major_incident.broadcast', 'major_incidents', 'Stakeholder-Broadcasts versenden'),
('major_incident.manage', 'major_incidents', 'Major Incident Management und Swarm-Teams koordinieren'),
('major_incident.close', 'major_incidents', 'Major Incidents beenden und PIR freigeben')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
);

-- Teamlead: Alle Arbeitsfunktionen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
);

-- Agent: War-Room-Teilnahme und Timeline-Beiträge
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'major_incident.view', 'major_incident.contribute'
);

-- Revisor: Revisionssicherer Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'major_incident.view'
);

SET FOREIGN_KEY_CHECKS = 1;
