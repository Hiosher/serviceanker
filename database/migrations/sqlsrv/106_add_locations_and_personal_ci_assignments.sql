-- ============================================================================
-- Migration: 106_add_locations_and_personal_ci_assignments.sql (MS SQL Server 2017+)
-- Feature: F-126 - Hierarchische Standorte (Standort -> Gebäude -> Etage -> Raum),
--                  Benutzer-Standort & persönliche CI-Zuordnung mit Ausgabehistorie
-- Hinweis: Keine Multiple-Cascade-Paths (Msg 1785): Self-FKs und Benutzer-/Standort-FKs
--          nutzen ON DELETE NO ACTION ON UPDATE NO ACTION.
-- ============================================================================

-- 1. Neue Tabelle: locations
IF OBJECT_ID(N'dbo.locations', N'U') IS NULL
BEGIN
    CREATE TABLE [locations] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [parent_id] INT NULL DEFAULT NULL,
        [type] NVARCHAR(20) NOT NULL,
        [name] NVARCHAR(150) NOT NULL,
        [code] NVARCHAR(50) NULL DEFAULT NULL,
        [description] NVARCHAR(500) NULL DEFAULT NULL,
        [sort_order] INT NOT NULL CONSTRAINT [df_locations_sort_order] DEFAULT 100,
        [is_active] BIT NOT NULL CONSTRAINT [df_locations_is_active] DEFAULT 1,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_locations_created_at] DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL CONSTRAINT [df_locations_updated_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_locations_parent] FOREIGN KEY ([parent_id]) REFERENCES [locations] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_locations_parent' AND object_id = OBJECT_ID(N'[locations]'))
BEGIN
    CREATE INDEX [idx_locations_parent] ON [locations] ([parent_id]);
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_locations_type_active' AND object_id = OBJECT_ID(N'[locations]'))
BEGIN
    CREATE INDEX [idx_locations_type_active] ON [locations] ([type], [is_active]);
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_locations_sort' AND object_id = OBJECT_ID(N'[locations]'))
BEGIN
    CREATE INDEX [idx_locations_sort] ON [locations] ([parent_id], [sort_order], [name]);
END;

-- 2. Erweiterung: configuration_items um location_id und assigned_user_id
IF COL_LENGTH('configuration_items', 'location_id') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [location_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_ci_location_id]', N'F') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD CONSTRAINT [fk_ci_location_id]
        FOREIGN KEY ([location_id])
        REFERENCES [locations]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_location_id' AND object_id = OBJECT_ID(N'[configuration_items]'))
BEGIN
    CREATE INDEX [idx_ci_location_id] ON [configuration_items] ([location_id]);
END;

IF COL_LENGTH('configuration_items', 'assigned_user_id') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [assigned_user_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_ci_assigned_user_id]', N'F') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD CONSTRAINT [fk_ci_assigned_user_id]
        FOREIGN KEY ([assigned_user_id])
        REFERENCES [users]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_assigned_user_id' AND object_id = OBJECT_ID(N'[configuration_items]'))
BEGIN
    CREATE INDEX [idx_ci_assigned_user_id] ON [configuration_items] ([assigned_user_id]);
END;

-- 3. Erweiterung: users um location_id
IF COL_LENGTH('users', 'location_id') IS NULL
BEGIN
    ALTER TABLE [users]
        ADD [location_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_users_location_id]', N'F') IS NULL
BEGIN
    ALTER TABLE [users]
        ADD CONSTRAINT [fk_users_location_id]
        FOREIGN KEY ([location_id])
        REFERENCES [locations]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_users_location_id' AND object_id = OBJECT_ID(N'[users]'))
BEGIN
    CREATE INDEX [idx_users_location_id] ON [users] ([location_id]);
END;

-- 4. Neue Tabelle: ci_user_assignments (Ausgabehistorie am CI)
IF OBJECT_ID(N'dbo.ci_user_assignments', N'U') IS NULL
BEGIN
    CREATE TABLE [ci_user_assignments] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [ci_id] INT NOT NULL,
        [user_id] INT NULL DEFAULT NULL,
        [user_display_name_snapshot] NVARCHAR(200) NOT NULL,
        [assigned_at] DATETIME2 NOT NULL CONSTRAINT [df_ci_assign_assigned_at] DEFAULT SYSUTCDATETIME(),
        [unassigned_at] DATETIME2 NULL DEFAULT NULL,
        [assigned_by_user_id] INT NULL DEFAULT NULL,
        [unassigned_by_user_id] INT NULL DEFAULT NULL,
        [assign_note] NVARCHAR(500) NULL DEFAULT NULL,
        [return_note] NVARCHAR(500) NULL DEFAULT NULL,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_ci_assign_created_at] DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL CONSTRAINT [df_ci_assign_updated_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_ci_assign_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_ci_assign_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_ci_assign_assigned_by] FOREIGN KEY ([assigned_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_ci_assign_unassigned_by] FOREIGN KEY ([unassigned_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_assign_ci_active' AND object_id = OBJECT_ID(N'[ci_user_assignments]'))
BEGIN
    CREATE INDEX [idx_ci_assign_ci_active] ON [ci_user_assignments] ([ci_id], [unassigned_at]);
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_assign_user_active' AND object_id = OBJECT_ID(N'[ci_user_assignments]'))
BEGIN
    CREATE INDEX [idx_ci_assign_user_active] ON [ci_user_assignments] ([user_id], [unassigned_at]);
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_assign_assigned_at' AND object_id = OBJECT_ID(N'[ci_user_assignments]'))
BEGIN
    CREATE INDEX [idx_ci_assign_assigned_at] ON [ci_user_assignments] ([ci_id], [assigned_at]);
END;

-- 5. Erweiterung: cmdb_type_templates um supports_personal_assignment
IF COL_LENGTH('cmdb_type_templates', 'supports_personal_assignment') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [supports_personal_assignment] BIT NOT NULL CONSTRAINT [df_cmdb_tpl_personal_assign] DEFAULT 0;
END;

UPDATE [cmdb_type_templates]
SET [supports_personal_assignment] = 1
WHERE [ci_type] = N'workstation';

-- 6. Neue RBAC-Berechtigungen location.view & location.manage (idempotent)
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'location.view')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('location.view', 'location', N'Standorte, Gebäude, Etagen und Räume einsehen', 0);
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'location.manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('location.manage', 'location', N'Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen', 0);
END;

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] = 'location.view'
WHERE r.[slug] IN ('admin', 'teamlead', 'agent', 'asset_manager', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] = 'location.manage'
WHERE r.[slug] IN ('admin', 'asset_manager')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
