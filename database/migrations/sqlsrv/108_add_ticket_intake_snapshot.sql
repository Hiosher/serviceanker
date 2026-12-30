-- ============================================================================
-- Migration 108 (MS SQL Server): Unveränderlicher Erfassungs-Snapshot für Störungen (F-127)
-- ============================================================================

IF COL_LENGTH('tickets', 'intake_snapshot_json') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [intake_snapshot_json] NVARCHAR(MAX) NULL DEFAULT NULL;
END;
