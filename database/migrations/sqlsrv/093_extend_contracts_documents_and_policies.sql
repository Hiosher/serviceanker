-- ============================================================================
-- Migration: 093_extend_contracts_documents_and_policies.sql (MS SQL Server 2017+)
-- Feature: F-110 - Vertragsmanagement-Erweiterung: Optionale Kosten,
--                  Vertragsdokumente & Contract Health & Policies
-- ============================================================================

-- 1. Optionale Kosten-Erfassung pro Vertrag (contracts.has_costs) + einmaliger Backfill
IF COL_LENGTH('contracts', 'has_costs') IS NULL
BEGIN
    ALTER TABLE [contracts]
        ADD [has_costs] BIT NOT NULL CONSTRAINT [df_contracts_has_costs] DEFAULT 1;
    EXEC(N'UPDATE [contracts] SET [has_costs] = 0 WHERE [cost_amount] IS NULL');
END;

-- 2. Kategorisierte Vertragsdokumente (contract_attachments)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'contract_attachments')
BEGIN
    CREATE TABLE [contract_attachments] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [contract_id] INT NOT NULL,
        [uploaded_by_user_id] INT NOT NULL,
        [document_category] NVARCHAR(50) NOT NULL DEFAULT N'other',
        [description] NVARCHAR(255) NULL DEFAULT NULL,
        [original_filename] NVARCHAR(255) NOT NULL,
        [stored_filename] NVARCHAR(255) NOT NULL,
        [mime_type] NVARCHAR(120) NOT NULL,
        [file_size_bytes] INT NOT NULL,
        [sha256_hash] NCHAR(64) NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_ca_contract] FOREIGN KEY ([contract_id]) REFERENCES [contracts] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_ca_user] FOREIGN KEY ([uploaded_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
    );
    CREATE INDEX [idx_ca_contract_created] ON [contract_attachments] ([contract_id], [created_at]);
    CREATE INDEX [idx_ca_contract_category] ON [contract_attachments] ([contract_id], [document_category]);
END;

-- 3. Contract Health & Policy Rules (contract_policy_rules)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'contract_policy_rules')
BEGIN
    CREATE TABLE [contract_policy_rules] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [code] NVARCHAR(64) NOT NULL UNIQUE,
        [name] NVARCHAR(150) NOT NULL,
        [description] NVARCHAR(MAX) NOT NULL,
        [severity] NVARCHAR(20) NOT NULL DEFAULT N'warning',
        [filter_contract_type] NVARCHAR(64) NULL DEFAULT NULL,
        [rule_type] NVARCHAR(64) NOT NULL,
        [parameters] NVARCHAR(MAX) NULL DEFAULT NULL,
        [is_active] BIT NOT NULL DEFAULT 1,
        [is_system] BIT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
    CREATE INDEX [idx_cpr_active] ON [contract_policy_rules] ([is_active]);
    CREATE INDEX [idx_cpr_rule_type] ON [contract_policy_rules] ([rule_type]);
END;

-- 4. Contract Health & Policy Violations (contract_policy_violations)
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'contract_policy_violations')
BEGIN
    CREATE TABLE [contract_policy_violations] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [rule_id] INT NOT NULL,
        [contract_id] INT NOT NULL,
        [violation_message] NVARCHAR(500) NOT NULL,
        [detected_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [resolved_at] DATETIME2 NULL DEFAULT NULL,
        CONSTRAINT [fk_ctrpv_rule] FOREIGN KEY ([rule_id]) REFERENCES [contract_policy_rules] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_ctrpv_contract] FOREIGN KEY ([contract_id]) REFERENCES [contracts] ([id]) ON DELETE CASCADE,
        CONSTRAINT [uk_ctrpv_rule_contract] UNIQUE ([rule_id], [contract_id])
    );
    CREATE INDEX [idx_cpv_contract_resolved] ON [contract_policy_violations] ([contract_id], [resolved_at]);
    CREATE INDEX [idx_cpv_resolved] ON [contract_policy_violations] ([resolved_at]);
END;

-- 5. Standard-Policy-Regeln initial einfügen (9 aktive Systemregeln)
IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_EXPIRED_ACTIVE')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_EXPIRED_ACTIVE', N'Abgelaufener Vertrag noch aktiv', N'Prüft, ob ein aktiver Vertrag ein Enddatum in der Vergangenheit besitzt.', N'critical', NULL, N'expired_while_active', NULL, 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_DEADLINE_CRITICAL')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_DEADLINE_CRITICAL', N'Kritische oder verpasste Kündigungsfrist (<= 30 Tage)', N'Prüft, ob der Kündigungsstichtag eines aktiven Vertrags überschritten ist oder in maximal 30 Tagen erreicht wird.', N'warning', NULL, N'cancellation_deadline_approaching', N'{"max_days":30}', 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_INACTIVE_OWNER')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_INACTIVE_OWNER', N'Verantwortlicher Benutzer inaktiv', N'Prüft, ob der zugeordnete Vertragsverantwortliche noch ein aktives Benutzerkonto besitzt.', N'critical', NULL, N'inactive_responsible_user', NULL, 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_MISSING_MAIN_DOC')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_MISSING_MAIN_DOC', N'Fehlendes Hauptvertrags-Dokument', N'Prüft, ob für aktive Verträge mindestens ein Dokument der Kategorie Hauptvertrag hinterlegt ist.', N'warning', NULL, N'missing_document', N'{"document_category":"main_contract"}', 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_MISSING_AVV_SAAS')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_MISSING_AVV_SAAS', N'Fehlende AVV / Datenschutzvereinbarung (SaaS)', N'Prüft, ob für aktive SaaS-Abonnements ein Dokument der Kategorie AVV / Datenschutz hinterlegt ist.', N'warning', N'saas', N'missing_document', N'{"document_category":"avv_gdpr"}', 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_DECOMMISSIONED_CI')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_DECOMMISSIONED_CI', N'Ausgemustertes CMDB-Asset verknüpft', N'Prüft, ob ein aktiver Vertrag noch mit einem ausgemusterten oder stillgelegten Configuration Item verknüpft ist.', N'warning', NULL, N'decommissioned_asset_linked', NULL, 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_MISSING_COST_AMOUNT')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_MISSING_COST_AMOUNT', N'Fehlender Kostenbetrag bei kostenpflichtigem Vertrag', N'Prüft, ob bei aktiven Verträgen mit aktivierter Kosten-Erfassung ein Kostenbetrag hinterlegt ist.', N'info', NULL, N'missing_cost_amount', NULL, 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_STALE_REVIEW')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_STALE_REVIEW', N'Vertrag lange ungeprüft (> 365 Tage)', N'Prüft, ob ein aktiver Vertrag seit mehr als 365 Tagen nicht mehr aktualisiert oder geprüft wurde.', N'info', NULL, N'stale_contract_review', N'{"max_days":365}', 1, 1);
END;

IF NOT EXISTS (SELECT 1 FROM [contract_policy_rules] WHERE [code] = N'CTR_LICENSE_NON_COMPLIANT')
BEGIN
    INSERT INTO [contract_policy_rules] ([code], [name], [description], [severity], [filter_contract_type], [rule_type], [parameters], [is_active], [is_system])
    VALUES (N'CTR_LICENSE_NON_COMPLIANT', N'Verknüpfter Lizenzpool nicht konform', N'Prüft, ob ein aktiver Vertrag mit einem überbuchten oder abgelaufenen Software-Lizenzpool verknüpft ist.', N'critical', NULL, N'license_non_compliant', NULL, 1, 1);
END;

-- 6. Neue RBAC-Berechtigung: contract.policy_manage
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = N'contract.policy_manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description])
    VALUES (N'contract.policy_manage', N'contract_and_license_management', N'Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen');
END;

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN (N'admin', N'teamlead', N'asset_manager')
  AND p.[slug] = N'contract.policy_manage'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
