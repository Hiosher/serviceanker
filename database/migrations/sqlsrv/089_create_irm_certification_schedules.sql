-- ============================================================================
-- Migration: 089_create_irm_certification_schedules.sql (MS SQL Server 2017+)
-- Beschreibung: Rezertifizierungs-Turnus an Anwendungen / CIs
--               (irm_certification_schedules) sowie Herkunftskennzeichnung,
--               Planungs-Stichtag und Abschlusszeitstempel an Kampagnen (F-105)
-- ============================================================================

-- 1. Erweiterung: irm_certification_campaigns
IF COL_LENGTH('irm_certification_campaigns', 'trigger_source') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [trigger_source] NVARCHAR(20) NOT NULL DEFAULT N'manual';
END;

IF COL_LENGTH('irm_certification_campaigns', 'scheduled_due_date') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [scheduled_due_date] DATE NULL DEFAULT NULL;
END;

IF COL_LENGTH('irm_certification_campaigns', 'completed_at') IS NULL
BEGIN
    ALTER TABLE [irm_certification_campaigns]
        ADD [completed_at] DATETIME2 NULL DEFAULT NULL;
END;

-- 2. Tabelle: irm_certification_schedules (NO ACTION gegen Msg 1785 Multiple Cascade Paths)
IF OBJECT_ID(N'[irm_certification_schedules]', N'U') IS NULL
BEGIN
    CREATE TABLE [irm_certification_schedules] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_id] INT NOT NULL,
        [interval_type] NVARCHAR(20) NOT NULL DEFAULT N'none',
        [campaign_type] NVARCHAR(20) NOT NULL DEFAULT N'soll_soll',
        [next_due_date] DATE NULL DEFAULT NULL,
        [default_reviewer_id] INT NULL DEFAULT NULL,
        [deadline_days_override] INT NULL DEFAULT NULL,
        [auto_start_on_fresh_snapshot] BIT NOT NULL DEFAULT 1,
        [last_completed_at] DATETIME2 NULL DEFAULT NULL,
        [last_completed_campaign_id] INT NULL DEFAULT NULL,
        [last_blocker_code] NVARCHAR(60) NULL DEFAULT NULL,
        [last_blocker_message] NVARCHAR(MAX) NULL,
        [updated_by] INT NULL DEFAULT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uq_irm_cert_sched_ci] UNIQUE ([ci_id]),
        CONSTRAINT [fk_irm_cert_sched_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_irm_cert_sched_reviewer] FOREIGN KEY ([default_reviewer_id]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_irm_cert_sched_campaign] FOREIGN KEY ([last_completed_campaign_id]) REFERENCES [irm_certification_campaigns]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_irm_cert_sched_updated_by] FOREIGN KEY ([updated_by]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_irm_cert_sched_due' AND object_id = OBJECT_ID(N'[irm_certification_schedules]')
)
BEGIN
    CREATE INDEX [idx_irm_cert_sched_due] ON [irm_certification_schedules] ([interval_type], [next_due_date]);
END;
