-- ============================================================================
-- Migration: 003_create_sla_and_holidays.sql
-- Beschreibung: Meilenstein 3 – ITIL-Logik & Automatisierung
-- Enthält: SLA-Profile, Geschäftszeiten, Feiertagskalender, SLA-Pause-Tracking,
--          Ticket-SLA-Felder, Regel-Routing, Sub-Tasks, SMTP-Mail-Queue & IMAP-Ingest-Log
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: sla_profiles (Geschäftszeiten, Reaktions- & Lösungszeiten je Priorität)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sla_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(60) NOT NULL UNIQUE COMMENT 'Technischer Bezeichner, z.B. sla-p1-24x7, sla-p2-business',
    `name` VARCHAR(120) NOT NULL COMMENT 'Anzeigename des SLA-Profils',
    `priority` VARCHAR(30) NOT NULL UNIQUE COMMENT 'Zugeordnete Priorität: p1_critical, p2_high, p3_medium, p4_low',
    `response_time_minutes` INT UNSIGNED NOT NULL COMMENT 'Netto-Zielzeit bis zur Erstreaktion in Geschäftsminuten',
    `resolution_time_minutes` INT UNSIGNED NOT NULL COMMENT 'Netto-Zielzeit bis zur Lösung in Geschäftsminuten',
    `warning_threshold_percent` TINYINT UNSIGNED NOT NULL DEFAULT 80 COMMENT 'Vorwarnstufe in Prozent (z.B. 80%)',
    `timezone` VARCHAR(64) NOT NULL DEFAULT 'Europe/Berlin' COMMENT 'Service-Zeitzone für Geschäftszeiten und Feiertage',
    `calendar_code` VARCHAR(30) NOT NULL DEFAULT 'DE-BUND' COMMENT 'Referenz auf den regionalen Feiertagskalender',
    `is_24x7` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = 24/7 Service ohne Wochenend-/Feiertagsunterbrechung',
    `business_days` JSON NOT NULL COMMENT 'Aktive ISO-Wochentage als Array [1,2,3,4,5] (1=Mo bis 7=So)',
    `work_start_time` TIME NOT NULL DEFAULT '08:00:00' COMMENT 'Täglicher Beginn der Servicezeit',
    `work_end_time` TIME NOT NULL DEFAULT '17:00:00' COMMENT 'Tägliches Ende der Servicezeit',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sla_priority` (`priority`),
    INDEX `idx_sla_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: holidays (Regionale Feiertagskalender für Netto-SLA-Berechnung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `holidays` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `calendar_code` VARCHAR(30) NOT NULL DEFAULT 'DE-BUND' COMMENT 'Regionscode, z.B. DE-BUND, DE-BE, DE-BY',
    `holiday_date` DATE NOT NULL COMMENT 'Datum des Feiertags (YYYY-MM-DD)',
    `name` VARCHAR(120) NOT NULL COMMENT 'Bezeichnung des Feiertags',
    `is_half_day` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Halber Arbeitstag (z.B. Heiligabend / Silvester)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_holidays_calendar_date` (`calendar_code`, `holiday_date`),
    INDEX `idx_holidays_date` (`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der Tabelle: tickets (SLA-Zuweisung, Fristen & E-Mail-Thread-ID)
-- ----------------------------------------------------------------------------
ALTER TABLE `tickets`
    ADD COLUMN `sla_profile_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Zugewiesenes SLA-Profil (FK sla_profiles.id)' AFTER `priority`,
    ADD COLUMN `first_response_due_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Netto-SLA-Frist für Erstreaktion (UTC)' AFTER `version`,
    ADD COLUMN `first_responded_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitpunkt der tatsächlichen Erstreaktion (UTC)' AFTER `first_response_due_at`,
    ADD COLUMN `resolution_due_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Dynamische Netto-SLA-Lösungsfrist inkl. Pausenverschiebung (UTC)' AFTER `first_responded_at`,
    ADD COLUMN `sla_paused_seconds` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Kumulierte Netto-Pausenzeit in Geschäftssekunden' AFTER `resolution_due_at`,
    ADD COLUMN `sla_warning_sent_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitstempel der versendeten SLA-Vorwarnung (Idempotenz)' AFTER `sla_paused_seconds`,
    ADD COLUMN `sla_breached_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitstempel des SLA-Bruchs (Idempotenz & KPI)' AFTER `sla_warning_sent_at`,
    ADD COLUMN `external_message_id` VARCHAR(255) NULL DEFAULT NULL COMMENT 'RFC-5322 Message-ID für IMAP-Thread-Matching' AFTER `sla_breached_at`,
    ADD INDEX `idx_tickets_sla_due` (`status`, `resolution_due_at`),
    ADD INDEX `idx_tickets_ext_msgid` (`external_message_id`),
    ADD CONSTRAINT `fk_tickets_sla_profile` FOREIGN KEY (`sla_profile_id`) REFERENCES `sla_profiles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: sla_pauses (SLA-Pause-Tracking nach dem Stop-Watch-Prinzip)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sla_pauses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `pause_status` VARCHAR(40) NOT NULL COMMENT 'pending_customer oder pending_vendor',
    `reason` VARCHAR(255) NULL COMMENT 'Begründung / Rückfrage für das Pausieren der SLA-Uhr',
    `started_at` TIMESTAMP NOT NULL COMMENT 'Beginn der SLA-Pause in UTC',
    `ended_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Ende der SLA-Pause in UTC (NULL = aktuell aktiv pausiert)',
    `net_paused_seconds` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Berechnete Netto-Geschäftssekunden dieser Pause',
    `created_by_user_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sla_pauses_ticket` (`ticket_id`, `ended_at`),
    CONSTRAINT `fk_sla_pauses_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sla_pauses_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: routing_rules (Event-gesteuerte Regel-Engine für Routing & Sub-Tasks)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `routing_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL COMMENT 'Bezeichnung der Automatisierungsregel',
    `match_category` VARCHAR(100) NULL COMMENT 'Greift bei übereinstimmender Ticket-Kategorie',
    `match_catalog_slug` VARCHAR(100) NULL COMMENT 'Greift bei bestimmtem Service-Katalog-Eintrag',
    `target_agent_id` INT UNSIGNED NULL COMMENT 'Optionaler Standard-Bearbeiter für automatisches Routing',
    `subtask_templates` JSON NULL COMMENT 'Array automatisch zu erzeugender Teilaufgaben [{title, assigned_group}]',
    `priority_order` INT UNSIGNED NOT NULL DEFAULT 10,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_routing_active_order` (`is_active`, `priority_order`),
    CONSTRAINT `fk_routing_agent` FOREIGN KEY (`target_agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: ticket_subtasks (Parallele Teilaufgaben aus Workflow-Automatisierung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_subtasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `assigned_group` VARCHAR(100) NOT NULL COMMENT 'Verantwortliche Fachgruppe, z.B. IAM, Workplace, Network Security',
    `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_by_user_id` INT UNSIGNED NULL,
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_subtasks_ticket` (`ticket_id`, `is_completed`),
    CONSTRAINT `fk_subtasks_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_subtasks_completed_by` FOREIGN KEY (`completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabelle: mail_queue (Asynchrone SMTP-Versand-Warteschlange gemäß Regel 7)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mail_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NULL,
    `recipient_email` VARCHAR(191) NOT NULL,
    `recipient_name` VARCHAR(150) NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body_text` TEXT NOT NULL,
    `event_name` VARCHAR(100) NOT NULL COMMENT 'Auslöser: ticket.created, ticket.status_changed, sla.warning, sla.breached',
    `message_id_header` VARCHAR(255) NOT NULL UNIQUE COMMENT 'Eindeutige RFC-5322 Message-ID für Threading & Idempotenz',
    `in_reply_to_header` VARCHAR(255) NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'queued' COMMENT 'queued, sending, sent, failed',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
    `last_error` TEXT NULL,
    `scheduled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `sent_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_mail_queue_dispatch` (`status`, `scheduled_at`),
    INDEX `idx_mail_queue_ticket` (`ticket_id`),
    CONSTRAINT `fk_mail_queue_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Tabelle: mail_ingest_logs (IMAP-Import-Audit, Duplikatschutz & Rate-Limiting)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mail_ingest_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `message_id` VARCHAR(255) NOT NULL UNIQUE COMMENT 'RFC-5322 Message-ID der eingehenden E-Mail',
    `in_reply_to` VARCHAR(255) NULL,
    `sender_email` VARCHAR(191) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `ticket_id` INT UNSIGNED NULL,
    `action_taken` VARCHAR(40) NOT NULL COMMENT 'ticket_created, comment_added, suppressed_loop_header, suppressed_rate_limit, ignored_duplicate',
    `suppression_reason` VARCHAR(255) NULL,
    `processed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ingest_sender_rate` (`sender_email`, `processed_at`),
    INDEX `idx_ingest_ticket` (`ticket_id`),
    CONSTRAINT `fk_ingest_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
