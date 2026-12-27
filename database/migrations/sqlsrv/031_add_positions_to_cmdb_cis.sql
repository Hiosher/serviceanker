-- ============================================================================
-- Migration: 031_add_positions_to_cmdb_cis.sql (SQL Server)
-- CMDB Erweiterung: Stellen aus der Organisation als Verantwortliche
-- (Fachverantwortlicher, Technischer Verantwortlicher, Berechtigungsmanager)
-- ============================================================================

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'[configuration_items]') AND name = 'business_owner_position_id')
BEGIN
    ALTER TABLE [configuration_items] ADD [business_owner_position_id] INT NULL;
    ALTER TABLE [configuration_items] ADD CONSTRAINT [fk_ci_business_owner_pos] FOREIGN KEY ([business_owner_position_id]) REFERENCES [org_positions]([id]) ON DELETE NO ACTION;
END

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'[configuration_items]') AND name = 'technical_owner_position_id')
BEGIN
    ALTER TABLE [configuration_items] ADD [technical_owner_position_id] INT NULL;
    ALTER TABLE [configuration_items] ADD CONSTRAINT [fk_ci_technical_owner_pos] FOREIGN KEY ([technical_owner_position_id]) REFERENCES [org_positions]([id]) ON DELETE NO ACTION;
END

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(N'[configuration_items]') AND name = 'access_manager_position_id')
BEGIN
    ALTER TABLE [configuration_items] ADD [access_manager_position_id] INT NULL;
    ALTER TABLE [configuration_items] ADD CONSTRAINT [fk_ci_access_manager_pos] FOREIGN KEY ([access_manager_position_id]) REFERENCES [org_positions]([id]) ON DELETE NO ACTION;
END
