-- ----------------------------------------------------------------------------
-- ServiceAnker Migration 058 (SQL Server): Neue RBAC-Berechtigung procurement.gate.assign
-- ----------------------------------------------------------------------------

MERGE [permissions] AS target
USING (VALUES
    ('procurement.gate.assign', 'app_procurement', 'Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Stellen, Rollen, Service-Centern oder Benutzern zuweisen oder umhängen')
) AS source ([slug], [module], [description])
ON target.[slug] = source.[slug]
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description]) VALUES (source.[slug], source.[module], source.[description]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead') AND p.[slug] = 'procurement.gate.assign'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
