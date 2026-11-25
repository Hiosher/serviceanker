-- ============================================================================
-- Migration: 043_create_contracts_and_licenses.sql (SQL Server)
-- Feature: F-035 - IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)
-- ============================================================================

-- 1. Tabelle für Verträge
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'contracts')
BEGIN
    CREATE TABLE [contracts] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [contract_number] NVARCHAR(64) NOT NULL UNIQUE,
        [title] NVARCHAR(255) NOT NULL,
        [contract_type] NVARCHAR(64) NOT NULL,
        [vendor_name] NVARCHAR(150) NOT NULL,
        [cost_center] NVARCHAR(64) NULL,
        [cost_amount] DECIMAL(12, 2) NULL,
        [cost_interval] NVARCHAR(32) NOT NULL DEFAULT 'yearly',
        [start_date] DATE NOT NULL,
        [end_date] DATE NULL,
        [cancellation_period_days] INT NOT NULL DEFAULT 90,
        [auto_renewal_months] INT NOT NULL DEFAULT 12,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'active',
        [responsible_user_id] INT NOT NULL,
        [notes] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_contract_user] FOREIGN KEY ([responsible_user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_contract_status' AND object_id = OBJECT_ID(N'[contracts]'))
BEGIN
    CREATE INDEX [idx_contract_status] ON [contracts] ([status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_contract_end_date' AND object_id = OBJECT_ID(N'[contracts]'))
BEGIN
    CREATE INDEX [idx_contract_end_date] ON [contracts] ([end_date]);
END;

-- 2. Verknüpfungstabelle zwischen Verträgen und CMDB-Assets
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'contract_asset_links')
BEGIN
    CREATE TABLE [contract_asset_links] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [contract_id] INT NOT NULL,
        [ci_item_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_cal_contract] FOREIGN KEY ([contract_id]) REFERENCES [contracts] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_cal_asset] FOREIGN KEY ([ci_item_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [uk_contract_asset] UNIQUE ([contract_id], [ci_item_id])
    );
END;

-- 3. Tabelle für Software-Lizenzen (Pools)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'software_licenses')
BEGIN
    CREATE TABLE [software_licenses] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(255) NOT NULL,
        [publisher] NVARCHAR(150) NOT NULL,
        [license_model] NVARCHAR(64) NOT NULL,
        [total_quantity] INT NOT NULL DEFAULT 1,
        [contract_id] INT NULL,
        [expiry_date] DATE NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_lic_contract] FOREIGN KEY ([contract_id]) REFERENCES [contracts] ([id]) ON DELETE SET NULL
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_lic_contract' AND object_id = OBJECT_ID(N'[software_licenses]'))
BEGIN
    CREATE INDEX [idx_lic_contract] ON [software_licenses] ([contract_id]);
END;

-- 4. Tabelle für Lizenzzuweisungen
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'license_assignments')
BEGIN
    CREATE TABLE [license_assignments] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [license_id] INT NOT NULL,
        [user_id] INT NULL,
        [ci_item_id] INT NULL,
        [assigned_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_la_license] FOREIGN KEY ([license_id]) REFERENCES [software_licenses] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_la_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_la_asset] FOREIGN KEY ([ci_item_id]) REFERENCES [configuration_items] ([id]) ON DELETE NO ACTION
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_la_license' AND object_id = OBJECT_ID(N'[license_assignments]'))
BEGIN
    CREATE INDEX [idx_la_license] ON [license_assignments] ([license_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_la_user' AND object_id = OBJECT_ID(N'[license_assignments]'))
BEGIN
    CREATE INDEX [idx_la_user] ON [license_assignments] ([user_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_la_asset' AND object_id = OBJECT_ID(N'[license_assignments]'))
BEGIN
    CREATE INDEX [idx_la_asset] ON [license_assignments] ([ci_item_id]);
END;

-- 5. Tabelle für DIN 66399 Entsorgungsnachweise
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'asset_disposals')
BEGIN
    CREATE TABLE [asset_disposals] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_item_id] INT NOT NULL UNIQUE,
        [disposal_date] DATE NOT NULL,
        [disposal_company] NVARCHAR(150) NOT NULL,
        [security_level] NVARCHAR(32) NOT NULL DEFAULT 'H-5',
        [certificate_number] NVARCHAR(100) NOT NULL,
        [disposed_by_user_id] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_ad_asset] FOREIGN KEY ([ci_item_id]) REFERENCES [configuration_items] ([id]),
        CONSTRAINT [fk_ad_user] FOREIGN KEY ([disposed_by_user_id]) REFERENCES [users] ([id])
    );
END;

-- 6. Modul-Setting
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'module.contract_and_license_management.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('module.contract_and_license_management.enabled', '1', 'IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)');
END;

-- 7. Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('contract.view', 'contract_and_license_management', 'Verträge und zugehörige Assets/Lizenzen einsehen'),
    ('contract.create', 'contract_and_license_management', 'Neue Verträge anlegen'),
    ('contract.edit', 'contract_and_license_management', 'Bestehende Verträge bearbeiten und verknüpfen'),
    ('contract.delete', 'contract_and_license_management', 'Verträge löschen'),
    ('contract.manage', 'contract_and_license_management', 'Vollständige Vertragsverwaltung'),
    ('license.view', 'contract_and_license_management', 'Lizenzpools und Compliance-Dashboard einsehen'),
    ('license.assign', 'contract_and_license_management', 'Lizenzen an Benutzer oder CIs zuweisen oder entziehen'),
    ('license.manage', 'contract_and_license_management', 'Lizenzpools anlegen, bearbeiten und verwalten'),
    ('asset.dispose', 'contract_and_license_management', 'DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern')
) AS source ([slug], [module], [description])
ON (target.[slug] = source.[slug])
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description])
    VALUES (source.[slug], source.[module], source.[description]);

-- 8. Berechtigungen den Rollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.delete', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'contract.view', 'contract.create', 'contract.edit', 'license.view', 'asset.dispose'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'contract.view', 'license.view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);
