-- ============================================================================
-- Migration 109 (MS SQL Server): RBAC-Berechtigung für Web-GUI-Einsicht in System-Logs (F-128)
-- ============================================================================

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'system.logs.view')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('system.logs.view', 'admin', N'System-Logdateien unter storage/logs/ in der Web-GUI einsehen, durchsuchen und redaktiert herunterladen', 1);
END;

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] = 'system.logs.view'
WHERE r.[slug] = 'admin'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
