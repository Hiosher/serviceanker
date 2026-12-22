-- ============================================================================
-- Migration: 088_irm_provisioning_connectors_and_queue_tickets.sql (MS SQL Server 2017+)
-- Beschreibung: Anwendungs-Provisionierungs-Konnektoren (Webhooks) für IRM,
--               Konnektor-Verknüpfung an Berechtigungen sowie Ticket-Verlinkung
--               für manuelle & eskalierte Provisionierungsaufträge (F-100)
-- ============================================================================

-- 1. Tabelle: irm_provisioning_connectors
IF OBJECT_ID(N'[irm_provisioning_connectors]', N'U') IS NULL
BEGIN
    CREATE TABLE [irm_provisioning_connectors] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(150) NOT NULL,
        [ci_id] INT NULL DEFAULT NULL,
        [target_url] NVARCHAR(500) NOT NULL,
        [http_method] NVARCHAR(10) NOT NULL DEFAULT N'POST',
        [auth_type] NVARCHAR(30) NOT NULL DEFAULT N'none',
        [auth_header_name] NVARCHAR(100) NULL DEFAULT NULL,
        [auth_secret_encrypted] NVARCHAR(MAX) NULL,
        [timeout_seconds] INT NOT NULL DEFAULT 10,
        [is_active] BIT NOT NULL DEFAULT 1,
        [last_tested_at] DATETIME2 NULL DEFAULT NULL,
        [last_test_status] NVARCHAR(24) NULL DEFAULT NULL,
        [last_test_message] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_irm_prov_conn_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_irm_prov_conn_ci_active' AND object_id = OBJECT_ID(N'[irm_provisioning_connectors]')
)
BEGIN
    CREATE INDEX [idx_irm_prov_conn_ci_active] ON [irm_provisioning_connectors] ([ci_id], [is_active]);
END;

-- 2. Erweiterung: irm_entitlements.provisioning_connector_id
IF COL_LENGTH('irm_entitlements', 'provisioning_connector_id') IS NULL
BEGIN
    ALTER TABLE [irm_entitlements]
        ADD [provisioning_connector_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_irm_ent_prov_conn]', N'F') IS NULL
BEGIN
    ALTER TABLE [irm_entitlements]
        ADD CONSTRAINT [fk_irm_ent_prov_conn]
        FOREIGN KEY ([provisioning_connector_id])
        REFERENCES [irm_provisioning_connectors]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_irm_ent_prov_conn' AND object_id = OBJECT_ID(N'[irm_entitlements]')
)
BEGIN
    CREATE INDEX [idx_irm_ent_prov_conn] ON [irm_entitlements] ([provisioning_connector_id]);
END;

-- 3. Erweiterung: irm_provisioning_queue.manual_ticket_id
IF COL_LENGTH('irm_provisioning_queue', 'manual_ticket_id') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD [manual_ticket_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_prov_queue_manual_ticket]', N'F') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD CONSTRAINT [fk_prov_queue_manual_ticket]
        FOREIGN KEY ([manual_ticket_id])
        REFERENCES [tickets]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_prov_queue_manual_ticket' AND object_id = OBJECT_ID(N'[irm_provisioning_queue]')
)
BEGIN
    CREATE INDEX [idx_prov_queue_manual_ticket] ON [irm_provisioning_queue] ([manual_ticket_id]);
END;
