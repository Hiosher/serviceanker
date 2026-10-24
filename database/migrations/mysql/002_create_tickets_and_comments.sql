-- ============================================================================
-- Migration: 002_create_tickets_and_comments.sql
-- Beschreibung: Ticketing-Kern, dynamischer Service-Katalog, Kommentare,
--               Dateianhänge & Agent Collision Detection (Meilenstein 2)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_catalog_items (Vorlagen für Service Requests inkl. JSON-Schema)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_catalog_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Technischer Bezeichner, z.B. hardware-order, vpn-access',
    `name` VARCHAR(150) NOT NULL COMMENT 'Anzeigename im Self-Service-Katalog',
    `category` VARCHAR(100) NOT NULL COMMENT 'Katalog-Kategorie, z.B. Hardware, Netzwerk & Sicherheit, Zugriff & Identität',
    `description` TEXT NOT NULL COMMENT 'Kurzbeschreibung der Leistung und Voraussetzungen',
    `form_schema` JSON NOT NULL COMMENT 'JSON-Schema der dynamischen Zusatzfelder (Pflichtfelder, Typen, Optionen)',
    `default_impact` VARCHAR(20) NOT NULL DEFAULT 'low',
    `default_urgency` VARCHAR(20) NOT NULL DEFAULT 'medium',
    `default_priority` VARCHAR(30) NOT NULL DEFAULT 'p3_medium',
    `requires_approval` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Vorbereitung für Meilenstein 4 (Approval-Workflows)',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_catalog_category` (`category`),
    INDEX `idx_catalog_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: tickets (Strikte Trennung Incident vs. Service Request, Optimistic Locking)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tickets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'Eindeutige Referenz, z.B. INC-2026-00001 oder SRQ-2026-00001',
    `type` VARCHAR(30) NOT NULL COMMENT 'Backed Enum TicketType: incident, service_request, change, problem',
    `catalog_item_id` INT UNSIGNED NULL COMMENT 'Pflicht bei service_request, NULL bei incident',
    `requester_id` INT UNSIGNED NOT NULL COMMENT 'Melder / Anforderer (FK users.id)',
    `assigned_agent_id` INT UNSIGNED NULL COMMENT 'Aktuell zugewiesener Bearbeiter (FK users.id)',
    `master_ticket_id` INT UNSIGNED NULL COMMENT 'Optionales Master-Ticket für Bündelung (Meilenstein 4)',
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `status` VARCHAR(40) NOT NULL DEFAULT 'new' COMMENT 'Backed Enum TicketStatus: new, assigned, in_progress, pending_customer, pending_vendor, resolved, closed',
    `impact` VARCHAR(20) NOT NULL DEFAULT 'medium' COMMENT 'Backed Enum Impact: low, medium, high, critical',
    `urgency` VARCHAR(20) NOT NULL DEFAULT 'medium' COMMENT 'Backed Enum Urgency: low, medium, high, critical',
    `priority` VARCHAR(30) NOT NULL DEFAULT 'p3_medium' COMMENT 'Backed Enum Priority: p1_critical, p2_high, p3_medium, p4_low',
    `custom_fields` JSON NULL COMMENT 'Dynamische Service-Request-Felder gemäß form_schema des Katalog-Eintrags',
    `resolution_summary` TEXT NULL COMMENT 'Pflichtfeld bei Statuswechsel auf resolved oder closed',
    `version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Zähler für Optimistic Locking bei gleichzeitiger Bearbeitung',
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    `closed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tickets_type_status` (`type`, `status`),
    INDEX `idx_tickets_priority` (`priority`),
    INDEX `idx_tickets_requester` (`requester_id`),
    INDEX `idx_tickets_agent` (`assigned_agent_id`),
    INDEX `idx_tickets_created` (`created_at`),
    FULLTEXT INDEX `ft_tickets_search` (`title`, `description`),
    CONSTRAINT `fk_tickets_catalog` FOREIGN KEY (`catalog_item_id`) REFERENCES `service_catalog_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tickets_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tickets_agent` FOREIGN KEY (`assigned_agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tickets_master` FOREIGN KEY (`master_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: ticket_comments (Öffentliche Kundenkommunikation vs. interne Agenten-Notizen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `body` TEXT NOT NULL,
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = Öffentlich für Melder sichtbar, 1 = Interne Agenten-Notiz',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_comments_ticket` (`ticket_id`, `is_internal`, `created_at`),
    INDEX `idx_comments_author` (`author_id`),
    CONSTRAINT `fk_comments_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_comments_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_attachments (Sicheres Dateianhang-Management außerhalb von public/)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `comment_id` INT UNSIGNED NULL,
    `uploaded_by_user_id` INT UNSIGNED NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL COMMENT 'Originaler Dateiname (nur für Anzeige/Download-Header)',
    `stored_uuid_filename` VARCHAR(100) NOT NULL UNIQUE COMMENT 'UUID-Dateiname unter storage/attachments/',
    `mime_type` VARCHAR(120) NOT NULL COMMENT 'Mittels finfo_file verifizierter MIME-Type',
    `size_bytes` INT UNSIGNED NOT NULL,
    `sha256_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 Prüfsumme der Datei',
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Nur für IT-Staff abrufbar (Teil einer internen Notiz)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_attachments_ticket` (`ticket_id`, `is_internal`),
    INDEX `idx_attachments_comment` (`comment_id`),
    CONSTRAINT `fk_attachments_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_attachments_comment` FOREIGN KEY (`comment_id`) REFERENCES `ticket_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_attachments_uploader` FOREIGN KEY (`uploaded_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: ticket_locks (Agent Collision Detection via Fetch-Heartbeat)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_locks` (
    `ticket_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `mode` VARCHAR(20) NOT NULL DEFAULT 'viewing' COMMENT 'viewing = Betrachtet Ticket, typing = Verfasst Antwort/Statuswechsel',
    `last_heartbeat_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`ticket_id`, `user_id`),
    INDEX `idx_locks_heartbeat` (`ticket_id`, `last_heartbeat_at`),
    CONSTRAINT `fk_locks_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_locks_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
