-- ============================================================================
-- Migration: 025_create_identity_and_rights_management_irm.sql
-- Feature: 014 - Identity & Rights Management (IRM / IGA)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: org_positions (Organisatorische Stellen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[org_positions]', N'U') IS NULL
CREATE TABLE [org_positions] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(150) NOT NULL,
    [code] NVARCHAR(50) NOT NULL UNIQUE,
    [description] NVARCHAR(MAX) NULL,
    [department] NVARCHAR(100) NULL,
    [supervisor_position_id] INT NULL,
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_org_pos_supervisor] FOREIGN KEY ([supervisor_position_id])
        REFERENCES [org_positions]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: user_positions (Zuordnung Mitarbeiter <-> Stellen 1..n)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[user_positions]', N'U') IS NULL
CREATE TABLE [user_positions] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NOT NULL,
    [position_id] INT NOT NULL,
    [is_primary] BIT NOT NULL DEFAULT 1,
    [valid_from] DATE NOT NULL,
    [valid_until] DATE NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_user_pos_user] FOREIGN KEY ([user_id]) REFERENCES [users]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_user_pos_pos] FOREIGN KEY ([position_id]) REFERENCES [org_positions]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [uq_user_pos_period] UNIQUE ([user_id], [position_id], [valid_from])
) ;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: configuration_items (Verantwortlichkeiten Fach & Berechtigungsmanager)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('configuration_items', 'business_owner_id') IS NULL
    ALTER TABLE [configuration_items] ADD [business_owner_id] INT NULL;
IF COL_LENGTH('configuration_items', 'access_manager_id') IS NULL
    ALTER TABLE [configuration_items] ADD [access_manager_id] INT NULL;
IF OBJECT_ID(N'[fk_ci_business_owner]', N'F') IS NULL
    ALTER TABLE [configuration_items] ADD CONSTRAINT [fk_ci_business_owner] FOREIGN KEY ([business_owner_id]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;
IF OBJECT_ID(N'[fk_ci_access_manager]', N'F') IS NULL
    ALTER TABLE [configuration_items] ADD CONSTRAINT [fk_ci_access_manager] FOREIGN KEY ([access_manager_id]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: irm_entitlements (Berechtigungen / Rollen an CIs)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_entitlements]', N'U') IS NULL
CREATE TABLE [irm_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ci_id] INT NOT NULL,
    [name] NVARCHAR(150) NOT NULL,
    [identifier] NVARCHAR(100) NOT NULL,
    [description] NVARCHAR(MAX) NULL,
    [risk_level] NVARCHAR(20) NOT NULL DEFAULT 'low',
    [is_auto_provisionable] BIT NOT NULL DEFAULT 0,
    [provisioning_type] NVARCHAR(30) NOT NULL DEFAULT 'manual_ticket',
    [provisioning_target] NVARCHAR(255) NULL,
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_entitlement_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [uq_ci_entitlement] UNIQUE ([ci_id], [identifier])
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: irm_position_entitlements (Sollkonzept: Stelle <-> Berechtigungen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_position_entitlements]', N'U') IS NULL
CREATE TABLE [irm_position_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [position_id] INT NOT NULL,
    [entitlement_id] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_pos_ent_pos] FOREIGN KEY ([position_id]) REFERENCES [org_positions]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_pos_ent_ent] FOREIGN KEY ([entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [uq_pos_ent] UNIQUE ([position_id], [entitlement_id])
) ;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: irm_user_entitlements (Ist-Zuweisungen der Benutzer)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_user_entitlements]', N'U') IS NULL
CREATE TABLE [irm_user_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NOT NULL,
    [entitlement_id] INT NOT NULL,
    [assignment_type] NVARCHAR(30) NOT NULL DEFAULT 'position_based',
    [source_position_id] INT NULL,
    [ticket_id] INT NULL,
    [status] NVARCHAR(30) NOT NULL DEFAULT 'pending_provisioning',
    [valid_from] DATE NOT NULL,
    [valid_until] DATE NULL,
    [last_certified_at] DATETIME2 NULL DEFAULT NULL,
    [last_certified_by] INT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_user_ent_user] FOREIGN KEY ([user_id]) REFERENCES [users]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_user_ent_ent] FOREIGN KEY ([entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_user_ent_pos] FOREIGN KEY ([source_position_id]) REFERENCES [org_positions]([id]) ON DELETE SET NULL ON UPDATE NO ACTION,
    CONSTRAINT [fk_user_ent_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_user_ent_certifier] FOREIGN KEY ([last_certified_by]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    INDEX [idx_user_ent_lookup] ([user_id], [status])
) ;

-- ----------------------------------------------------------------------------
-- 7. Tabelle: irm_provisioning_queue (Asynchrone Provisioning-Queue)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_provisioning_queue]', N'U') IS NULL
CREATE TABLE [irm_provisioning_queue] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_entitlement_id] INT NOT NULL,
    [action] NVARCHAR(20) NOT NULL,
    [status] NVARCHAR(20) NOT NULL DEFAULT 'pending',
    [attempts] INT NOT NULL DEFAULT 0,
    [error_message] NVARCHAR(MAX) NULL,
    [scheduled_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [processed_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_prov_queue_ent] FOREIGN KEY ([user_entitlement_id]) REFERENCES [irm_user_entitlements]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    INDEX [idx_prov_queue_status] ([status], [scheduled_at])
) ;

-- ----------------------------------------------------------------------------
-- 8. Tabellen: Rezertifizierungs-Kampagnen & Items (Access Reviews)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_certification_campaigns]', N'U') IS NULL
CREATE TABLE [irm_certification_campaigns] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(150) NOT NULL,
    [ci_id] INT NOT NULL,
    [reviewer_id] INT NOT NULL,
    [deadline] DATE NOT NULL,
    [status] NVARCHAR(20) NOT NULL DEFAULT 'active',
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_camp_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_camp_reviewer] FOREIGN KEY ([reviewer_id]) REFERENCES [users]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

IF OBJECT_ID(N'[irm_certification_items]', N'U') IS NULL
CREATE TABLE [irm_certification_items] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [campaign_id] INT NOT NULL,
    [user_entitlement_id] INT NOT NULL,
    [decision] NVARCHAR(20) NOT NULL DEFAULT 'pending',
    [comment] NVARCHAR(MAX) NULL,
    [decided_at] DATETIME2 NULL DEFAULT NULL,
    [decided_by] INT NULL,
    CONSTRAINT [fk_cert_item_camp] FOREIGN KEY ([campaign_id]) REFERENCES [irm_certification_campaigns]([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_cert_item_ent] FOREIGN KEY ([user_entitlement_id]) REFERENCES [irm_user_entitlements]([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_cert_item_decided_by] FOREIGN KEY ([decided_by]) REFERENCES [users]([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 9. Berechtigungen (Permissions) & Rollen-Zuweisung
-- ----------------------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.admin')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.admin', 'irm', N'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.positions.manage')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.positions.manage', 'irm', N'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.entitlements.manage')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.entitlements.manage', 'irm', N'Berechtigungen an CIs und Soll-Matrix verwalten');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.ci.manage_entitlements')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.ci.manage_entitlements', 'irm', N'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.certification.review')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.certification.review', 'irm', N'Periodische Rezertifizierungen (Access Reviews) durchführen');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.fulfillment.process')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.fulfillment.process', 'irm', N'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.team.view_rights')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.team.view_rights', 'irm', N'Ist-Berechtigungen unterstellter Mitarbeiter einsehen');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.requests.approve_supervisor')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.requests.approve_supervisor', 'irm', N'Disziplinarische Freigabe von Berechtigungsanträgen');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.catalog.request')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.catalog.request', 'irm', N'Berechtigungen über den Service-Katalog anfordern');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.audit.view')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.audit.view', 'irm', N'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen');
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'irm.reports.export')
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('irm.reports.export', 'irm', N'IRM-Berichte und Soll-Ist-Abweichungen exportieren');

-- Admin erhält alle IRM-Rechte
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[module] = 'irm'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Teamlead (Führungskraft)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'irm.team.view_rights',
    'irm.requests.approve_supervisor',
    'irm.ci.manage_entitlements',
    'irm.certification.review',
    'irm.catalog.request'
)
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Approver (Genehmiger)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'approver' AND p.[slug] IN (
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.catalog.request'
)
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Agent (Bearbeiter / Berechtigungsmanager)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'irm.fulfillment.process',
    'irm.catalog.request'
)
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Revisor (Prüfer)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'irm.catalog.request',
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.audit.view',
    'irm.reports.export'
)
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Requester (Melder)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'requester' AND p.[slug] = 'irm.catalog.request'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- ----------------------------------------------------------------------------
-- 10. Standard Service-Katalog-Leistung für Berechtigungsantrag
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [service_catalog_items] WHERE [slug] = 'irm-access-request')
    UPDATE [service_catalog_items]
    SET [name] = N'Berechtigung anfordern',
        [category] = N'Zugriff & Identität',
        [description] = N'Standardisierter Antrag auf Anwendungskonten, Rollen oder Gruppenberechtigungen mit automatisierter Soll-Prüfung.',
        [form_schema] = N'[
            {"name": "ci_id", "label": "Anwendung / System (CI)", "type": "cmdb_ci", "required": true},
            {"name": "entitlement_id", "label": "Gewünschte Berechtigung", "type": "number", "required": true},
            {"name": "target_user_id", "label": "Berechtigungsempfänger (Benutzer-ID)", "type": "number", "required": true},
            {"name": "validity_type", "label": "Gültigkeitsdauer", "type": "select", "required": true, "options": ["permanent", "temporary"]},
            {"name": "valid_until", "label": "Befristet bis (Stichtag)", "type": "date", "required": false},
            {"name": "justification", "label": "Begründung des Zugriffs", "type": "textarea", "required": true}
        ]'
    WHERE [slug] = 'irm-access-request';
ELSE
    INSERT INTO [service_catalog_items] (
        [slug], [template_type], [name], [category], [description], [default_title_prefix],
        [form_schema], [default_impact], [default_urgency], [default_priority], [requires_approval], [is_public], [sort_order], [is_active]
    ) VALUES (
        'irm-access-request',
        'service_request',
        N'Berechtigung anfordern',
        N'Zugriff & Identität',
        N'Standardisierter Antrag auf Anwendungskonten, Rollen oder Gruppenberechtigungen mit automatisierter Soll-Prüfung.',
        N'Berechtigungsantrag: ',
        N'[
            {"name": "ci_id", "label": "Anwendung / System (CI)", "type": "cmdb_ci", "required": true},
            {"name": "entitlement_id", "label": "Gewünschte Berechtigung", "type": "number", "required": true},
            {"name": "target_user_id", "label": "Berechtigungsempfänger (Benutzer-ID)", "type": "number", "required": true},
            {"name": "validity_type", "label": "Gültigkeitsdauer", "type": "select", "required": true, "options": ["permanent", "temporary"]},
            {"name": "valid_until", "label": "Befristet bis (Stichtag)", "type": "date", "required": false},
            {"name": "justification", "label": "Begründung des Zugriffs", "type": "textarea", "required": true}
        ]',
        'low',
        'medium',
        'p3_medium',
        1,
        1,
        20,
        1
    );
