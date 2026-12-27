-- ============================================================================
-- Migration: 052_external_cmdb_connectors_and_sync_queue.sql (SQL Server)
-- Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
-- ============================================================================

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'external_source')
BEGIN
    ALTER TABLE [configuration_items] ADD [external_source] NVARCHAR(64) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'external_id')
BEGIN
    ALTER TABLE [configuration_items] ADD [external_id] NVARCHAR(128) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'external_url')
BEGIN
    ALTER TABLE [configuration_items] ADD [external_url] NVARCHAR(512) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'sync_status')
BEGIN
    ALTER TABLE [configuration_items] ADD [sync_status] NVARCHAR(40) NOT NULL DEFAULT 'synced';
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'last_synced_at')
BEGIN
    ALTER TABLE [configuration_items] ADD [last_synced_at] DATETIME2 NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('configuration_items') AND name = 'external_sync_hash')
BEGIN
    ALTER TABLE [configuration_items] ADD [external_sync_hash] NVARCHAR(64) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_ci_external' AND object_id = OBJECT_ID('configuration_items'))
BEGIN
    CREATE INDEX [idx_ci_external] ON [configuration_items] ([external_source], [external_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'cmdb_external_connectors')
BEGIN
    CREATE TABLE [cmdb_external_connectors] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(128) NOT NULL,
        [provider] NVARCHAR(64) NOT NULL DEFAULT 'idoit',
        [api_url] NVARCHAR(512) NOT NULL,
        [api_key_encrypted] NVARCHAR(MAX) NOT NULL,
        [tenant_id] NVARCHAR(64) NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [sync_mode] NVARCHAR(32) NOT NULL DEFAULT 'bidirectional',
        [sync_interval_minutes] INT NOT NULL DEFAULT 30,
        [attribute_mapping_json] NVARCHAR(MAX) NULL,
        [filter_criteria_json] NVARCHAR(MAX) NULL,
        [last_sync_run_at] DATETIME2 NULL,
        [last_sync_status] NVARCHAR(32) NULL,
        [last_error_message] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_connector_active' AND object_id = OBJECT_ID('cmdb_external_connectors'))
BEGIN
    CREATE INDEX [idx_connector_active] ON [cmdb_external_connectors] ([is_active]);
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'cmdb_sync_queue')
BEGIN
    CREATE TABLE [cmdb_sync_queue] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [connector_id] INT NOT NULL,
        [ci_id] INT NOT NULL,
        [direction] NVARCHAR(20) NOT NULL DEFAULT 'outbound',
        [operation] NVARCHAR(64) NOT NULL,
        [payload_json] NVARCHAR(MAX) NOT NULL,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'pending',
        [retry_count] INT NOT NULL DEFAULT 0,
        [max_retries] INT NOT NULL DEFAULT 5,
        [last_error] NVARCHAR(MAX) NULL,
        [scheduled_at] DATETIME2 NOT NULL,
        [processed_at] DATETIME2 NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_sync_queue_connector] FOREIGN KEY ([connector_id]) REFERENCES [cmdb_external_connectors] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_sync_queue_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_sync_queue_status_schedule' AND object_id = OBJECT_ID('cmdb_sync_queue'))
BEGIN
    CREATE INDEX [idx_sync_queue_status_schedule] ON [cmdb_sync_queue] ([status], [scheduled_at]);
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'cmdb_sync_conflicts')
BEGIN
    CREATE TABLE [cmdb_sync_conflicts] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [queue_id] INT NULL,
        [ci_id] INT NOT NULL,
        [conflict_type] NVARCHAR(64) NOT NULL DEFAULT 'concurrent_modification',
        [local_payload_json] NVARCHAR(MAX) NOT NULL,
        [remote_payload_json] NVARCHAR(MAX) NOT NULL,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'open',
        [resolved_by] INT NULL,
        [resolution_notes] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [resolved_at] DATETIME2 NULL,
        CONSTRAINT [fk_conflict_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_conflict_queue] FOREIGN KEY ([queue_id]) REFERENCES [cmdb_sync_queue] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_conflict_resolver] FOREIGN KEY ([resolved_by]) REFERENCES [users] ([id]) ON DELETE SET NULL
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_conflict_status' AND object_id = OBJECT_ID('cmdb_sync_conflicts'))
BEGIN
    CREATE INDEX [idx_conflict_status] ON [cmdb_sync_conflicts] ([status]);
END;

MERGE [permissions] AS target
USING (VALUES
    ('cmdb.external.manage',            'cmdb', 'Externe CMDB-Connectors verwalten und Credentials pflegen'),
    ('cmdb.external.sync',              'cmdb', 'Manuelle CMDB-Synchronisation auslösen und Status prüfen'),
    ('cmdb.external.resolve_conflicts', 'cmdb', 'CMDB-Attributkonflikte einsehen und auflösen')
) AS source ([slug], [module], [description])
ON target.[slug] = source.[slug]
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description]) VALUES (source.[slug], source.[module], source.[description]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('cmdb.external.manage', 'cmdb.external.sync', 'cmdb.external.resolve_conflicts')
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN ('cmdb.external.sync', 'cmdb.external.resolve_conflicts')
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

