-- ----------------------------------------------------------------------------
-- ServiceAnker Migration 058: Neue RBAC-Berechtigung procurement.gate.assign
-- Erlaubt Administratoren und Prozessmanagern, Prüf-Gates frei zuzuweisen/umzuhängen.
-- ----------------------------------------------------------------------------

INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('procurement.gate.assign', 'app_procurement', 'Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Stellen, Rollen, Service-Centern oder Benutzern zuweisen oder umhängen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead') AND p.`slug` = 'procurement.gate.assign';
