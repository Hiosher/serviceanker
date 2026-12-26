-- ============================================================================
-- Migration: 092_add_custom_cmdb_device_types.sql (MS SQL Server 2017+)
-- Beschreibung: Benutzerdefinierte CMDB-Gerätetypen (Anzeigename, Symbol,
--               Systemtyp-Kennzeichnung) in cmdb_type_templates (F-109)
-- ============================================================================

-- 1. Erweiterung: cmdb_type_templates um Metadaten für eigene Gerätetypen
IF COL_LENGTH('cmdb_type_templates', 'label') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [label] NVARCHAR(100) NULL DEFAULT NULL;
END;

IF COL_LENGTH('cmdb_type_templates', 'icon') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [icon] NVARCHAR(40) NULL DEFAULT NULL;
END;

IF COL_LENGTH('cmdb_type_templates', 'is_system') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [is_system] BIT NOT NULL DEFAULT 0;
END;

-- 2. Bestehende 6 Standard-Gerätetypen als geschützte Systemtypen markieren
UPDATE [cmdb_type_templates]
SET [is_system] = 1
WHERE [ci_type] IN (N'server', N'workstation', N'network', N'software', N'cloud_service', N'database');
