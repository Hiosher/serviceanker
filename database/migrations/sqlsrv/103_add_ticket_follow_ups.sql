-- ============================================================================
-- Migration: 103_add_ticket_follow_ups.sql (MS SQL Server 2017+)
-- Feature: F-122 - Wiedervorlagen für Tickets (Follow-ups, Snooze & Fristerinnerungen)
-- Hinweis: Keine Multiple-Cascade-Paths (Msg 1785): Benutzer-FKs nutzen NO ACTION.
-- ============================================================================

-- 1. Neue Tabelle: ticket_follow_ups
IF OBJECT_ID(N'dbo.ticket_follow_ups', N'U') IS NULL
BEGIN
    CREATE TABLE [ticket_follow_ups] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [ticket_id] INT NOT NULL,
        [status] NVARCHAR(32) NOT NULL CONSTRAINT [df_tfu_status] DEFAULT N'scheduled',
        [due_at] DATETIME2 NOT NULL,
        [note] NVARCHAR(500) NULL DEFAULT NULL,
        [auto_resume_on_due] BIT NOT NULL CONSTRAINT [df_tfu_auto_resume] DEFAULT 1,
        [cancel_on_reply] BIT NOT NULL CONSTRAINT [df_tfu_cancel_on_reply] DEFAULT 1,
        [created_by_user_id] INT NULL DEFAULT NULL,
        [updated_by_user_id] INT NULL DEFAULT NULL,
        [triggered_at] DATETIME2 NULL DEFAULT NULL,
        [notified_at] DATETIME2 NULL DEFAULT NULL,
        [resolved_at] DATETIME2 NULL DEFAULT NULL,
        [resolved_by_user_id] INT NULL DEFAULT NULL,
        [resolution_reason] NVARCHAR(64) NULL DEFAULT NULL,
        [reschedule_count] INT NOT NULL CONSTRAINT [df_tfu_reschedule_count] DEFAULT 0,
        [history_json] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_tfu_created_at] DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL CONSTRAINT [df_tfu_updated_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_tfu_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_tfu_created_by] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_tfu_updated_by] FOREIGN KEY ([updated_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_tfu_resolved_by] FOREIGN KEY ([resolved_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
    );
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_follow_ups')
      AND name = 'idx_tfu_ticket_status'
)
BEGIN
    CREATE INDEX [idx_tfu_ticket_status] ON [ticket_follow_ups] ([ticket_id], [status]);
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_follow_ups')
      AND name = 'idx_tfu_status_due_at'
)
BEGIN
    CREATE INDEX [idx_tfu_status_due_at] ON [ticket_follow_ups] ([status], [due_at]);
END;

-- 2. Denormalisierte Schnellzugriffsspalten auf tickets
IF COL_LENGTH('tickets', 'follow_up_at') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [follow_up_at] DATETIME2 NULL DEFAULT NULL;
END;

IF COL_LENGTH('tickets', 'follow_up_status') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [follow_up_status] NVARCHAR(20) NULL DEFAULT NULL;
END;

IF COL_LENGTH('tickets', 'follow_up_set_at') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [follow_up_set_at] DATETIME2 NULL DEFAULT NULL;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('tickets')
      AND name = 'idx_tickets_follow_up'
)
BEGIN
    CREATE INDEX [idx_tickets_follow_up] ON [tickets] ([follow_up_status], [follow_up_at]);
END;

-- 3. Standard-Konfiguration in system_settings (idempotent)
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.follow_up.enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.follow_up.enabled', N'1', N'Wiedervorlagen für Tickets aktiviert (0/1, F-122)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.follow_up.default_time')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.follow_up.default_time', N'09:00', N'Standard-Uhrzeit (HH:MM) für neue Ticket-Wiedervorlagen (F-122)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.follow_up.default_auto_resume')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.follow_up.default_auto_resume', N'1', N'Standard: Bei Fälligkeit Warten-Status still auf In Bearbeitung setzen (0/1, F-122)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.follow_up.default_cancel_on_reply')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.follow_up.default_cancel_on_reply', N'1', N'Standard: Bei eingehender Kunden-/Drittantwort Wiedervorlage automatisch aufheben (0/1, F-122)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.follow_up.mandatory_on_pending')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.follow_up.mandatory_on_pending', N'0', N'Optional: Wiedervorlage beim Wechsel auf Warten verpflichtend erzwingen (0/1, F-122)');
