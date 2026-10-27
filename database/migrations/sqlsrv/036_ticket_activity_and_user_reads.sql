-- ============================================================================
-- Migration: 036_ticket_activity_and_user_reads.sql (SQL Server)
-- Feature: F-024 - Ticket-Aktivitätstracking, Antwortindikatoren & Ungelesen-Status
-- ============================================================================

-- 1. Spalten in tickets für Aktivitätstracking ergänzen
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'last_activity_at')
BEGIN
    ALTER TABLE [tickets] ADD [last_activity_at] DATETIME2 NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'last_activity_author_name')
BEGIN
    ALTER TABLE [tickets] ADD [last_activity_author_name] NVARCHAR(150) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'last_activity_is_requester')
BEGIN
    ALTER TABLE [tickets] ADD [last_activity_is_requester] BIT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tickets_last_activity' AND object_id = OBJECT_ID(N'[tickets]'))
BEGIN
    CREATE INDEX [idx_tickets_last_activity] ON [tickets] ([last_activity_at]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tickets_last_req' AND object_id = OBJECT_ID(N'[tickets]'))
BEGIN
    CREATE INDEX [idx_tickets_last_req] ON [tickets] ([last_activity_is_requester]);
END;

-- 2. Bestehende Tickets initialisieren
UPDATE [tickets]
SET [last_activity_at] = [updated_at]
WHERE [last_activity_at] IS NULL;

-- 3. Tabelle für Ungelesen-Tracking
IF OBJECT_ID(N'ticket_user_reads', N'U') IS NULL
BEGIN
    CREATE TABLE [ticket_user_reads] (
        [ticket_id] INT NOT NULL,
        [user_id] INT NOT NULL,
        [last_read_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY ([ticket_id], [user_id]),
        INDEX [idx_tur_user] ([user_id]),
        CONSTRAINT [fk_tur_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_tur_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE
    );
END;
