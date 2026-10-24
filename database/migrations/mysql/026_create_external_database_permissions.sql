-- ============================================================================
-- Migration: 026_create_external_database_permissions.sql
-- Beschreibung: Berechtigung für externe Unternehmens-Datenbanken und Live-Migration (F-016)
-- ============================================================================

SET NAMES utf8mb4;

INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES ('admin.database.manage', 'admin', 'Externe Unternehmens-Datenbanken anbinden, Verbindungstests durchführen & Live-Migration starten')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` = 'admin.database.manage'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;
