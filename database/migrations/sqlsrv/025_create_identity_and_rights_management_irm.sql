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
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT [fk_org_pos_supervisor] FOREIGN KEY ([supervisor_position_id]) 
        REFERENCES [org_positions]([id]) ON DELETE RESTRICT
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: user_positions (Zuordnung Mitarbeiter <-> Stellen 1..n)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[user_positions]', N'U') IS NULL
CREATE TABLE [user_positions] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NOT NULL,
    [position_id] INT NOT NULL,
    [is_primary] TINYINT(1) NOT NULL DEFAULT 1,
    [valid_from] DATE NOT NULL,
    [valid_until] DATE NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT [fk_user_pos_user] FOREIGN KEY ([user_id]) REFERENCES [users]([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_user_pos_pos] FOREIGN KEY ([position_id]) REFERENCES [org_positions]([id]) ON DELETE RESTRICT,
    UNIQUE KEY [uq_user_pos_period] ([user_id], [position_id], [valid_from])
) ;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: configuration_items (Verantwortlichkeiten Fach & Berechtigungsmanager)
-- ----------------------------------------------------------------------------
SET @col_ci_bo_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'configuration_items' 
      AND column_name = 'business_owner_id'
);
SET @sql_col_ci_bo = IF(
    @col_ci_bo_exists = 0,
    'ALTER TABLE [configuration_items] ADD COLUMN [business_owner_id] INT NULL AFTER [owner_id], ADD COLUMN [access_manager_id] INT NULL AFTER [business_owner_id], ADD CONSTRAINT [fk_ci_business_owner] FOREIGN KEY ([business_owner_id]) REFERENCES [users]([id]) ON DELETE SET NULL, ADD CONSTRAINT [fk_ci_access_manager] FOREIGN KEY ([access_manager_id]) REFERENCES [users]([id]) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_col_ci_bo FROM @sql_col_ci_bo;
EXECUTE stmt_col_ci_bo;
DEALLOCATE PREPARE stmt_col_ci_bo;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: irm_entitlements (Berechtigungen / Rollen an CIs)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_entitlements]', N'U') IS NULL
CREATE TABLE [irm_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ci_id] INT NOT NULL,
    [name] NVARCHAR(150) NOT NULL,
    [identifier] NVARCHAR(100) NOT NULL ,
    [description] NVARCHAR(MAX) NULL,
    [risk_level] ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'low',
    [is_auto_provisionable] TINYINT(1) NOT NULL DEFAULT 0,
    [provisioning_type] ENUM('ldap_group', 'manual_ticket', 'webhook') NOT NULL DEFAULT 'manual_ticket',
    [provisioning_target] NVARCHAR(255) NULL ,
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT [fk_entitlement_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE RESTRICT,
    UNIQUE KEY [uq_ci_entitlement] ([ci_id], [identifier])
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: irm_position_entitlements (Sollkonzept: Stelle <-> Berechtigungen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_position_entitlements]', N'U') IS NULL
CREATE TABLE [irm_position_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [position_id] INT NOT NULL,
    [entitlement_id] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT [fk_pos_ent_pos] FOREIGN KEY ([position_id]) REFERENCES [org_positions]([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_pos_ent_ent] FOREIGN KEY ([entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE CASCADE,
    UNIQUE KEY [uq_pos_ent] ([position_id], [entitlement_id])
) ;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: irm_user_entitlements (Ist-Zuweisungen der Benutzer)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_user_entitlements]', N'U') IS NULL
CREATE TABLE [irm_user_entitlements] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NOT NULL,
    [entitlement_id] INT NOT NULL,
    [assignment_type] ENUM('position_based', 'direct_exception') NOT NULL DEFAULT 'position_based',
    [source_position_id] INT NULL ,
    [ticket_id] INT NULL ,
    [status] ENUM('active', 'pending_provisioning', 'pending_revocation', 'revoked', 'expired') NOT NULL DEFAULT 'pending_provisioning',
    [valid_from] DATE NOT NULL,
    [valid_until] DATE NULL,
    [last_certified_at] DATETIME2 NULL DEFAULT NULL,
    [last_certified_by] INT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT [fk_user_ent_user] FOREIGN KEY ([user_id]) REFERENCES [users]([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_user_ent_ent] FOREIGN KEY ([entitlement_id]) REFERENCES [irm_entitlements]([id]) ON DELETE RESTRICT,
    CONSTRAINT [fk_user_ent_pos] FOREIGN KEY ([source_position_id]) REFERENCES [org_positions]([id]) ON DELETE SET NULL,
    CONSTRAINT [fk_user_ent_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets]([id]) ON DELETE SET NULL,
    CONSTRAINT [fk_user_ent_certifier] FOREIGN KEY ([last_certified_by]) REFERENCES [users]([id]) ON DELETE SET NULL,
    INDEX [idx_user_ent_lookup] ([user_id], [status])
) ;

-- ----------------------------------------------------------------------------
-- 7. Tabelle: irm_provisioning_queue (Asynchrone Provisioning-Queue)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[irm_provisioning_queue]', N'U') IS NULL
CREATE TABLE [irm_provisioning_queue] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_entitlement_id] INT NOT NULL,
    [action] ENUM('grant', 'revoke') NOT NULL,
    [status] ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    [attempts] INT NOT NULL DEFAULT 0,
    [error_message] NVARCHAR(MAX) NULL,
    [scheduled_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [processed_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT [fk_prov_queue_ent] FOREIGN KEY ([user_entitlement_id]) REFERENCES [irm_user_entitlements]([id]) ON DELETE CASCADE,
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
    [status] ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT [fk_camp_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items]([id]) ON DELETE RESTRICT,
    CONSTRAINT [fk_camp_reviewer] FOREIGN KEY ([reviewer_id]) REFERENCES [users]([id]) ON DELETE RESTRICT
) ;

IF OBJECT_ID(N'[irm_certification_items]', N'U') IS NULL
CREATE TABLE [irm_certification_items] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [campaign_id] INT NOT NULL,
    [user_entitlement_id] INT NOT NULL,
    [decision] ENUM('pending', 'confirmed', 'revoked') NOT NULL DEFAULT 'pending',
    [comment] NVARCHAR(MAX) NULL,
    [decided_at] DATETIME2 NULL DEFAULT NULL,
    [decided_by] INT NULL,
    CONSTRAINT [fk_cert_item_camp] FOREIGN KEY ([campaign_id]) REFERENCES [irm_certification_campaigns]([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_cert_item_ent] FOREIGN KEY ([user_entitlement_id]) REFERENCES [irm_user_entitlements]([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_cert_item_decided_by] FOREIGN KEY ([decided_by]) REFERENCES [users]([id]) ON DELETE SET NULL
) ;

-- ----------------------------------------------------------------------------
-- 9. Berechtigungen (Permissions) & Rollen-Zuweisung
-- ----------------------------------------------------------------------------
INSERT INTO [permissions] ([slug], [module], [description]) VALUES
('irm.admin', 'irm', 'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht'),
('irm.positions.manage', 'irm', 'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen'),
('irm.entitlements.manage', 'irm', 'Berechtigungen an CIs und Soll-Matrix verwalten'),
('irm.ci.manage_entitlements', 'irm', 'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben'),
('irm.certification.review', 'irm', 'Periodische Rezertifizierungen (Access Reviews) durchführen'),
('irm.fulfillment.process', 'irm', 'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten'),
('irm.team.view_rights', 'irm', 'Ist-Berechtigungen unterstellter Mitarbeiter einsehen'),
('irm.requests.approve_supervisor', 'irm', 'Disziplinarische Freigabe von Berechtigungsanträgen'),
('irm.catalog.request', 'irm', 'Berechtigungen über den Service-Katalog anfordern'),
('irm.audit.view', 'irm', 'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen'),
('irm.reports.export', 'irm', 'IRM-Berichte und Soll-Ist-Abweichungen exportieren')
ON DUPLICATE KEY UPDATE [module] = VALUES([module]), [description] = VALUES([description]);

-- Admin erhält alle IRM-Rechte
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[module] = 'irm';

-- Teamlead (Führungskraft)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'irm.team.view_rights',
    'irm.requests.approve_supervisor',
    'irm.ci.manage_entitlements',
    'irm.certification.review',
    'irm.catalog.request'
);

-- Approver (Genehmiger)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'approver' AND p.[slug] IN (
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.catalog.request'
);

-- Agent (Bearbeiter / Berechtigungsmanager)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'irm.fulfillment.process',
    'irm.catalog.request'
);

-- Revisor (Prüfer)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'irm.catalog.request',
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.audit.view',
    'irm.reports.export'
);

-- Requester (Melder)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'requester' AND p.[slug] = 'irm.catalog.request';

-- ----------------------------------------------------------------------------
-- 10. Standard Service-Katalog-Leistung für Berechtigungsantrag
-- ----------------------------------------------------------------------------
INSERT INTO [service_catalog_items] (
    [slug], [template_type], [name], [category], [description], [default_title_prefix],
    [form_schema], [default_impact], [default_urgency], [default_priority], [requires_approval], [is_public], [sort_order], [is_active]
) VALUES (
    'irm-access-request',
    'service_request',
    'Berechtigung anfordern',
    'Zugriff & Identität',
    'Standardisierter Antrag auf Anwendungskonten, Rollen oder Gruppenberechtigungen mit automatisierter Soll-Prüfung.',
    'Berechtigungsantrag: ',
    '[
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
)
ON DUPLICATE KEY UPDATE
    [name] = VALUES([name]),
    [category] = VALUES([category]),
    [description] = VALUES([description]),
    [form_schema] = VALUES([form_schema]);

