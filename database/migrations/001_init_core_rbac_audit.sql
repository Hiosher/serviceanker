-- ============================================================================
-- Migration: 001_init_core_rbac_audit.sql
-- Beschreibung: Initialisiert das Fundament für ServiceAnker (Meilenstein 1)
-- Enthält: Rollen, Berechtigungen (RBAC), Benutzer (inkl. DSGVO-Flags) & Audit-Log
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: roles (Die 6 festen ITIL-Systemrollen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Technischer Bezeichner: requester, agent, teamlead, approver, revisor, admin',
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename der Rolle',
    `description` VARCHAR(255) NULL COMMENT 'Kurzbeschreibung der Kompetenzen',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: permissions (Feingranulare Berechtigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Format: modul.aktion, z.B. ticket.create, audit.view',
    `module` VARCHAR(50) NOT NULL COMMENT 'Gruppierung für Admin-UI: ticket, cmdb, sla, admin, audit',
    `description` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: role_permissions (Zuweisung Rolle <-> Berechtigung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: users (Benutzerkonten inkl. Brute-Force-Schutz & DSGVO-Flags)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_id` INT UNSIGNED NOT NULL,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL COMMENT 'Argon2id oder Bcrypt Hash',
    `first_name` VARCHAR(100) NOT NULL,
    `last_name` VARCHAR(100) NOT NULL,
    `department` VARCHAR(100) NULL COMMENT 'Abteilung / Kostenstelle für Service Requests',
    `phone` VARCHAR(50) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = Deaktiviert (Login gesperrt, Historie bleibt)',
    `is_anonymized` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Personenbezogene Daten durch DSGVO-Job pseudonymisiert',
    `anonymized_at` TIMESTAMP NULL DEFAULT NULL,
    `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitstempel bis wann das Konto nach Fehlversuchen gesperrt ist',
    `last_login_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_role` (`role_id`),
    INDEX `idx_users_active_anon` (`is_active`, `is_anonymized`),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: audit_logs (Revisionssicherer Append-Only Audit-Trail)
-- WICHTIG: Kein ON DELETE CASCADE auf actor_user_id, damit Logs niemals
--          automatisch verschwinden. Millisekunden-Präzision TIMESTAMP(3).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `actor_user_id` INT UNSIGNED NULL COMMENT 'NULL bei System-, CLI- oder Cronjob-Aktionen',
    `entity_type` VARCHAR(50) NOT NULL COMMENT 'z.B. user, role, ticket, sla, asset, auth',
    `entity_id` INT UNSIGNED NOT NULL COMMENT 'Primärschlüssel des betroffenen Datensatzes',
    `action` VARCHAR(50) NOT NULL COMMENT 'z.B. created, updated, status_changed, login_failed, anonymized',
    `old_values` JSON NULL COMMENT 'Vorheriger Zustand (nur geänderte Felder)',
    `new_values` JSON NULL COMMENT 'Neuer Zustand (nur geänderte Felder)',
    `ip_address` VARCHAR(45) NULL COMMENT 'IPv4 oder IPv6',
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
    INDEX `idx_audit_actor` (`actor_user_id`),
    INDEX `idx_audit_action` (`action`),
    INDEX `idx_audit_created` (`created_at`),
    CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
