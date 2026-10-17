-- ============================================================================
-- Migration: 004_create_cmdb_and_approvals.sql
-- Beschreibung: Meilenstein 4 – CMDB, CI-Abhängigkeiten, Ticket-Asset-Verknüpfung,
--               mehrstufige Approvals, Problem Management (KEDB) & Knowledge Base
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: configuration_items (CMDB Basis-Assets)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuration_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'Eindeutiger Bezeichner, z.B. CI-SRV-001',
    `name` VARCHAR(255) NOT NULL COMMENT 'Name / Hostname des Configuration Items',
    `type` VARCHAR(40) NOT NULL COMMENT 'CiType: server, workstation, network, software, cloud_service, database',
    `status` VARCHAR(40) NOT NULL DEFAULT 'operational' COMMENT 'CiStatus: operational, degraded, maintenance, decommissioned',
    `owner_id` INT UNSIGNED NULL COMMENT 'Verantwortlicher / Asset Owner (FK users.id)',
    `location` VARCHAR(150) NULL COMMENT 'Standort / RZ / Raum',
    `ip_address` VARCHAR(45) NULL COMMENT 'IPv4 / IPv6 Adresse',
    `attributes` JSON NULL COMMENT 'Spezifische technische Attribute (CPU, RAM, OS, Lizenzschlüssel)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ci_type` (`type`),
    INDEX `idx_ci_status` (`status`),
    INDEX `idx_ci_owner` (`owner_id`),
    CONSTRAINT `fk_ci_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ci_relationships (Topologie & Abhängigkeiten zwischen CIs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ci_relationships` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_ci_id` INT UNSIGNED NOT NULL COMMENT 'Übergeordnetes CI (z.B. Host-Server)',
    `child_ci_id` INT UNSIGNED NOT NULL COMMENT 'Untergeordnetes CI (z.B. Web-Applikation)',
    `relation_type` VARCHAR(40) NOT NULL COMMENT 'CiRelationType: depends_on, connects_to, runs_on, installed_on, backup_of',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ci_relationship` (`parent_ci_id`, `child_ci_id`, `relation_type`),
    INDEX `idx_rel_parent` (`parent_ci_id`),
    INDEX `idx_rel_child` (`child_ci_id`),
    CONSTRAINT `fk_rel_parent` FOREIGN KEY (`parent_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rel_child` FOREIGN KEY (`child_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: ticket_asset_links (Verknüpfung Ticket <-> CI für Root Cause Analysis)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_asset_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `impact_type` VARCHAR(40) NOT NULL DEFAULT 'affected' COMMENT 'affected, caused_by, resolves',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_ci` (`ticket_id`, `ci_id`),
    INDEX `idx_link_ticket` (`ticket_id`),
    INDEX `idx_link_ci` (`ci_id`),
    CONSTRAINT `fk_tal_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_tal_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_approvals (Mehrstufige Genehmigungsworkflows für Requests & Changes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_approvals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `step_number` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = Stufe 1 (z.B. Teamlead), 2 = Stufe 2 (z.B. CAB/Security)',
    `approver_id` INT UNSIGNED NULL COMMENT 'Konkreter Benutzer (FK users.id) oder NULL bei Rollenzuweisung',
    `role_slug` VARCHAR(50) NOT NULL DEFAULT 'approver' COMMENT 'Rollenbezeichner für Berechtigung',
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending' COMMENT 'ApprovalStatus: pending, approved, rejected',
    `comment` TEXT NULL COMMENT 'Begründung der Freigabe oder Ablehnung',
    `decided_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_appr_ticket` (`ticket_id`),
    INDEX `idx_appr_status` (`status`),
    INDEX `idx_appr_step` (`step_number`),
    CONSTRAINT `fk_appr_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_appr_user` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: known_errors (Problem Management: KEDB - Known Error Database)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `known_errors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `kedb_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'z.B. KEDB-2026-0001',
    `problem_ticket_id` INT UNSIGNED NULL COMMENT 'Zugehöriges Problem-Ticket (FK tickets.id)',
    `title` VARCHAR(255) NOT NULL,
    `root_cause` TEXT NOT NULL COMMENT 'Identifizierte Ursache',
    `workaround` TEXT NOT NULL COMMENT 'Dokumentierte Übergangslösung zur schnellen Entstörung',
    `status` VARCHAR(40) NOT NULL DEFAULT 'workaround_available' COMMENT 'KedbStatus: open, workaround_available, permanently_fixed, closed',
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_kedb_problem` (`problem_ticket_id`),
    INDEX `idx_kedb_status` (`status`),
    CONSTRAINT `fk_kedb_problem` FOREIGN KEY (`problem_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_kedb_author` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: kb_articles (Wissensdatenbank für Self-Service & Ticket Deflection)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `kb_articles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `category` VARCHAR(100) NOT NULL,
    `content` TEXT NOT NULL COMMENT 'Problembeschreibung / Anleitung',
    `solution` TEXT NULL COMMENT 'Konkrete Schritt-für-Schritt-Lösung',
    `is_public` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Für Requester im Self-Service sichtbar',
    `author_id` INT UNSIGNED NOT NULL,
    `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `helpful_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_kb_category` (`category`),
    INDEX `idx_kb_public` (`is_public`),
    FULLTEXT INDEX `idx_kb_search` (`title`, `content`),
    CONSTRAINT `fk_kb_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
