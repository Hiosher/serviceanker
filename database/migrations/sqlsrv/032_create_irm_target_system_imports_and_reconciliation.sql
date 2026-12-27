-- ============================================================================
-- Migration: 032_create_irm_target_system_imports_and_reconciliation.sql (SQL Server)
-- Feature: 014 - Identity & Rights Management (IRM)
-- Erweiterung: Soll-Ist Rezertifizierung & Zielsystem-Importe (Snapshots & Vorlagen)
-- ============================================================================

IF OBJECT_ID(N'irm_target_import_templates', N'U') IS NULL
BEGIN
    CREATE TABLE [irm_target_import_templates] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_id] INT NULL,
        [name] NVARCHAR(150) NOT NULL,
        [description] NVARCHAR(MAX) NULL,
        [delimiter] NVARCHAR(5) NOT NULL DEFAULT ';',
        [user_mapping_field] NVARCHAR(50) NOT NULL DEFAULT 'email',
        [user_column_name] NVARCHAR(100) NOT NULL DEFAULT 'email',
        [entitlement_mapping_field] NVARCHAR(50) NOT NULL DEFAULT 'identifier',
        [entitlement_column_name] NVARCHAR(100) NOT NULL DEFAULT 'entitlement',
        [account_name_column] NVARCHAR(100) NULL,
        [account_status_column] NVARCHAR(100) NULL,
        [valid_until_column] NVARCHAR(100) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT [fk_targ_templ_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE SET NULL
    );
END

IF OBJECT_ID(N'irm_target_system_snapshots', N'U') IS NULL
BEGIN
    CREATE TABLE [irm_target_system_snapshots] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_id] INT NOT NULL,
        [import_template_id] INT NULL,
        [name] NVARCHAR(150) NOT NULL,
        [imported_by] INT NOT NULL,
        [snapshot_date] DATE NOT NULL,
        [filename] NVARCHAR(255) NOT NULL,
        [total_records] INT NOT NULL DEFAULT 0,
        [matched_users_count] INT NOT NULL DEFAULT 0,
        [unmatched_users_count] INT NOT NULL DEFAULT 0,
        [notes] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT [fk_targ_snap_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]),
        CONSTRAINT [fk_targ_snap_templ] FOREIGN KEY ([import_template_id]) REFERENCES [irm_target_import_templates]([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_targ_snap_user] FOREIGN KEY ([imported_by]) REFERENCES [users]([id])
    );
END

IF OBJECT_ID(N'irm_target_system_snapshot_items', N'U') IS NULL
BEGIN
    CREATE TABLE [irm_target_system_snapshot_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [snapshot_id] INT NOT NULL,
        [raw_user_identifier] NVARCHAR(191) NOT NULL,
        [raw_entitlement_identifier] NVARCHAR(191) NOT NULL,
        [raw_account_name] NVARCHAR(191) NULL,
        [raw_account_status] NVARCHAR(50) NULL,
        [raw_valid_until] NVARCHAR(50) NULL,
        [matched_user_id] INT NULL,
        [matched_entitlement_id] INT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT [fk_snap_item_snap] FOREIGN KEY ([snapshot_id]) REFERENCES [irm_target_system_snapshots]([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_snap_item_user] FOREIGN KEY ([matched_user_id]) REFERENCES [users]([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_snap_item_ent] FOREIGN KEY ([matched_entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE SET NULL,
        INDEX [idx_snap_item_lookup] ([snapshot_id], [matched_user_id], [matched_entitlement_id])
    );
END

IF COL_LENGTH('irm_certification_campaigns', 'campaign_type') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns] ADD [campaign_type] NVARCHAR(30) NOT NULL DEFAULT 'soll_soll';
    ALTER TABLE [irm_certification_campaigns] ADD [target_snapshot_id] INT NULL;
    ALTER TABLE [irm_certification_campaigns] ADD CONSTRAINT [fk_camp_snapshot] FOREIGN KEY ([target_snapshot_id]) REFERENCES [irm_target_system_snapshots]([id]) ON DELETE SET NULL;
END

IF COL_LENGTH('irm_certification_items', 'delta_status') IS NULL
BEGIN
    ALTER TABLE [irm_certification_items] ALTER COLUMN [user_entitlement_id] INT NULL;
    ALTER TABLE [irm_certification_items] ADD [snapshot_item_id] INT NULL;
    ALTER TABLE [irm_certification_items] ADD [delta_status] NVARCHAR(30) NOT NULL DEFAULT 'conform';
    ALTER TABLE [irm_certification_items] ADD [target_user_identifier] NVARCHAR(191) NULL;
    ALTER TABLE [irm_certification_items] ADD [target_entitlement_identifier] NVARCHAR(191) NULL;
    ALTER TABLE [irm_certification_items] ADD [target_account_name] NVARCHAR(191) NULL;
    ALTER TABLE [irm_certification_items] ADD [user_id] INT NULL;
    ALTER TABLE [irm_certification_items] ADD [entitlement_id] INT NULL;
    ALTER TABLE [irm_certification_items] ADD [regularized_user_entitlement_id] INT NULL;
    ALTER TABLE [irm_certification_items] ADD CONSTRAINT [fk_cert_item_snap_item] FOREIGN KEY ([snapshot_item_id]) REFERENCES [irm_target_system_snapshot_items]([id]) ON DELETE SET NULL;
    ALTER TABLE [irm_certification_items] ADD CONSTRAINT [fk_cert_item_user] FOREIGN KEY ([user_id]) REFERENCES [users]([id]) ON DELETE NO ACTION;
    ALTER TABLE [irm_certification_items] ADD CONSTRAINT [fk_cert_item_ent_ci] FOREIGN KEY ([entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE SET NULL;
    ALTER TABLE [irm_certification_items] ADD CONSTRAINT [fk_cert_item_reg_ue] FOREIGN KEY ([regularized_user_entitlement_id]) REFERENCES [irm_user_entitlements]([id]) ON DELETE NO ACTION;
END

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.target_systems.import')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description])
    VALUES ('irm.target_systems.import', 'irm', 'Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten');

    INSERT INTO [role_permissions] ([role_id], [permission_id])
    SELECT r.[id], p.[id]
    FROM [roles] r
    CROSS JOIN [permissions] p
    WHERE r.[slug] IN ('admin', 'teamlead') AND p.[slug] = 'irm.target_systems.import';
END
