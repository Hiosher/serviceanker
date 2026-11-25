-- ============================================================================
-- Migration: 006_extend_templates_and_catalog.sql
-- Beschreibung: Erweiterung der Service-Katalog-Vorlagen für Incidents,
--               Standard-Texte, Sortierung, Sichtbarkeit und RBAC-Berechtigungen (F-001)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle service_catalog_items erweitern
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_catalog_items', 'template_type') IS NULL
    ALTER TABLE [service_catalog_items] ADD [template_type] NVARCHAR(30) NOT NULL DEFAULT 'service_request';

IF COL_LENGTH('service_catalog_items', 'default_title_prefix') IS NULL
    ALTER TABLE [service_catalog_items] ADD [default_title_prefix] NVARCHAR(150) NULL;

IF COL_LENGTH('service_catalog_items', 'default_description_template') IS NULL
    ALTER TABLE [service_catalog_items] ADD [default_description_template] NVARCHAR(MAX) NULL;

IF COL_LENGTH('service_catalog_items', 'is_public') IS NULL
    ALTER TABLE [service_catalog_items] ADD [is_public] BIT NOT NULL DEFAULT 1;

IF COL_LENGTH('service_catalog_items', 'sort_order') IS NULL
    ALTER TABLE [service_catalog_items] ADD [sort_order] INT NOT NULL DEFAULT 100;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('service_catalog_items') AND name = 'idx_catalog_type_active_sort')
    CREATE INDEX [idx_catalog_type_active_sort] ON [service_catalog_items] ([template_type], [is_active], [sort_order]);

-- ----------------------------------------------------------------------------
-- 2. Neue RBAC-Berechtigungen für F-001
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'template.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Ticket- und Service-Katalog-Vorlagen verwalten' WHERE [slug] = 'template.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('template.manage', 'admin', N'Ticket- und Service-Katalog-Vorlagen verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'template.use')
    UPDATE [permissions] SET [module] = 'ticket', [description] = N'Vorlagen für Incidents und Service Requests anwenden' WHERE [slug] = 'template.use';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('template.use', 'ticket', N'Vorlagen für Incidents und Service Requests anwenden');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'template.view')
    UPDATE [permissions] SET [module] = 'audit', [description] = N'Vorlagen-Konfiguration und Änderungen einsehen' WHERE [slug] = 'template.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('template.view', 'audit', N'Vorlagen-Konfiguration und Änderungen einsehen');

-- Rollen-Zuweisungen (Matrix)
-- Admin erhält template.manage, template.use, template.view
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('template.manage', 'template.use', 'template.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Teamlead erhält template.manage, template.use, template.view
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN ('template.manage', 'template.use', 'template.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Agent erhält template.use, template.view
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN ('template.use', 'template.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Revisor erhält template.view
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] = 'template.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
