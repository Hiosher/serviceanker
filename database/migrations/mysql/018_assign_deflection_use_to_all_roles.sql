-- ============================================================================
-- Migration: 018_assign_deflection_use_to_all_roles.sql
-- Beschreibung: Weist die Berechtigung deflection.use standardmäßig allen Rollen zu
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Sicherstellen, dass die Berechtigung deflection.use existiert
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('deflection.use', 'deflection', 'Intelligente Einstiegssuche und Ticket-Deflection nutzen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- Alle existierenden Rollen erhalten standardmäßig die Berechtigung deflection.use
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE p.`slug` = 'deflection.use';

SET FOREIGN_KEY_CHECKS = 1;
