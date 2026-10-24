-- ============================================================================
-- Migration: 017_ticket_email_communication.sql
-- Beschreibung: Outbound Ticket-Mailing an Melder & Dritte sowie Inbound Reply-Threading
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_emails (Protokollierung aller ein- und ausgehenden E-Mails pro Ticket)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_emails` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL COMMENT 'Zugehöriges Ticket (FK tickets)',
    `comment_id` INT UNSIGNED NULL COMMENT 'Verknüpfter Verlaufseintrag (FK ticket_comments)',
    `direction` VARCHAR(20) NOT NULL COMMENT 'Backed Enum EmailDirection: outbound, inbound',
    `recipient_type` VARCHAR(30) NOT NULL DEFAULT 'requester' COMMENT 'Backed Enum EmailRecipientType: requester, third_party',
    `sender_email` VARCHAR(191) NOT NULL COMMENT 'Absenderadresse (bei Outbound: Center-Adresse; bei Inbound: Melder/Dritter)',
    `sender_name` VARCHAR(150) NULL COMMENT 'Anzeigename des Absenders',
    `recipient_email` VARCHAR(191) NOT NULL COMMENT 'Primäre Empfängeradresse',
    `recipient_name` VARCHAR(150) NULL COMMENT 'Anzeigename des Empfängers',
    `cc_emails` TEXT NULL COMMENT 'JSON-Array oder kommagetrennte Liste zusätzlicher CC-Empfänger',
    `subject` VARCHAR(255) NOT NULL COMMENT 'Vollständiger Betreff inkl. [INC-...] Tag',
    `body_text` MEDIUMTEXT NOT NULL COMMENT 'Reiner Textkörper der E-Mail',
    `body_html` MEDIUMTEXT NULL COMMENT 'Optionaler HTML-Body',
    `message_id` VARCHAR(191) NOT NULL UNIQUE COMMENT 'RFC-5322 Message-ID zur Thread-Identifikation',
    `in_reply_to` VARCHAR(191) NULL COMMENT 'Message-ID der vorherigen Nachricht im Thread',
    `references_header` TEXT NULL COMMENT 'Verkettete Referenz-Message-IDs',
    `mail_account_id` INT UNSIGNED NULL COMMENT 'Verwendetes Mail-Konto (FK mail_accounts)',
    `service_center_id` INT UNSIGNED NOT NULL COMMENT 'Zuständiges Service-Center (FK service_centers)',
    `created_by_user_id` INT UNSIGNED NULL COMMENT 'Erstellender Agent bei Outbound, NULL/System bei Inbound',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_te_ticket` (`ticket_id`),
    INDEX `idx_te_in_reply_to` (`in_reply_to`),
    INDEX `idx_te_recipient` (`recipient_email`),
    INDEX `idx_te_created_at` (`created_at`),
    CONSTRAINT `fk_te_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_te_comment` FOREIGN KEY (`comment_id`) REFERENCES `ticket_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_te_mail_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_te_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_te_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung der Tabelle ticket_comments um E-Mail-Herkunfts-Metadaten
-- ----------------------------------------------------------------------------
SET @col_tc_is_email_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_comments' AND column_name = 'is_email'
);

SET @sql_tc_is_email = IF(
    @col_tc_is_email_exists = 0,
    'ALTER TABLE `ticket_comments` 
     ADD COLUMN `is_email` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_internal`,
     ADD COLUMN `email_id` BIGINT UNSIGNED NULL AFTER `is_email`,
     ADD CONSTRAINT `fk_tc_email` FOREIGN KEY (`email_id`) REFERENCES `ticket_emails` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;',
    'SELECT "Spalte is_email existiert bereits";'
);
PREPARE stmt_tc_is_email FROM @sql_tc_is_email;
EXECUTE stmt_tc_is_email;
DEALLOCATE PREPARE stmt_tc_is_email;

-- ----------------------------------------------------------------------------
-- 3. Neue Permission: ticket.email.send
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('ticket.email.send', 'ticket', 'Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte.')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- Rollen-Zuweisung für admin, teamlead, agent
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.slug IN ('admin', 'teamlead', 'agent')
  AND p.slug = 'ticket.email.send';

SET FOREIGN_KEY_CHECKS = 1;
