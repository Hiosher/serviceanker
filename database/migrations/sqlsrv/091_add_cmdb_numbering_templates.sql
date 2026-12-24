-- ============================================================================
-- Migration: 091_add_cmdb_numbering_templates.sql (MS SQL Server 2017+)
-- Beschreibung: Konfigurierbare CMDB-Nummernkreise (CI-Nummer & Inventarnummer)
--               in Typ-Vorlagen inkl. persistenter Sequenz-Tabelle (F-107)
-- ============================================================================

-- 1. Erweiterung: cmdb_type_templates um Nummernkreis-Vorgaben
IF COL_LENGTH('cmdb_type_templates', 'ci_number_pattern') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [ci_number_pattern] NVARCHAR(80) NULL DEFAULT NULL;
END;

IF COL_LENGTH('cmdb_type_templates', 'ci_number_reset_period') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [ci_number_reset_period] NVARCHAR(20) NOT NULL DEFAULT N'yearly';
END;

IF COL_LENGTH('cmdb_type_templates', 'ci_number_allow_manual') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [ci_number_allow_manual] BIT NOT NULL DEFAULT 1;
END;

IF COL_LENGTH('cmdb_type_templates', 'asset_tag_pattern') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [asset_tag_pattern] NVARCHAR(80) NULL DEFAULT NULL;
END;

IF COL_LENGTH('cmdb_type_templates', 'asset_tag_reset_period') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [asset_tag_reset_period] NVARCHAR(20) NOT NULL DEFAULT N'never';
END;

IF COL_LENGTH('cmdb_type_templates', 'asset_tag_counter_scope') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [asset_tag_counter_scope] NVARCHAR(20) NOT NULL DEFAULT N'per_type';
END;

IF COL_LENGTH('cmdb_type_templates', 'asset_tag_allow_manual') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [asset_tag_allow_manual] BIT NOT NULL DEFAULT 1;
END;

IF COL_LENGTH('cmdb_type_templates', 'asset_tag_auto_channels') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [asset_tag_auto_channels] BIT NOT NULL DEFAULT 0;
END;

-- 2. Neue Tabelle: cmdb_number_sequences
IF OBJECT_ID(N'cmdb_number_sequences', N'U') IS NULL
BEGIN
    CREATE TABLE [cmdb_number_sequences] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [field_type] NVARCHAR(20) NOT NULL,
        [scope_key] NVARCHAR(40) NOT NULL,
        [period_key] NVARCHAR(16) NOT NULL,
        [last_number] INT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uq_cmdb_num_seq_scope] UNIQUE ([field_type], [scope_key], [period_key])
    );

    CREATE NONCLUSTERED INDEX [idx_cmdb_num_seq_field_scope]
        ON [cmdb_number_sequences] ([field_type], [scope_key]);
END;

-- 3. Standard-Vorlagen für CI-Nummern der 6 CI-Typen vorbelegen (Inventarnummer Opt-in)
UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-SRV-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'server' AND [ci_number_pattern] IS NULL;

UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-WS-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'workstation' AND [ci_number_pattern] IS NULL;

UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-NET-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'network' AND [ci_number_pattern] IS NULL;

UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-SW-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'software' AND [ci_number_pattern] IS NULL;

UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-CLD-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'cloud_service' AND [ci_number_pattern] IS NULL;

UPDATE [cmdb_type_templates]
SET [ci_number_pattern] = N'CI-DB-{JJ}####', [ci_number_reset_period] = N'yearly'
WHERE [ci_type] = N'database' AND [ci_number_pattern] IS NULL;
