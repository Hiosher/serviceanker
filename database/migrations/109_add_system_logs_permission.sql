-- ============================================================================
-- Migration 109: RBAC-Berechtigung für Web-GUI-Einsicht in System-Logs (F-128)
-- ============================================================================
-- Führt die dedizierte, 4AP-pflichtige Berechtigung `system.logs.view` ein und
-- weist sie der Systemrolle `admin` idempotent zu.
-- ============================================================================

INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`)
SELECT 'system.logs.view', 'admin', 'System-Logdateien unter storage/logs/ in der Web-GUI einsehen, durchsuchen und redaktiert herunterladen', 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `slug` = 'system.logs.view'
);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`slug` = 'system.logs.view'
WHERE r.`slug` = 'admin'
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.`role_id` = r.`id` AND rp.`permission_id` = p.`id`
  );
