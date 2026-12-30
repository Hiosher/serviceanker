-- ============================================================================
-- Migration: 107_add_guided_incident_intake_and_ci_routing.sql (MS SQL Server 2017+)
-- Feature: F-127 - Service-Center-Support-Level (1st/2nd-Level),
--                  CI-1st/2nd-Level-Routing (inkl. Typ-Vorlagen-Vererbung),
--                  Admin-konfigurierbare Störungs-Einstiegsbereiche &
--                  geführte 3-stufige Störungserfassung
-- Hinweis: Keine Multiple-Cascade-Paths (Msg 1785): Alle neuen FKs nutzen
--          ON DELETE NO ACTION ON UPDATE NO ACTION.
-- ============================================================================

-- 1. Erweiterung: service_centers um support_level
IF COL_LENGTH('service_centers', 'support_level') IS NULL
BEGIN
    ALTER TABLE [service_centers]
        ADD [support_level] NVARCHAR(20) NOT NULL CONSTRAINT [df_sc_support_level] DEFAULT N'first_level';
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_sc_support_level' AND object_id = OBJECT_ID(N'[service_centers]'))
BEGIN
    CREATE INDEX [idx_sc_support_level] ON [service_centers] ([support_level], [is_active]);
END;

-- 2. Neue Tabelle: incident_intake_areas
IF OBJECT_ID(N'dbo.incident_intake_areas', N'U') IS NULL
BEGIN
    CREATE TABLE [incident_intake_areas] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [slug] NVARCHAR(60) NOT NULL UNIQUE,
        [name] NVARCHAR(100) NOT NULL,
        [description] NVARCHAR(255) NULL DEFAULT NULL,
        [icon] NVARCHAR(40) NOT NULL CONSTRAINT [df_intake_areas_icon] DEFAULT N'help-circle',
        [ci_types_json] NVARCHAR(MAX) NULL DEFAULT NULL,
        [default_service_center_id] INT NULL DEFAULT NULL,
        [sort_order] INT NOT NULL CONSTRAINT [df_intake_areas_sort_order] DEFAULT 100,
        [is_active] BIT NOT NULL CONSTRAINT [df_intake_areas_is_active] DEFAULT 1,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_intake_areas_created_at] DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL CONSTRAINT [df_intake_areas_updated_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_intake_areas_default_sc] FOREIGN KEY ([default_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_intake_areas_active_sort' AND object_id = OBJECT_ID(N'[incident_intake_areas]'))
BEGIN
    CREATE INDEX [idx_intake_areas_active_sort] ON [incident_intake_areas] ([is_active], [sort_order], [name]);
END;

IF NOT EXISTS (SELECT 1 FROM [incident_intake_areas] WHERE [slug] = N'hardware')
BEGIN
    INSERT INTO [incident_intake_areas] ([slug], [name], [description], [icon], [ci_types_json], [sort_order], [is_active])
    VALUES (N'hardware', N'Hardware & Arbeitsplatz', N'PC, Notebook, Monitor, Drucker, Telefon oder Zubehör', N'monitor', N'["workstation","network"]', 10, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [incident_intake_areas] WHERE [slug] = N'software')
BEGIN
    INSERT INTO [incident_intake_areas] ([slug], [name], [description], [icon], [ci_types_json], [sort_order], [is_active])
    VALUES (N'software', N'Software & Anwendungen', N'Programme, E-Mail, Fachanwendungen, Zugriffe oder Cloud-Dienste', N'layers', N'["software","cloud_service"]', 20, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [incident_intake_areas] WHERE [slug] = N'other')
BEGIN
    INSERT INTO [incident_intake_areas] ([slug], [name], [description], [icon], [ci_types_json], [sort_order], [is_active])
    VALUES (N'other', N'Sonstiges', N'Allgemeine Störungen oder wenn kein Bereich eindeutig passt', N'help-circle', NULL, 90, 1);
END;

-- 3. Erweiterung: service_catalog_items um intake_area_id
IF COL_LENGTH('service_catalog_items', 'intake_area_id') IS NULL
BEGIN
    ALTER TABLE [service_catalog_items]
        ADD [intake_area_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_sci_intake_area]', N'F') IS NULL
BEGIN
    ALTER TABLE [service_catalog_items]
        ADD CONSTRAINT [fk_sci_intake_area]
        FOREIGN KEY ([intake_area_id])
        REFERENCES [incident_intake_areas]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_sci_intake_area' AND object_id = OBJECT_ID(N'[service_catalog_items]'))
BEGIN
    CREATE INDEX [idx_sci_intake_area] ON [service_catalog_items] ([intake_area_id]);
END;

-- 3b. service_catalog_items.default_service_center_id optional (NULL) erlauben (F-127)
IF EXISTS (
    SELECT 1
    FROM sys.columns
    WHERE object_id = OBJECT_ID(N'[service_catalog_items]')
      AND name = N'default_service_center_id'
      AND is_nullable = 0
)
BEGIN
    DECLARE @df_sci_sc NVARCHAR(128);
    SELECT @df_sci_sc = dc.name
    FROM sys.default_constraints dc
    INNER JOIN sys.columns c ON c.default_object_id = dc.object_id
    WHERE dc.parent_object_id = OBJECT_ID(N'[service_catalog_items]')
      AND c.name = N'default_service_center_id';
    IF @df_sci_sc IS NOT NULL
    BEGIN
        EXEC(N'ALTER TABLE [service_catalog_items] DROP CONSTRAINT [' + @df_sci_sc + N']');
    END;
    ALTER TABLE [service_catalog_items] ALTER COLUMN [default_service_center_id] INT NULL;
END;

-- 4. Erweiterung: cmdb_type_templates um Standard-1st/2nd-Level-SC & Melder-Sichtbarkeit
IF COL_LENGTH('cmdb_type_templates', 'default_first_level_service_center_id') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [default_first_level_service_center_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_cmdb_tpl_1st_sc]', N'F') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD CONSTRAINT [fk_cmdb_tpl_1st_sc]
        FOREIGN KEY ([default_first_level_service_center_id])
        REFERENCES [service_centers]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_cmdb_tpl_1st_sc' AND object_id = OBJECT_ID(N'[cmdb_type_templates]'))
BEGIN
    CREATE INDEX [idx_cmdb_tpl_1st_sc] ON [cmdb_type_templates] ([default_first_level_service_center_id]);
END;

IF COL_LENGTH('cmdb_type_templates', 'default_second_level_service_center_id') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [default_second_level_service_center_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_cmdb_tpl_2nd_sc]', N'F') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD CONSTRAINT [fk_cmdb_tpl_2nd_sc]
        FOREIGN KEY ([default_second_level_service_center_id])
        REFERENCES [service_centers]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_cmdb_tpl_2nd_sc' AND object_id = OBJECT_ID(N'[cmdb_type_templates]'))
BEGIN
    CREATE INDEX [idx_cmdb_tpl_2nd_sc] ON [cmdb_type_templates] ([default_second_level_service_center_id]);
END;

IF COL_LENGTH('cmdb_type_templates', 'incident_intake_visible') IS NULL
BEGIN
    ALTER TABLE [cmdb_type_templates]
        ADD [incident_intake_visible] BIT NOT NULL CONSTRAINT [df_cmdb_tpl_intake_vis] DEFAULT 0;
END;

UPDATE [cmdb_type_templates]
SET [incident_intake_visible] = 1
WHERE [ci_type] IN (N'software', N'cloud_service');

-- 5. Erweiterung: configuration_items um 1st/2nd-Level-SC & incident_selectable
IF COL_LENGTH('configuration_items', 'first_level_service_center_id') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [first_level_service_center_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_ci_1st_sc]', N'F') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD CONSTRAINT [fk_ci_1st_sc]
        FOREIGN KEY ([first_level_service_center_id])
        REFERENCES [service_centers]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_1st_sc' AND object_id = OBJECT_ID(N'[configuration_items]'))
BEGIN
    CREATE INDEX [idx_ci_1st_sc] ON [configuration_items] ([first_level_service_center_id]);
END;

IF COL_LENGTH('configuration_items', 'second_level_service_center_id') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [second_level_service_center_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_ci_2nd_sc]', N'F') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD CONSTRAINT [fk_ci_2nd_sc]
        FOREIGN KEY ([second_level_service_center_id])
        REFERENCES [service_centers]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ci_2nd_sc' AND object_id = OBJECT_ID(N'[configuration_items]'))
BEGIN
    CREATE INDEX [idx_ci_2nd_sc] ON [configuration_items] ([second_level_service_center_id]);
END;

IF COL_LENGTH('configuration_items', 'incident_selectable') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [incident_selectable] BIT NULL DEFAULT NULL;
END;

-- 6. Erweiterung: tickets um intake_area_id
IF COL_LENGTH('tickets', 'intake_area_id') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [intake_area_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_tickets_intake_area]', N'F') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD CONSTRAINT [fk_tickets_intake_area]
        FOREIGN KEY ([intake_area_id])
        REFERENCES [incident_intake_areas]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_tickets_intake_area' AND object_id = OBJECT_ID(N'[tickets]'))
BEGIN
    CREATE INDEX [idx_tickets_intake_area] ON [tickets] ([intake_area_id]);
END;
