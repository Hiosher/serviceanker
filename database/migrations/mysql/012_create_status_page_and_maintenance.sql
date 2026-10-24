-- ============================================================================
-- Migration: 012_create_status_page_and_maintenance.sql
-- Beschreibung: Wartungsfenster, Service-Status-Page & Incident-Broadcast-Banner (F-009)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: monitored_services (Zentrale Geschäftsanwendungen & Services)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `monitored_services` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NOT NULL COMMENT 'FK zu service_centers',
    `name` VARCHAR(120) NOT NULL COMMENT 'Name des Services (z.B. ERP, E-Mail, VPN)',
    `description` VARCHAR(255) NULL COMMENT 'Kurzbeschreibung des Services',
    `current_status` VARCHAR(30) NOT NULL DEFAULT 'operational'
        COMMENT 'ServiceHealthStatus: operational, degraded, partial_outage, major_outage, maintenance',
    `ci_id` INT UNSIGNED NULL COMMENT 'Verknüpfung zu CMDB-Asset (F-004)',
    `display_order` INT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Sortierreihenfolge auf der Status-Page',
    `is_visible_public` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Auf öffentlicher/interner Status-Page sichtbar',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ms_status` (`current_status`),
    INDEX `idx_ms_sc` (`service_center_id`),
    INDEX `idx_ms_ci` (`ci_id`),
    CONSTRAINT `fk_ms_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ms_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_incidents_broadcasts (Störungen, Wartungsfenster & Banner)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_incidents_broadcasts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_id` INT UNSIGNED NULL COMMENT 'FK zu monitored_services (NULL bei allgemeiner Störung)',
    `title` VARCHAR(200) NOT NULL COMMENT 'Titel der Meldung',
    `message` TEXT NOT NULL COMMENT 'Ausführliche Beschreibung / Status-Update',
    `severity` VARCHAR(30) NOT NULL DEFAULT 'warning' COMMENT 'BroadcastSeverity: info, warning, critical',
    `status` VARCHAR(30) NOT NULL DEFAULT 'investigating'
        COMMENT 'BroadcastStatus: scheduled, investigating, identified, monitoring, resolved',
    `start_time` TIMESTAMP NOT NULL COMMENT 'Beginn der Störung oder des Wartungsfensters (UTC)',
    `end_time` TIMESTAMP NULL DEFAULT NULL COMMENT 'Geplantes oder tatsächliches Ende (UTC)',
    `pause_sla` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = SLA-Fristen für betroffene Tickets/Services einfrieren',
    `show_banner_in_portal` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Banner im Requester-Portal anzeigen',
    `created_by_user_id` INT UNSIGNED NOT NULL COMMENT 'Ersteller der Meldung (FK users)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sib_service` (`service_id`),
    INDEX `idx_sib_status` (`status`),
    INDEX `idx_sib_start_end` (`start_time`, `end_time`),
    INDEX `idx_sib_banner` (`show_banner_in_portal`, `status`),
    INDEX `idx_sib_pause_sla` (`pause_sla`, `status`),
    CONSTRAINT `fk_sib_service` FOREIGN KEY (`service_id`) REFERENCES `monitored_services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_sib_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: service_broadcast_subscribers (Abonnenten / 'Ich bin auch betroffen')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_broadcast_subscribers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `broadcast_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL COMMENT 'FK users falls eingeloggt, sonst NULL',
    `email` VARCHAR(191) NOT NULL COMMENT 'E-Mail-Adresse für Statusbenachrichtigung',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_sbs_broadcast_email` (`broadcast_id`, `email`),
    INDEX `idx_sbs_broadcast` (`broadcast_id`),
    INDEX `idx_sbs_user` (`user_id`),
    CONSTRAINT `fk_sbs_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `service_incidents_broadcasts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sbs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_broadcast_tickets (Verknüpfung von Tickets mit Großstörungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_broadcast_tickets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `broadcast_id` INT UNSIGNED NOT NULL,
    `ticket_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_sbt_broadcast_ticket` (`broadcast_id`, `ticket_id`),
    INDEX `idx_sbt_broadcast` (`broadcast_id`),
    INDEX `idx_sbt_ticket` (`ticket_id`),
    CONSTRAINT `fk_sbt_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `service_incidents_broadcasts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sbt_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) für Status-Page & Wartungsfenster
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('service_status.manage', 'admin', 'Wartungsfenster, Status-Services und Broadcasts verwalten'),
    ('service_status.view', 'service_status', 'Status-Page, Wartungen und Störungen einsehen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- service_status.manage für Admin & Teamlead
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead') AND p.`slug` = 'service_status.manage';

-- service_status.view für Admin, Teamlead, Agent, Revisor
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'agent', 'revisor') AND p.`slug` = 'service_status.view';

SET FOREIGN_KEY_CHECKS = 1;
