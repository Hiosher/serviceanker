-- ============================================================================
-- Migration: 096_add_ticket_co_requesters.sql (MS SQL Server 2017+)
-- Feature: F-114 - Mehrere Melder (Mitmelder / Co-Requester) & „Im Auftrag melden“
--                  bei Incidents und Service Requests
-- Hinweis: Keine Multiple-Cascade-Paths (Msg 1785): Benutzer-FKs nutzen NO ACTION.
-- ============================================================================

-- 1. Ersteller-Nachweis auf tickets
IF COL_LENGTH('tickets', 'created_by_user_id') IS NULL
BEGIN
    ALTER TABLE [tickets]
        ADD [created_by_user_id] INT NULL DEFAULT NULL;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('tickets')
      AND name = 'idx_tickets_created_by'
)
BEGIN
    CREATE INDEX [idx_tickets_created_by] ON [tickets] ([created_by_user_id]);
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.foreign_keys
    WHERE name = 'fk_tickets_created_by'
)
BEGIN
    ALTER TABLE [tickets]
        ADD CONSTRAINT [fk_tickets_created_by]
        FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION;
END;

-- 2. Neue Tabelle: ticket_co_requesters
IF OBJECT_ID(N'dbo.ticket_co_requesters', N'U') IS NULL
BEGIN
    CREATE TABLE [ticket_co_requesters] (
        [id] INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [ticket_id] INT NOT NULL,
        [user_id] INT NOT NULL,
        [added_by_user_id] INT NULL DEFAULT NULL,
        [confidential_acknowledged] BIT NOT NULL CONSTRAINT [df_tcr_conf_ack] DEFAULT 0,
        [created_at] DATETIME2 NOT NULL CONSTRAINT [df_tcr_created_at] DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uq_ticket_co_requester] UNIQUE ([ticket_id], [user_id]),
        CONSTRAINT [fk_tcr_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_tcr_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_tcr_added_by] FOREIGN KEY ([added_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
    );
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_co_requesters')
      AND name = 'idx_tcr_user'
)
BEGIN
    CREATE INDEX [idx_tcr_user] ON [ticket_co_requesters] ([user_id]);
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ticket_co_requesters')
      AND name = 'idx_tcr_ticket'
)
BEGIN
    CREATE INDEX [idx_tcr_ticket] ON [ticket_co_requesters] ([ticket_id]);
END;

-- 3. Service-Center-Steuerung: service_centers.allow_requester_co_requesters
IF COL_LENGTH('service_centers', 'allow_requester_co_requesters') IS NULL
BEGIN
    ALTER TABLE [service_centers]
        ADD [allow_requester_co_requesters] BIT NOT NULL CONSTRAINT [df_sc_allow_req_co_req] DEFAULT 1;
    EXEC(N'UPDATE [service_centers] SET [allow_requester_co_requesters] = 0 WHERE [is_confidential] = 1;');
END;

-- 4. Vorlagen-Steuerung: service_catalog_items.allow_co_requesters & allow_on_behalf_of
IF COL_LENGTH('service_catalog_items', 'allow_co_requesters') IS NULL
BEGIN
    ALTER TABLE [service_catalog_items]
        ADD [allow_co_requesters] BIT NOT NULL CONSTRAINT [df_sci_allow_co_req] DEFAULT 1;
END;

IF COL_LENGTH('service_catalog_items', 'allow_on_behalf_of') IS NULL
BEGIN
    ALTER TABLE [service_catalog_items]
        ADD [allow_on_behalf_of] BIT NOT NULL CONSTRAINT [df_sci_allow_on_behalf] DEFAULT 1;
END;
