-- ============================================================================
-- Migration: 036_ticket_activity_and_user_reads.sql (MySQL)
-- Feature: F-024 - Ticket-Aktivitätstracking, Antwortindikatoren & Ungelesen-Status
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Spalten in tickets für Aktivitätstracking ergänzen
SET @col_last_act_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'last_activity_at'
);
SET @sql_col_last_act = IF(
    @col_last_act_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `last_activity_at` TIMESTAMP NULL DEFAULT NULL AFTER `updated_at`, ADD COLUMN `last_activity_author_name` VARCHAR(150) NULL DEFAULT NULL AFTER `last_activity_at`, ADD COLUMN `last_activity_is_requester` TINYINT(1) NOT NULL DEFAULT 0 AFTER `last_activity_author_name`, ADD INDEX `idx_tickets_last_activity` (`last_activity_at`), ADD INDEX `idx_tickets_last_req` (`last_activity_is_requester`)',
    'SELECT 1'
);
PREPARE stmt_col_last_act FROM @sql_col_last_act;
EXECUTE stmt_col_last_act;
DEALLOCATE PREPARE stmt_col_last_act;

-- 2. Bestehende Tickets mit letzter bekannter Aktivität initialisieren
UPDATE `tickets`
SET `last_activity_at` = `updated_at`
WHERE `last_activity_at` IS NULL;

-- 3. Tabelle für Ungelesen-Tracking pro Benutzer (Agent/Staff)
CREATE TABLE IF NOT EXISTS `ticket_user_reads` (
    `ticket_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `last_read_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`ticket_id`, `user_id`),
    INDEX `idx_tur_user` (`user_id`),
    CONSTRAINT `fk_tur_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
