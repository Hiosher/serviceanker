-- ============================================================================
-- Migration: 029_create_audit_view_ip_permission_and_dual_control.sql (MySQL)
-- Feature: Separates Recht für IP-Sichtbarkeit & technisches Vier-Augen-Prinzip
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Separates Recht für IP-Sichtbarkeit im Audit- und Revisions-Cockpit anlegen
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES ('audit.view_ip', 'audit', 'Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip)')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 2. Tabelle für technische Vier-Augen-Freigabeanträge (Dual Control)
CREATE TABLE IF NOT EXISTS `permission_grant_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `permission_slug` VARCHAR(100) NOT NULL COMMENT 'z.B. audit.view_ip',
    `role_id` INT UNSIGNED NOT NULL COMMENT 'Ziel-Rolle für die Zuweisung',
    `requested_by_user_id` INT UNSIGNED NOT NULL COMMENT 'Antragsteller (Erstes Auge)',
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected, revoked',
    `reason` TEXT NULL COMMENT 'Begründung für die Rechtevergabe',
    `reviewed_by_user_id` INT UNSIGNED NULL COMMENT 'Freigebender Zweitprüfer (Zweites Auge)',
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitpunkt der Entscheidung',
    `review_comment` TEXT NULL COMMENT 'Prüfvermerk des Zweitprüfers',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_pgr_status` (`status`),
    INDEX `idx_pgr_perm_role` (`permission_slug`, `role_id`),
    INDEX `idx_pgr_requester` (`requested_by_user_id`),
    CONSTRAINT `fk_pgr_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_pgr_requester` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_pgr_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
