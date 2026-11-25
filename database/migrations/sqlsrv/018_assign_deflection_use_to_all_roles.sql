-- ============================================================================
-- Migration: 018_assign_deflection_use_to_all_roles.sql
-- Beschreibung: Weist die Berechtigung deflection.use standardmäßig allen Rollen zu
-- ============================================================================

-- Sicherstellen, dass die Berechtigung deflection.use existiert
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'deflection.use')
    UPDATE [permissions] SET [module] = 'deflection', [description] = N'Intelligente Einstiegssuche und Ticket-Deflection nutzen' WHERE [slug] = 'deflection.use';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('deflection.use', 'deflection', N'Intelligente Einstiegssuche und Ticket-Deflection nutzen');

-- Alle existierenden Rollen erhalten standardmäßig die Berechtigung deflection.use
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] = 'deflection.use'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
