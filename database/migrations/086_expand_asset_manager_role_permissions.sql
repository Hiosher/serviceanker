-- ============================================================================
-- Migration 086: Vollständiger RBAC-Ausbau der Rolle asset_manager (F-092)
-- Erweitert die Systemrolle asset_manager idempotent um SACM-, SAM-,
-- CMDB-Import/Export-, Procurement-Transition- und Basis-Self-Service-Rechte.
-- ============================================================================

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r CROSS JOIN `permissions` p
WHERE r.`slug` = 'asset_manager'
  AND p.`slug` IN (
      'cmdb.topology_view',
      'cmdb.baseline_manage',
      'cmdb.drift_view',
      'cmdb.drift_manage',
      'cmdb.external.sync',
      'cmdb.external.resolve_conflicts',
      'contract.view',
      'contract.create',
      'contract.edit',
      'contract.manage',
      'license.view',
      'license.assign',
      'license.manage',
      'asset.dispose',
      'data.cmdb.import',
      'data.cmdb.export',
      'data.history.view',
      'procurement.transition',
      'vulnerability.view',
      'deflection.use',
      'search.global',
      'kb.view',
      'ticket.create',
      'ticket.view.own',
      'user.self_mfa',
      'user.notifications.manage',
      'user.deputies.manage',
      'user.quick_links.manage'
  );
