-- ============================================================================
-- Migration: 101_add_ticket_number_aliases.sql (MS SQL Server 2017+)
-- Feature: F-117 - Ticket-Umklassifizierung (Anfrage <-> Störung) mit
--                  Nummern-Alias & geführtem Eskalations-Einstieg
-- Hinweis: Keine Multiple-Cascade-Paths (Msg 1785): Benutzer-FK nutzt NO ACTION.
-- ============================================================================

-- 1. Neue Tabelle: ticket_number_aliases
IF OBJECT_ID(N'dbo.ticket_number_aliases', N'U') IS NULL
BEGIN
    CREATE TABLE [ticket_number_aliases] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [ticket_id] INT NOT NULL,
        [alias_number] NVARCHAR(64) NOT NULL,
        [previous_type] NVARCHAR(30) NOT NULL,
        [replaced_by_number] NVARCHAR(64) NOT NULL,
        [reclassified_by_user_id] INT NULL DEFAULT NULL,
        [reason] NVARCHAR(MAX) NOT NULL,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_tna_created_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uq_ticket_number_aliases_number] UNIQUE ([alias_number]),
        CONSTRAINT [fk_tna_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_tna_reclassified_by] FOREIGN KEY ([reclassified_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
    );
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_number_aliases')
      AND name = 'idx_tna_ticket_created'
)
BEGIN
    CREATE INDEX [idx_tna_ticket_created] ON [ticket_number_aliases] ([ticket_id], [created_at]);
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_number_aliases')
      AND name = 'idx_tna_reclassified_by'
)
BEGIN
    CREATE INDEX [idx_tna_reclassified_by] ON [ticket_number_aliases] ([reclassified_by_user_id]);
END;

-- 2. Neue RBAC-Berechtigung ticket.reclassify (idempotent) + Rollenzuweisung
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ticket.reclassify')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('ticket.reclassify', 'ticket', N'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren', 0);
END;

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] = 'ticket.reclassify'
WHERE r.[slug] IN ('admin', 'teamlead', 'agent')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
