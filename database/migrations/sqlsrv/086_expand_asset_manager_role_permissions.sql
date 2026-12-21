-- ============================================================================
-- Migration 086 (MS SQL Server): Vollständiger RBAC-Ausbau der Rolle asset_manager (F-092)
-- ============================================================================

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id] FROM [roles] r CROSS JOIN [permissions] p
WHERE r.[slug] = N'asset_manager'
  AND p.[slug] IN (
      N'cmdb.topology_view',
      N'cmdb.baseline_manage',
      N'cmdb.drift_view',
      N'cmdb.drift_manage',
      N'cmdb.external.sync',
      N'cmdb.external.resolve_conflicts',
      N'contract.view',
      N'contract.create',
      N'contract.edit',
      N'contract.manage',
      N'license.view',
      N'license.assign',
      N'license.manage',
      N'asset.dispose',
      N'data.cmdb.import',
      N'data.cmdb.export',
      N'data.history.view',
      N'procurement.transition',
      N'vulnerability.view',
      N'deflection.use',
      N'search.global',
      N'kb.view',
      N'ticket.create',
      N'ticket.view.own',
      N'user.self_mfa',
      N'user.notifications.manage',
      N'user.deputies.manage',
      N'user.quick_links.manage'
  )
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
