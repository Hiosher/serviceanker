-- ============================================================================
-- Migration: 104_add_irm_internal_serviceanker_connector.sql (MS SQL Server 2017+)
-- Beschreibung: Integrierter In-Process ServiceAnker-Provisionierungs-Konnektor
--               im IRM (`connector_type`, `is_system` sowie vorbereiteter
--               System-Konnektor-Datensatz, initial inaktiv) (F-124)
-- ============================================================================

-- 1. Erweiterung: irm_provisioning_connectors.connector_type & is_system
IF COL_LENGTH('irm_provisioning_connectors', 'connector_type') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_connectors]
        ADD [connector_type] NVARCHAR(40) NOT NULL CONSTRAINT [DF_irm_prov_conn_type] DEFAULT N'webhook';
END;

IF COL_LENGTH('irm_provisioning_connectors', 'is_system') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_connectors]
        ADD [is_system] BIT NOT NULL CONSTRAINT [DF_irm_prov_conn_is_system] DEFAULT 0;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_irm_prov_conn_type_system' AND object_id = OBJECT_ID(N'[irm_provisioning_connectors]')
)
BEGIN
    CREATE INDEX [idx_irm_prov_conn_type_system]
        ON [irm_provisioning_connectors] ([connector_type], [is_system]);
END;

-- 2. Hinweis: irm_entitlements.provisioning_type ist unter MS SQL Server bereits NVARCHAR(30)
--    und nimmt den neuen Wert 'internal_serviceanker' direkt auf.

-- 3. Vorbereiteter System-Konnektor (idempotent, initial inaktiv ohne CI)
IF NOT EXISTS (
    SELECT 1 FROM [irm_provisioning_connectors]
    WHERE [connector_type] = N'internal_serviceanker'
)
BEGIN
    INSERT INTO [irm_provisioning_connectors]
        ([name], [connector_type], [ci_id], [target_url], [http_method], [auth_type], [auth_header_name], [auth_secret_encrypted], [timeout_seconds], [is_active], [is_system], [created_at], [updated_at])
    VALUES
        (N'ServiceAnker (Integriert)', N'internal_serviceanker', NULL, N'internal://serviceanker', N'INTERNAL', N'none', NULL, NULL, 10, 0, 1, SYSUTCDATETIME(), SYSUTCDATETIME());
END;
