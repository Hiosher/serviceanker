-- ============================================================================
-- Migration: 045_create_scim_provisioning.sql (SQL Server)
-- Feature: F-034 - SCIM 2.0 Enterprise Identity Provisioning API (RFC 7643 / RFC 7644)
-- ============================================================================

-- 1. Tabelle für SCIM API-Tokens
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'scim_api_tokens')
BEGIN
    CREATE TABLE [scim_api_tokens] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(100) NOT NULL,
        [token_hash] NVARCHAR(64) NOT NULL UNIQUE,
        [token_prefix] NVARCHAR(16) NOT NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [expires_at] DATETIME2 NULL,
        [last_used_at] DATETIME2 NULL,
        [created_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_scim_token_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id])
    );
END;

-- 2. Tabelle für SCIM Gruppen- und Rollen-Mappings
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'scim_group_mappings')
BEGIN
    CREATE TABLE [scim_group_mappings] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [scim_group_name] NVARCHAR(150) NOT NULL UNIQUE,
        [target_role_id] INT NOT NULL,
        [target_service_center_id] INT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_scim_map_role] FOREIGN KEY ([target_role_id]) REFERENCES [roles] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_scim_map_sc] FOREIGN KEY ([target_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL
    );
END;

-- 3. Erweiterung der users-Tabelle um SCIM External ID
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[users]') AND name = 'scim_external_id')
BEGIN
    ALTER TABLE [users] ADD [scim_external_id] NVARCHAR(191) NULL;
    CREATE UNIQUE INDEX [uk_users_scim_external_id] ON [users] ([scim_external_id]) WHERE [scim_external_id] IS NOT NULL;
END;

-- 4. Modul-Default-Einstellung in system_settings
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'module.scim.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('module.scim.enabled', '0');
END;

-- 5. Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('scim.manage', 'scim', 'SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten'),
    ('scim.view', 'scim', 'SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen')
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
    'scim.manage', 'scim.view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'scim.view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

