-- ============================================================================
-- Migration: 047_extend_approvals_with_positions_groups_and_deputies.sql (SQL Server)
-- Feature: F-039 - Erweiterte Genehmiger-Quellen & Stellvertreter-Regelung
-- ============================================================================

-- 1. Spalten in ticket_approvals ergänzen
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'approver_source')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [approver_source] NVARCHAR(30) NOT NULL DEFAULT 'role';
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'deputy_user_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [deputy_user_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'decided_by_user_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [decided_by_user_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'position_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [position_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'custom_group_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [custom_group_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'ldap_group_name')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [ldap_group_name] NVARCHAR(150) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_appr_deputy' AND object_id = OBJECT_ID('ticket_approvals'))
BEGIN
    CREATE INDEX [idx_appr_deputy] ON [ticket_approvals] ([deputy_user_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_appr_position' AND object_id = OBJECT_ID('ticket_approvals'))
BEGIN
    CREATE INDEX [idx_appr_position] ON [ticket_approvals] ([position_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_appr_custom_group' AND object_id = OBJECT_ID('ticket_approvals'))
BEGIN
    CREATE INDEX [idx_appr_custom_group] ON [ticket_approvals] ([custom_group_id]);
END;

-- 2. Tabelle für Benutzer-Stellvertreter (user_deputies)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_deputies')
BEGIN
    CREATE TABLE [user_deputies] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [user_id] INT NOT NULL,
        [deputy_user_id] INT NOT NULL,
        [valid_from] DATE NULL,
        [valid_until] DATE NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uniq_user_deputy] UNIQUE ([user_id], [deputy_user_id]),
        CONSTRAINT [fk_ud_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT [fk_ud_deputy] FOREIGN KEY ([deputy_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_deputy_user' AND object_id = OBJECT_ID('user_deputies'))
BEGIN
    CREATE INDEX [idx_deputy_user] ON [user_deputies] ([deputy_user_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_user_deputy_active' AND object_id = OBJECT_ID('user_deputies'))
BEGIN
    CREATE INDEX [idx_user_deputy_active] ON [user_deputies] ([user_id], [is_active]);
END;

-- 3. RBAC-Berechtigung für Stellvertreter-Verwaltung
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'user.deputies.manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('user.deputies.manage', 'ticketing', 'Eigene Stellvertreter für Freigaben und Genehmigungsworkflows verwalten');
END;

-- Berechtigung allen relevanten Rollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] = 'user.deputies.manage'
  AND r.[slug] IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );

