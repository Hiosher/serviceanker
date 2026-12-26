-- ============================================================================
-- Migration: 095_extend_cmdb_health_policies.sql (MS SQL Server 2017+)
-- Feature: F-113 - Konfigurierbare CMDB Health & Policies (Regel-Baukasten,
--                  erweiterte Prüftypen, Multi-CI-Typ-/Status-Filter & RBAC)
-- ============================================================================

-- 1. Schema-Erweiterung ci_policy_rules
-- Unique-Constraint auf [code] für Spaltenerweiterung temporär droppen & neu erstellen
IF COL_LENGTH('ci_policy_rules', 'code') < 128
BEGIN
    DECLARE @uqName SYSNAME;
    SELECT TOP 1 @uqName = kc.name
    FROM sys.key_constraints kc
    INNER JOIN sys.index_columns ic
        ON ic.object_id = kc.parent_object_id AND ic.index_id = kc.unique_index_id
    INNER JOIN sys.columns c
        ON c.object_id = ic.object_id AND c.column_id = ic.column_id
    WHERE kc.parent_object_id = OBJECT_ID('ci_policy_rules')
      AND kc.type = 'UQ'
      AND c.name = 'code';

    IF @uqName IS NOT NULL
    BEGIN
        DECLARE @dropSql NVARCHAR(MAX) = N'ALTER TABLE [ci_policy_rules] DROP CONSTRAINT ' + QUOTENAME(@uqName) + N';';
        EXEC sp_executesql @dropSql;
    END;

    ALTER TABLE [ci_policy_rules] ALTER COLUMN [code] NVARCHAR(64) NOT NULL;
    ALTER TABLE [ci_policy_rules] ADD CONSTRAINT [uk_ci_policy_rules_code] UNIQUE ([code]);
END;

IF COL_LENGTH('ci_policy_rules', 'filter_ci_type') <> -1
BEGIN
    ALTER TABLE [ci_policy_rules] ALTER COLUMN [filter_ci_type] NVARCHAR(MAX) NULL;
END;

IF COL_LENGTH('ci_policy_rules', 'rule_type') < 128
BEGIN
    ALTER TABLE [ci_policy_rules] ALTER COLUMN [rule_type] NVARCHAR(64) NOT NULL;
END;

IF COL_LENGTH('ci_policy_rules', 'filter_ci_status') IS NULL
BEGIN
    ALTER TABLE [ci_policy_rules]
        ADD [filter_ci_status] NVARCHAR(32) NULL DEFAULT NULL;
END;

IF COL_LENGTH('ci_policy_rules', 'is_system') IS NULL
BEGIN
    ALTER TABLE [ci_policy_rules]
        ADD [is_system] TINYINT NOT NULL CONSTRAINT [df_ci_policy_rules_is_system] DEFAULT 0;
END;

IF COL_LENGTH('ci_policy_rules', 'updated_at') IS NULL
BEGIN
    ALTER TABLE [ci_policy_rules]
        ADD [updated_at] DATETIME2 NOT NULL CONSTRAINT [df_ci_policy_rules_updated_at] DEFAULT SYSUTCDATETIME();
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ci_policy_rules')
      AND name = 'idx_cpr_cmdb_rule_type'
)
BEGIN
    CREATE INDEX [idx_cpr_cmdb_rule_type] ON [ci_policy_rules] ([rule_type]);
END;

-- 2. Schema-Erweiterung ci_policy_violations
IF COL_LENGTH('ci_policy_violations', 'violation_message') < 1000
BEGIN
    ALTER TABLE [ci_policy_violations] ALTER COLUMN [violation_message] NVARCHAR(500) NOT NULL;
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE object_id = OBJECT_ID('ci_policy_violations')
      AND name = 'idx_ci_pv_ci_resolved'
)
BEGIN
    CREATE INDEX [idx_ci_pv_ci_resolved] ON [ci_policy_violations] ([ci_id], [resolved_at]);
END;

-- 3. Bestehende 4 Standardregeln als Systemregeln markieren & RULE_CONTRACT-Alt-Bug beheben
UPDATE [ci_policy_rules]
SET [is_system] = 1
WHERE [code] IN (N'RULE_OWNER', N'RULE_RELATION', N'RULE_CONTRACT', N'RULE_STALE');

UPDATE [ci_policy_rules]
SET [filter_ci_type] = N'["server","workstation","network"]',
    [filter_ci_status] = COALESCE([filter_ci_status], N'operational'),
    [description] = CASE
        WHEN [description] = N'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.'
        THEN N'Prüft, ob für produktive Server-, Workstation- oder Netzwerk-Assets ein aktiver Wartungs- oder Supportvertrag verknüpft ist.'
        ELSE [description]
    END
WHERE [code] = N'RULE_CONTRACT'
  AND [filter_ci_type] = N'hardware';

-- 4. 6 neue geschützte Standardregeln (initial deaktiviert: is_active = 0)
IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_INACTIVE_OWNER')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_INACTIVE_OWNER', N'Inaktiver Verantwortlicher oder unbesetzte Stelle', N'Prüft, ob zugeordnete Verantwortliche (Tech-/Business-Owner, Berechtigungsmanager) noch aktiv sind und zugeordnete Stellen mindestens einen aktiven Stelleninhaber besitzen.', N'critical', NULL, NULL, N'inactive_owner', NULL, 0, 1);

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_MISSING_ASSET_TAG')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_MISSING_ASSET_TAG', N'Fehlende Inventarnummer (Asset-Tag)', N'Prüft, ob für Server-, Workstation- oder Netzwerk-Assets eine Inventarnummer (Asset-Tag) hinterlegt ist.', N'info', N'["server","workstation","network"]', NULL, N'missing_field', N'{"field_key":"core:asset_tag"}', 0, 1);

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_MISSING_BASELINE')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_MISSING_BASELINE', N'Fehlende freigegebene Baseline', N'Prüft, ob ein produktives CI in mindestens einer genehmigten oder aktiven Configuration Baseline erfasst ist.', N'warning', NULL, N'operational', N'missing_baseline', NULL, 0, 1);

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_OPEN_DRIFT')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_OPEN_DRIFT', N'Offener Configuration Drift', N'Prüft, ob für das CI unaufgelöste Konfigurationsabweichungen (Drifts) vorliegen.', N'warning', NULL, NULL, N'open_drift', N'{"max_days":0}', 0, 1);

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_UNKNOWN_ACCESS_CONTROL')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_UNKNOWN_ACCESS_CONTROL', N'Ungeklärter Zugriffskontroll-Status', N'Prüft, ob am CI bereits geklärt wurde, ob es ein Berechtigungssystem für die Rezertifizierung darstellt.', N'warning', NULL, NULL, N'unknown_access_control', NULL, 0, 1);

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = N'RULE_EXPOSED_CRITICAL')
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [filter_ci_status], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'RULE_EXPOSED_CRITICAL', N'Exponiertes / hochkritisches CI ohne Mindest-Absicherung', N'Prüft, ob exponierte CIs (Internet/DMZ) ab hoher Kritikalität über Verantwortlichen, freigegebene Baseline und geklärte Zugriffskontrolle verfügen.', N'critical', NULL, N'operational', N'exposed_critical_ci', N'{"min_criticality":"high","network_exposures":["internet_exposed","dmz"],"required_safeguards":["owner","baseline","access_control_classified"]}', 0, 1);

-- 5. RBAC: cmdb.policy_manage standardmäßig auch an teamlead & asset_manager vergeben
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN (N'admin', N'teamlead', N'asset_manager')
  AND p.[slug] = N'cmdb.policy_manage'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
