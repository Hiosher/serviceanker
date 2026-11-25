-- ============================================================================
-- Migration: 009_extend_rbac_and_user_management.sql
-- Beschreibung: Erweiterung der Rollen-Tabelle um Custom-Role-Flags & Basistyp
--               sowie Erweiterung der Benutzer-Tabelle um auth_source und Deaktivierung
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: roles (Schutz von Systemrollen & ITIL-Basistyp)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('roles', 'is_system') IS NULL
    ALTER TABLE [roles] ADD [is_system] BIT NOT NULL DEFAULT 0;

IF COL_LENGTH('roles', 'base_role') IS NULL
    ALTER TABLE [roles] ADD [base_role] NVARCHAR(50) NOT NULL DEFAULT 'requester';

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('roles') AND name = 'idx_roles_system')
    CREATE INDEX [idx_roles_system] ON [roles] ([is_system]);

-- Bestehende 6 Standardrollen als geschützte Systemrollen markieren
UPDATE [roles] SET [is_system] = 1, [base_role] = [slug] WHERE [slug] IN ('requester', 'agent', 'teamlead', 'approver', 'revisor', 'admin');

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: users (Vorbereitung auth_source für F-003 & Deaktivierungs-Metadaten)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('users', 'auth_source') IS NULL
    ALTER TABLE [users] ADD [auth_source] NVARCHAR(20) NOT NULL DEFAULT 'local';

IF COL_LENGTH('users', 'deactivated_at') IS NULL
    ALTER TABLE [users] ADD [deactivated_at] DATETIME2 NULL DEFAULT NULL;

IF COL_LENGTH('users', 'deactivated_by_user_id') IS NULL
    ALTER TABLE [users] ADD [deactivated_by_user_id] INT NULL;

IF COL_LENGTH('users', 'must_change_password') IS NULL
    ALTER TABLE [users] ADD [must_change_password] BIT NOT NULL DEFAULT 0;

IF OBJECT_ID(N'[fk_users_deactivated_by]', N'F') IS NULL
    ALTER TABLE [users] ADD CONSTRAINT [fk_users_deactivated_by] FOREIGN KEY ([deactivated_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 3. Neue Berechtigung: role.manage
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'role.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Rollen und Berechtigungs-Matrix verwalten' WHERE [slug] = 'role.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('role.manage', 'admin', N'Rollen und Berechtigungs-Matrix verwalten');

-- role.manage der Admin-Rolle zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] = 'role.manage'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
