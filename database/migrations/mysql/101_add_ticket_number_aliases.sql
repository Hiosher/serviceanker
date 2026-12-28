-- ============================================================================
-- Migration: 101_add_ticket_number_aliases.sql
-- Feature: F-117 - Ticket-Umklassifizierung (Anfrage <-> Störung) mit
--                  Nummern-Alias & geführtem Eskalations-Einstieg
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Neue Tabelle: ticket_number_aliases (1:n historische Ticketnummern)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_number_aliases` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `alias_number` VARCHAR(64) NOT NULL,
    `previous_type` VARCHAR(30) NOT NULL COMMENT 'Vorheriger TicketType: service_request | incident',
    `replaced_by_number` VARCHAR(64) NOT NULL COMMENT 'Zum Zeitpunkt der Umklassifizierung neu vergebene Nummer',
    `reclassified_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `reason` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_number_aliases_number` (`alias_number`),
    INDEX `idx_tna_ticket_created` (`ticket_id`, `created_at`),
    INDEX `idx_tna_reclassified_by` (`reclassified_by_user_id`),
    CONSTRAINT `fk_tna_ticket`
        FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_tna_reclassified_by`
        FOREIGN KEY (`reclassified_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Neue RBAC-Berechtigung ticket.reclassify (idempotent) + Rollenzuweisung
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`)
SELECT 'ticket.reclassify', 'ticket', 'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren', 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `slug` = 'ticket.reclassify'
);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`slug` = 'ticket.reclassify'
WHERE r.`slug` IN ('admin', 'teamlead', 'agent')
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.`role_id` = r.`id` AND rp.`permission_id` = p.`id`
  );

SET FOREIGN_KEY_CHECKS = 1;
