-- ============================================================================
-- Migration: 042_create_canned_responses_and_macros.sql (SQL Server)
-- Feature: F-032 - Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros
-- ============================================================================

-- 1. Tabelle für Textbausteine (Canned Responses)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'canned_responses')
BEGIN
    CREATE TABLE [canned_responses] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [service_center_id] INT NULL,
        [category] NVARCHAR(64) NOT NULL DEFAULT 'Allgemein',
        [title] NVARCHAR(150) NOT NULL,
        [shortcut] NVARCHAR(32) NULL,
        [content] NVARCHAR(MAX) NOT NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_cr_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_cr_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'uk_cr_shortcut' AND object_id = OBJECT_ID(N'[canned_responses]'))
BEGIN
    CREATE UNIQUE INDEX [uk_cr_shortcut] ON [canned_responses] ([shortcut]) WHERE [shortcut] IS NOT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_cr_sc_active' AND object_id = OBJECT_ID(N'[canned_responses]'))
BEGIN
    CREATE INDEX [idx_cr_sc_active] ON [canned_responses] ([service_center_id], [is_active]);
END;

-- 2. Tabelle für Aktions-Makros
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ticket_macros')
BEGIN
    CREATE TABLE [ticket_macros] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [service_center_id] INT NULL,
        [name] NVARCHAR(150) NOT NULL,
        [description] NVARCHAR(255) NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_macro_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_macro_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_macro_sc_active' AND object_id = OBJECT_ID(N'[ticket_macros]'))
BEGIN
    CREATE INDEX [idx_macro_sc_active] ON [ticket_macros] ([service_center_id], [is_active]);
END;

-- 3. Tabelle für Einzelschritte eines Makros
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ticket_macro_actions')
BEGIN
    CREATE TABLE [ticket_macro_actions] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [macro_id] INT NOT NULL,
        [action_type] NVARCHAR(64) NOT NULL,
        [action_value] NVARCHAR(MAX) NOT NULL,
        [sort_order] SMALLINT NOT NULL DEFAULT 0,
        CONSTRAINT [fk_tma_macro] FOREIGN KEY ([macro_id]) REFERENCES [ticket_macros] ([id]) ON DELETE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tma_macro_order' AND object_id = OBJECT_ID(N'[ticket_macro_actions]'))
BEGIN
    CREATE INDEX [idx_tma_macro_order] ON [ticket_macro_actions] ([macro_id], [sort_order]);
END;

-- 4. Modul-Setting
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'module.canned_responses_macros.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('module.canned_responses_macros.enabled', '1', 'Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros');
END;

-- 5. Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('canned_response.view', 'canned_responses_macros', 'Textbausteine (Canned Responses) einsehen'),
    ('canned_response.use', 'canned_responses_macros', 'Textbausteine im Ticket-Editor und E-Mail-Composer verwenden'),
    ('canned_response.manage', 'canned_responses_macros', 'Textbausteine erstellen, bearbeiten und löschen'),
    ('macro.view', 'canned_responses_macros', '1-Klick-Aktions-Makros und deren Aktionsketten einsehen'),
    ('macro.use', 'canned_responses_macros', '1-Klick-Aktions-Makros auf Tickets ausführen'),
    ('macro.manage', 'canned_responses_macros', '1-Klick-Aktions-Makros erstellen, bearbeiten und löschen')
) AS source ([slug], [module], [description])
ON (target.[slug] = source.[slug])
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description])
    VALUES (source.[slug], source.[module], source.[description]);

-- 6. Berechtigungen den Rollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'canned_response.view', 'canned_response.use',
    'macro.view', 'macro.use'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'canned_response.view', 'macro.view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

