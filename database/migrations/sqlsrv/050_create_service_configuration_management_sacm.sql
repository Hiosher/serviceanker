-- ============================================================================
-- Migration: 050_create_service_configuration_management_sacm.sql (SQL Server)
-- Feature: F-043 - Service Configuration Management (SACM) – Baselines, Drift-Erkennung, Interaktive Topologie & Change-Kopplung
-- ============================================================================

-- 1. Configuration Baselines (Freigegebene Soll-Stände)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_baselines')
BEGIN
    CREATE TABLE [ci_baselines] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [baseline_number] NVARCHAR(32) NOT NULL UNIQUE,
        [name] NVARCHAR(150) NOT NULL,
        [description] NVARCHAR(MAX) NULL,
        [service_ci_id] INT NULL,
        [status] NVARCHAR(30) NOT NULL DEFAULT 'draft',
        [approved_by] INT NULL,
        [approved_at] DATETIME2 NULL,
        [created_by] INT NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_base_service_ci] FOREIGN KEY ([service_ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_base_approver] FOREIGN KEY ([approved_by]) REFERENCES [users] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_base_creator] FOREIGN KEY ([created_by]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_base_status' AND object_id = OBJECT_ID('ci_baselines'))
BEGIN
    CREATE INDEX [idx_base_status] ON [ci_baselines] ([status]);
END;

-- 2. Baseline Items (Eingefrorener CI-Schnappschuss)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_baseline_items')
BEGIN
    CREATE TABLE [ci_baseline_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [baseline_id] INT NOT NULL,
        [ci_id] INT NOT NULL,
        [snapshot_data] NVARCHAR(MAX) NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_baseitem_baseline] FOREIGN KEY ([baseline_id]) REFERENCES [ci_baselines] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_baseitem_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [uk_base_ci] UNIQUE ([baseline_id], [ci_id])
    );
END;

-- 3. Configuration Drift Tracking (Erkannte Abweichungen)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_drifts')
BEGIN
    CREATE TABLE [ci_drifts] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_id] INT NOT NULL,
        [baseline_id] INT NULL,
        [change_id] INT NULL,
        [drift_type] NVARCHAR(40) NOT NULL,
        [field_name] NVARCHAR(100) NOT NULL,
        [expected_value] NVARCHAR(MAX) NULL,
        [actual_value] NVARCHAR(MAX) NULL,
        [status] NVARCHAR(30) NOT NULL DEFAULT 'detected',
        [detected_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [resolved_by] INT NULL,
        [resolved_at] DATETIME2 NULL,
        [resolution_notes] NVARCHAR(MAX) NULL,
        CONSTRAINT [fk_drift_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_drift_baseline] FOREIGN KEY ([baseline_id]) REFERENCES [ci_baselines] ([id]),
        CONSTRAINT [fk_drift_change] FOREIGN KEY ([change_id]) REFERENCES [tickets] ([id]),
        CONSTRAINT [fk_drift_resolver] FOREIGN KEY ([resolved_by]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_drift_status' AND object_id = OBJECT_ID('ci_drifts'))
BEGIN
    CREATE INDEX [idx_drift_status] ON [ci_drifts] ([status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_drift_ci_field' AND object_id = OBJECT_ID('ci_drifts'))
BEGIN
    CREATE INDEX [idx_drift_ci_field] ON [ci_drifts] ([ci_id], [field_name]);
END;

-- 4. Geplante CI-Attributänderungen im Change Management
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_change_attributes')
BEGIN
    CREATE TABLE [ci_change_attributes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [change_id] INT NOT NULL,
        [ci_id] INT NOT NULL,
        [attribute_key] NVARCHAR(100) NOT NULL,
        [planned_value] NVARCHAR(MAX) NOT NULL,
        [previous_value] NVARCHAR(MAX) NULL,
        [applied_at] DATETIME2 NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_cca_change] FOREIGN KEY ([change_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_cca_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_cca_change_ci' AND object_id = OBJECT_ID('ci_change_attributes'))
BEGIN
    CREATE INDEX [idx_cca_change_ci] ON [ci_change_attributes] ([change_id], [ci_id]);
END;

-- 5. Configuration Health & Policy Rules
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_policy_rules')
BEGIN
    CREATE TABLE [ci_policy_rules] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [code] NVARCHAR(50) NOT NULL UNIQUE,
        [name] NVARCHAR(150) NOT NULL,
        [description] NVARCHAR(MAX) NOT NULL,
        [severity] NVARCHAR(20) NOT NULL DEFAULT 'warning',
        [filter_ci_type] NVARCHAR(50) NULL,
        [rule_type] NVARCHAR(50) NOT NULL,
        [parameters] NVARCHAR(MAX) NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ci_policy_violations')
BEGIN
    CREATE TABLE [ci_policy_violations] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [rule_id] INT NOT NULL,
        [ci_id] INT NOT NULL,
        [violation_message] NVARCHAR(255) NOT NULL,
        [detected_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [resolved_at] DATETIME2 NULL,
        CONSTRAINT [fk_cpv_rule] FOREIGN KEY ([rule_id]) REFERENCES [ci_policy_rules] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_cpv_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE,
        CONSTRAINT [uk_rule_ci] UNIQUE ([rule_id], [ci_id])
    );
END;

-- Standard-Policy-Regeln initial einfügen
IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = 'RULE_OWNER')
BEGIN
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [rule_type], [parameters])
    VALUES ('RULE_OWNER', 'Fehlender Verantwortlicher (Owner)', 'Prüft, ob für das CI ein fachlicher oder technischer Verantwortlicher hinterlegt ist.', 'warning', NULL, 'missing_owner', NULL);
END;

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = 'RULE_RELATION')
BEGIN
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [rule_type], [parameters])
    VALUES ('RULE_RELATION', 'Verwaistes CI (Keine Beziehungen)', 'Prüft, ob das CI mit übergeordneten Services oder Unterkomponenten verknüpft ist.', 'info', NULL, 'missing_relationship', NULL);
END;

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = 'RULE_CONTRACT')
BEGIN
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [rule_type], [parameters])
    VALUES ('RULE_CONTRACT', 'Fehlender Wartungsvertrag (Hardware)', 'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.', 'warning', 'hardware', 'unlinked_contract', NULL);
END;

IF NOT EXISTS (SELECT 1 FROM [ci_policy_rules] WHERE [code] = 'RULE_STALE')
BEGIN
    INSERT INTO [ci_policy_rules] ([code], [name], [description], [severity], [filter_ci_type], [rule_type], [parameters])
    VALUES ('RULE_STALE', 'Veralteter Datenbestand (> 180 Tage)', 'Prüft, ob das CI seit mehr als 180 Tagen weder aktualisiert noch per Discovery synchronisiert wurde.', 'info', NULL, 'lifecycle_stale', '{"max_days": 180}');
END;

-- 6. Neue RBAC-Berechtigungen für SACM registrieren
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.baseline_manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('cmdb.baseline_manage', 'cmdb', 'Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.drift_manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('cmdb.drift_manage', 'cmdb', 'Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.drift_view')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('cmdb.drift_view', 'cmdb', 'Erkannte Configuration Drifts und Abweichungen einsehen');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.policy_manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('cmdb.policy_manage', 'cmdb', 'Configuration Health & Policy-Regeln verwalten und manuell ausführen');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'cmdb.topology_view')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('cmdb.topology_view', 'cmdb', 'Interaktive Topologie- und Blast-Radius-Karten einsehen');
END;

-- 7. Berechtigungen den Rollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'cmdb.baseline_manage', 'cmdb.drift_manage', 'cmdb.drift_view', 'cmdb.policy_manage', 'cmdb.topology_view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.topology_view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'cmdb.drift_view', 'cmdb.topology_view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'approver' AND p.[slug] IN (
    'cmdb.baseline_manage', 'cmdb.topology_view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'cmdb.drift_view', 'cmdb.topology_view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

