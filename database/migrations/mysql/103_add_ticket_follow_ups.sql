-- ============================================================================
-- Migration: 103_add_ticket_follow_ups.sql
-- Feature: F-122 - Wiedervorlagen für Tickets (Follow-ups, Snooze & Fristerinnerungen)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Neue Tabelle: ticket_follow_ups (aktive & historisierte Wiedervorlagen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_follow_ups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'scheduled' COMMENT 'scheduled | due | completed | cancelled',
    `due_at` TIMESTAMP NOT NULL COMMENT 'Fälligkeitszeitpunkt in UTC (F-122)',
    `note` VARCHAR(500) NULL DEFAULT NULL COMMENT 'Rein interne Wiedervorlage-Notiz (für Melder unsichtbar)',
    `auto_resume_on_due` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Bei Fälligkeit Warten-Status still auf In Bearbeitung setzen',
    `cancel_on_reply` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Bei eingehender Melder-/Drittantwort automatisch aufheben',
    `created_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `triggered_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Idempotenz-Guard: Zeitpunkt der Worker-Auslösung',
    `notified_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitpunkt der einmaligen Fälligkeits-E-Mail',
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    `resolved_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `resolution_reason` VARCHAR(64) NULL DEFAULT NULL COMMENT 'manual_completed | manual_cancelled | ticket_resolved | ticket_closed | incoming_reply | service_center_transfer',
    `reschedule_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `history_json` TEXT NULL COMMENT 'Kompakte JSON-Timeline (angelegt, verschoben, fällig, erledigt)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tfu_ticket_status` (`ticket_id`, `status`),
    INDEX `idx_tfu_status_due_at` (`status`, `due_at`),
    CONSTRAINT `fk_tfu_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tfu_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tfu_updated_by` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tfu_resolved_by` FOREIGN KEY (`resolved_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Denormalisierte Schnellzugriffsspalten auf tickets für Liste, Sortierung & Snooze
-- ----------------------------------------------------------------------------
SET @col_fu_at_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'follow_up_at'
);
SET @sql_fu_at = IF(
    @col_fu_at_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `follow_up_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''Fälligkeitszeitpunkt der aktuell aktiven Wiedervorlage in UTC (F-122)'' AFTER `auto_close_exempt`',
    'SELECT 1'
);
PREPARE stmt_fu_at FROM @sql_fu_at; EXECUTE stmt_fu_at; DEALLOCATE PREPARE stmt_fu_at;

SET @col_fu_status_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'follow_up_status'
);
SET @sql_fu_status = IF(
    @col_fu_status_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `follow_up_status` VARCHAR(20) NULL DEFAULT NULL COMMENT ''scheduled | due bei aktiver Wiedervorlage, sonst NULL (F-122)'' AFTER `follow_up_at`',
    'SELECT 1'
);
PREPARE stmt_fu_status FROM @sql_fu_status; EXECUTE stmt_fu_status; DEALLOCATE PREPARE stmt_fu_status;

SET @col_fu_set_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'follow_up_set_at'
);
SET @sql_fu_set = IF(
    @col_fu_set_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `follow_up_set_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''Zeitpunkt der letzten Anlage/Verschiebung der aktiven Wiedervorlage (F-122)'' AFTER `follow_up_status`',
    'SELECT 1'
);
PREPARE stmt_fu_set FROM @sql_fu_set; EXECUTE stmt_fu_set; DEALLOCATE PREPARE stmt_fu_set;

SET @idx_tickets_fu_cnt = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND index_name = 'idx_tickets_follow_up'
);
SET @sql_idx_tickets_fu = IF(
    @idx_tickets_fu_cnt = 0,
    'ALTER TABLE `tickets` ADD INDEX `idx_tickets_follow_up` (`follow_up_status`, `follow_up_at`)',
    'SELECT 1'
);
PREPARE stmt_idx_tickets_fu FROM @sql_idx_tickets_fu; EXECUTE stmt_idx_tickets_fu; DEALLOCATE PREPARE stmt_idx_tickets_fu;

-- ----------------------------------------------------------------------------
-- 3. Standard-Konfiguration für Ticket-Wiedervorlagen in system_settings (idempotent)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('ticket.follow_up.enabled', '1', 'Wiedervorlagen für Tickets aktiviert (0/1, F-122)'),
('ticket.follow_up.default_time', '09:00', 'Standard-Uhrzeit (HH:MM) für neue Ticket-Wiedervorlagen (F-122)'),
('ticket.follow_up.default_auto_resume', '1', 'Standard: Bei Fälligkeit Warten-Status still auf In Bearbeitung setzen (0/1, F-122)'),
('ticket.follow_up.default_cancel_on_reply', '1', 'Standard: Bei eingehender Kunden-/Drittantwort Wiedervorlage automatisch aufheben (0/1, F-122)'),
('ticket.follow_up.mandatory_on_pending', '0', 'Optional: Wiedervorlage beim Wechsel auf Warten verpflichtend erzwingen (0/1, F-122)');

SET FOREIGN_KEY_CHECKS = 1;
