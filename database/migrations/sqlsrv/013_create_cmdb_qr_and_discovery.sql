-- ============================================================================
-- Migration: 013_create_cmdb_qr_and_discovery.sql
-- Feature: F-010 – Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung configuration_items um Barcode-, Tag- und Discovery-Felder
-- ----------------------------------------------------------------------------
IF COL_LENGTH('configuration_items', 'asset_tag') IS NULL
    ALTER TABLE [configuration_items] ADD [asset_tag] NVARCHAR(60) NULL;
IF COL_LENGTH('configuration_items', 'barcode_data') IS NULL
    ALTER TABLE [configuration_items] ADD [barcode_data] NVARCHAR(100) NULL;
IF COL_LENGTH('configuration_items', 'last_discovery_sync_at') IS NULL
    ALTER TABLE [configuration_items] ADD [last_discovery_sync_at] DATETIME2 NULL;
IF COL_LENGTH('configuration_items', 'discovery_source') IS NULL
    ALTER TABLE [configuration_items] ADD [discovery_source] NVARCHAR(50) NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('configuration_items') AND name = 'idx_ci_asset_tag')
    CREATE UNIQUE INDEX [idx_ci_asset_tag] ON [configuration_items] ([asset_tag]) WHERE [asset_tag] IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('configuration_items') AND name = 'idx_ci_discovery_sync')
    CREATE INDEX [idx_ci_discovery_sync] ON [configuration_items] ([last_discovery_sync_at]);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: cmdb_api_keys (Authentifizierung für automatisierte Scanner)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[cmdb_api_keys]', N'U') IS NULL
CREATE TABLE [cmdb_api_keys] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(100) NOT NULL,
    [api_key_hash] NVARCHAR(64) NOT NULL UNIQUE,
    [allowed_ci_types] NVARCHAR(MAX) NULL,
    [is_active] BIT NOT NULL DEFAULT 1,
    [last_used_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_cmdb_api_key_active] ([is_active])
) ;

-- ----------------------------------------------------------------------------
-- 3. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.manage')
    UPDATE [permissions] SET [module] = 'cmdb', [description] = N'Configuration Items, QR-Labels und Asset-Tags verwalten' WHERE [slug] = 'cmdb.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('cmdb.manage', 'cmdb', N'Configuration Items, QR-Labels und Asset-Tags verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.api_ingest')
    UPDATE [permissions] SET [module] = 'cmdb', [description] = N'CMDB Ingest-API für Discovery-Scanner nutzen' WHERE [slug] = 'cmdb.api_ingest';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('cmdb.api_ingest', 'cmdb', N'CMDB Ingest-API für Discovery-Scanner nutzen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.view')
    UPDATE [permissions] SET [module] = 'cmdb', [description] = N'Configuration Items und Asset-Historie einsehen' WHERE [slug] = 'cmdb.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('cmdb.view', 'cmdb', N'Configuration Items und Asset-Historie einsehen');

-- Rolle Asset Manager anlegen falls noch nicht vorhanden
IF NOT EXISTS (SELECT 1 FROM [roles] WHERE [slug] = 'asset_manager')
    INSERT INTO [roles] ([name], [slug], [description]) VALUES ('Asset Manager', 'asset_manager', N'CMDB- und Asset-Lifecycle-Verwaltung');

-- Admin erhält alle CMDB-Rechte
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Asset Manager erhält alle CMDB-Rechte
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'asset_manager' AND p.[slug] IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Agent, Teamlead und Revisor erhalten cmdb.view
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('agent', 'teamlead', 'revisor') AND p.[slug] = 'cmdb.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
