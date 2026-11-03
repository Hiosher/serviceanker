-- ============================================================================
-- Migration: 048_create_user_quick_links.sql (MySQL)
-- Feature: F-040 - Topbar-Ergonomie: Benutzerdefinierte Schnellzugriffe & Globale Suche
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für benutzerspezifische Schnellzugriffe (Quick-Links / Pins) in der Topbar
CREATE TABLE IF NOT EXISTS `user_quick_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(60) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `icon` VARCHAR(40) NOT NULL DEFAULT 'bookmark',
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_uql_user_sort` (`user_id`, `sort_order`),
    CONSTRAINT `fk_uql_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. RBAC-Berechtigungen für Schnellzugriffe und globale Suche registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('user.quick_links.manage', 'admin', 'Eigene Topbar-Schnellzugriffe anlegen, sortieren und verwalten'),
('search.global', 'admin', 'Modulübergreifende Globale Suche in der Topbar nutzen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 3. Berechtigungen allen ITIL-Standardrollen zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE p.`slug` IN ('user.quick_links.manage', 'search.global')
  AND r.`slug` IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor');

SET FOREIGN_KEY_CHECKS = 1;

