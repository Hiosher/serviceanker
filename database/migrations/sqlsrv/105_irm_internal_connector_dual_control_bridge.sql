-- ============================================================================
-- Migration: 105_irm_internal_connector_dual_control_bridge.sql (MS SQL Server 2017+)
-- Beschreibung: Bidirektionale 4-Augen-Prinzip-Brücke für den integrierten
--               ServiceAnker-IRM-Konnektor (`permission_grant_request_id` sowie
--               `requested_by_user_id` als Erstauge; `status` ist bereits
--               NVARCHAR(20) und nimmt `awaiting_approval` [17 Zeichen] direkt auf) (F-125)
-- ============================================================================

-- 1. Erweiterung: irm_provisioning_queue.permission_grant_request_id
IF COL_LENGTH('irm_provisioning_queue', 'permission_grant_request_id') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD [permission_grant_request_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_prov_queue_pgr]', N'F') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD CONSTRAINT [fk_prov_queue_pgr]
        FOREIGN KEY ([permission_grant_request_id])
        REFERENCES [permission_grant_requests]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_prov_queue_pgr' AND object_id = OBJECT_ID(N'[irm_provisioning_queue]')
)
BEGIN
    CREATE INDEX [idx_prov_queue_pgr] ON [irm_provisioning_queue] ([permission_grant_request_id]);
END;

-- 2. Erweiterung: irm_provisioning_queue.requested_by_user_id
IF COL_LENGTH('irm_provisioning_queue', 'requested_by_user_id') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD [requested_by_user_id] INT NULL DEFAULT NULL;
END;

IF OBJECT_ID(N'[fk_prov_queue_requester]', N'F') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD CONSTRAINT [fk_prov_queue_requester]
        FOREIGN KEY ([requested_by_user_id])
        REFERENCES [users]([id])
        ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_prov_queue_requester' AND object_id = OBJECT_ID(N'[irm_provisioning_queue]')
)
BEGIN
    CREATE INDEX [idx_prov_queue_requester] ON [irm_provisioning_queue] ([requested_by_user_id]);
END;
