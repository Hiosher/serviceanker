-- ============================================================================
-- Migration: 090_add_combined_certification_and_access_control.sql (MS SQL Server 2017+)
-- Beschreibung: Dreiwertige CI-Berechtigungssystem-Klassifikation,
--               zweistufige Kombi-Rezertifizierung (Soll-Soll + Soll-Ist)
--               sowie Soll-Nacherfassung & Null-Soll-Dokumentation (F-106)
-- ============================================================================

-- 1. Erweiterung: configuration_items.access_control_status
IF COL_LENGTH('configuration_items', 'access_control_status') IS NULL
BEGIN
    ALTER TABLE [configuration_items]
        ADD [access_control_status] NVARCHAR(20) NOT NULL DEFAULT N'unknown';
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_ci_access_control_status' AND object_id = OBJECT_ID(N'[configuration_items]')
)
BEGIN
    CREATE INDEX [idx_ci_access_control_status] ON [configuration_items] ([access_control_status]);
END;

UPDATE [configuration_items]
SET [access_control_status] = N'yes'
WHERE [access_control_status] = N'unknown'
  AND (
      [id] IN (SELECT DISTINCT [ci_id] FROM [irm_entitlements])
      OR [id] IN (SELECT DISTINCT [ci_id] FROM [irm_certification_schedules] WHERE [interval_type] <> N'none')
      OR [id] IN (SELECT DISTINCT [ci_id] FROM [irm_certification_campaigns])
      OR [id] IN (SELECT DISTINCT [ci_id] FROM [irm_target_system_snapshots])
  );

-- 2. Erweiterung: irm_certification_campaigns
IF COL_LENGTH('irm_certification_campaigns', 'current_phase') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [current_phase] NVARCHAR(20) NOT NULL DEFAULT N'soll_soll';
END;

IF COL_LENGTH('irm_certification_campaigns', 'phase1_completed_at') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [phase1_completed_at] DATETIME2 NULL DEFAULT NULL;
END;

IF COL_LENGTH('irm_certification_campaigns', 'phase1_completed_by') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [phase1_completed_by] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_camp_phase1_by]', N'F') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD CONSTRAINT [fk_camp_phase1_by]
        FOREIGN KEY ([phase1_completed_by])
        REFERENCES [users]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF COL_LENGTH('irm_certification_campaigns', 'zero_soll_justification') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [zero_soll_justification] NVARCHAR(MAX) NULL DEFAULT NULL;
END;

UPDATE [irm_certification_campaigns]
SET [current_phase] = N'soll_ist'
WHERE [campaign_type] = N'soll_ist' AND [current_phase] = N'soll_soll';

-- 3. Erweiterung: irm_certification_items
IF COL_LENGTH('irm_certification_items', 'review_phase') IS NULL
BEGIN
    ALTER TABLE [irm_certification_items]
        ADD [review_phase] NVARCHAR(20) NOT NULL DEFAULT N'soll_soll';
END;

IF COL_LENGTH('irm_certification_items', 'is_auto_resolved') IS NULL
BEGIN
    ALTER TABLE [irm_certification_items]
        ADD [is_auto_resolved] BIT NOT NULL DEFAULT 0;
END;

IF COL_LENGTH('irm_certification_items', 'is_captured_in_review') IS NULL
BEGIN
    ALTER TABLE [irm_certification_items]
        ADD [is_captured_in_review] BIT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_cert_items_camp_phase' AND object_id = OBJECT_ID(N'[irm_certification_items]')
)
BEGIN
    CREATE INDEX [idx_cert_items_camp_phase] ON [irm_certification_items] ([campaign_id], [review_phase]);
END;

UPDATE [irm_certification_items]
SET [review_phase] = N'soll_ist'
WHERE [review_phase] = N'soll_soll'
  AND [campaign_id] IN (
      SELECT [id] FROM [irm_certification_campaigns] WHERE [campaign_type] = N'soll_ist'
  );
