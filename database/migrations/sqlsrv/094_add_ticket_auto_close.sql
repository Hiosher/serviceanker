-- ============================================================================
-- Migration: 094_add_ticket_auto_close.sql (MS SQL Server 2017+)
-- Feature: F-112 - Automatisches Schließen gelöster Tickets (Gelöst -> Geschlossen)
--                  & automatische Wiedereröffnung bei Rückmeldung
-- ============================================================================

-- 1. Erweiterung der Tabelle tickets um Vorwarn-Zeitstempel & Per-Ticket-Ausnahme
IF COL_LENGTH('tickets', 'auto_close_warning_sent_at') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [auto_close_warning_sent_at] DATETIME2 NULL DEFAULT NULL;
END;

IF COL_LENGTH('tickets', 'auto_close_exempt') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [auto_close_exempt] BIT NOT NULL CONSTRAINT [df_tickets_auto_close_exempt] DEFAULT 0;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('tickets')
      AND name = 'idx_tickets_status_resolved_at'
)
BEGIN
    CREATE INDEX [idx_tickets_status_resolved_at] ON [tickets] ([status], [resolved_at]);
END;

-- 2. ticket_comments.author_id nullable machen für revisionssichere Systemkommentare
IF EXISTS (
    SELECT 1 FROM sys.columns
    WHERE object_id = OBJECT_ID('ticket_comments')
      AND name = 'author_id'
      AND is_nullable = 0
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM sys.indexes
        WHERE object_id = OBJECT_ID('ticket_comments')
          AND name = 'idx_comments_author'
    )
    BEGIN
        DROP INDEX [idx_comments_author] ON [ticket_comments];
    END;

    ALTER TABLE [ticket_comments] ALTER COLUMN [author_id] INT NULL;

    CREATE INDEX [idx_comments_author] ON [ticket_comments] ([author_id]);
END;

-- 3. Standard-Konfiguration für Auto-Close in system_settings (idempotent)
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.enabled', N'1', N'Automatisches Schließen gelöster Tickets aktiviert (0/1, F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.close_after_days')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.close_after_days', N'7', N'Kalendertage nach Lösung bis zum automatischen Schließen (1-365, F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.enabled_types')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.enabled_types', N'["incident","service_request"]', N'JSON-Liste der aktivierten Ticket-Typen für Auto-Close (F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.warning_enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.warning_enabled', N'1', N'Einmalige Vorwarn-E-Mail vor dem automatischen Schließen aktiviert (0/1, F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.warning_days_before')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.warning_days_before', N'2', N'Kalendertage vor automatischer Schließung für Vorwarn-E-Mail (F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.send_closure_email')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.send_closure_email', N'1', N'Abschluss-E-Mail an Melder beim automatischen Schließen senden (0/1, F-112)');

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'ticket.auto_close.closure_comment')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (N'ticket.auto_close.closure_comment', N'', N'Optionaler benutzerdefinierter Systemkommentar beim automatischen Schließen (F-112)');
