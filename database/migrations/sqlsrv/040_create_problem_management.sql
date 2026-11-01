-- ============================================================================
-- Migration: 040_create_problem_management.sql (SQL Server)
-- Feature: F-031 - Problem Management & Ursachenanalyse (RCA / Root Cause Analysis)
-- ============================================================================

-- 1. Tabelle für Problem-Tickets
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'problems')
BEGIN
    CREATE TABLE [problems] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [problem_number] NVARCHAR(32) NOT NULL UNIQUE,
        [service_center_id] INT NOT NULL,
        [title] NVARCHAR(255) NOT NULL,
        [description] NVARCHAR(MAX) NOT NULL,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'draft',
        [priority] NVARCHAR(32) NOT NULL DEFAULT 'p3_medium',
        [assigned_user_id] INT NULL,
        [root_cause] NVARCHAR(MAX) NULL,
        [five_whys] NVARCHAR(MAX) NULL,
        [workaround] NVARCHAR(MAX) NULL,
        [workaround_published_at] DATETIME2 NULL,
        [resolution] NVARCHAR(MAX) NULL,
        [resolved_at] DATETIME2 NULL,
        [closed_at] DATETIME2 NULL,
        [kedb_article_id] INT NULL,
        [change_ticket_id] INT NULL,
        [created_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_problem_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]),
        CONSTRAINT [fk_problem_assignee] FOREIGN KEY ([assigned_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_problem_creator] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_problem_kedb] FOREIGN KEY ([kedb_article_id]) REFERENCES [known_errors] ([id]),
        CONSTRAINT [fk_problem_change] FOREIGN KEY ([change_ticket_id]) REFERENCES [tickets] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_problems_status' AND object_id = OBJECT_ID(N'[problems]'))
BEGIN
    CREATE INDEX [idx_problems_status] ON [problems] ([status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_problems_sc' AND object_id = OBJECT_ID(N'[problems]'))
BEGIN
    CREATE INDEX [idx_problems_sc] ON [problems] ([service_center_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_problems_assignee' AND object_id = OBJECT_ID(N'[problems]'))
BEGIN
    CREATE INDEX [idx_problems_assignee] ON [problems] ([assigned_user_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_problems_created_at' AND object_id = OBJECT_ID(N'[problems]'))
BEGIN
    CREATE INDEX [idx_problems_created_at] ON [problems] ([created_at]);
END;

-- 2. Verknüpfungstabelle n:m zwischen Incidents und Problems
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'problem_incident_links')
BEGIN
    CREATE TABLE [problem_incident_links] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [problem_id] INT NOT NULL,
        [incident_id] INT NOT NULL,
        [linked_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_pil_problem] FOREIGN KEY ([problem_id]) REFERENCES [problems] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_pil_incident] FOREIGN KEY ([incident_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_pil_user] FOREIGN KEY ([linked_by_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [uk_problem_incident] UNIQUE ([problem_id], [incident_id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_pil_incident' AND object_id = OBJECT_ID(N'[problem_incident_links]'))
BEGIN
    CREATE INDEX [idx_pil_incident] ON [problem_incident_links] ([incident_id]);
END;

-- 3. Verknüpfungstabelle zwischen Problems und CMDB-Assets
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'problem_asset_links')
BEGIN
    CREATE TABLE [problem_asset_links] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [problem_id] INT NOT NULL,
        [ci_item_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_pal_problem] FOREIGN KEY ([problem_id]) REFERENCES [problems] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_pal_asset] FOREIGN KEY ([ci_item_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [uk_problem_asset] UNIQUE ([problem_id], [ci_item_id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_pal_asset' AND object_id = OBJECT_ID(N'[problem_asset_links]'))
BEGIN
    CREATE INDEX [idx_pal_asset] ON [problem_asset_links] ([ci_item_id]);
END;

-- 4. Modul-Setting
IF NOT EXISTS (SELECT * FROM [system_settings] WHERE [setting_key] = 'module.problem_management.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('module.problem_management.enabled', '1', 'Problem Management & Ursachenanalyse (RCA)');
END;

-- 5. Berechtigungen
INSERT INTO [permissions] ([slug], [module], [description])
SELECT v.[slug], v.[module], v.[description]
FROM (VALUES
    ('problem.view', 'problem', 'Problem-Tickets und Ursachenanalysen einsehen'),
    ('problem.create', 'problem', 'Neue Problem-Tickets erstellen'),
    ('problem.edit', 'problem', 'Problem-Tickets und RCA bearbeiten'),
    ('problem.broadcast', 'problem', 'Workaround an verknüpfte Incidents verteilen'),
    ('problem.link_incident', 'problem', 'Incidents mit Problems verknüpfen und lösen'),
    ('problem.close', 'problem', 'Problem-Tickets schließen'),
    ('problem.manage', 'problem', 'Problem-Management vollumfänglich verwalten'),
    ('problem.delete', 'problem', 'Problem-Tickets unwiderruflich löschen')
) AS v([slug], [module], [description])
WHERE NOT EXISTS (SELECT 1 FROM [permissions] p WHERE p.[slug] = v.[slug]);

-- 6. Berechtigungen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close', 'problem.manage', 'problem.delete'
)
AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close'
)
AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast', 'problem.link_incident'
)
AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN ('problem.view')
AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
