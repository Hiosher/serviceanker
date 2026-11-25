-- ============================================================================
-- Migration: 019_create_csat_feedback_and_options.sql
-- Feature: [F-008] Customer Satisfaction (CSAT) & Service-Feedback-Loop
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle system_settings vorbereiten & Standardeinstellungen einpflegen
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[system_settings]', N'U') IS NULL
CREATE TABLE [system_settings] (
    [setting_key] NVARCHAR(100) NOT NULL PRIMARY KEY,
    [setting_value] NVARCHAR(MAX) NULL,
    [description] NVARCHAR(255) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
) ;

IF COL_LENGTH('system_settings', 'description') IS NULL
    ALTER TABLE [system_settings] ADD [description] NVARCHAR(255) NULL;

-- Standardeinstellungen für CSAT (Standard: deaktiviert)
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'csat.enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('csat.enabled', '0', N'Globaler Hauptschalter für CSAT-Feedback-Umfragen (0 = deaktiviert, 1 = aktiviert)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'csat.token_validity_days')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('csat.token_validity_days', '7', N'Gültigkeitsdauer des Einmal-Feedback-Links in Tagen');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'csat.cooldown_days')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('csat.cooldown_days', '14', N'Cooldown-Tage je Melder gegen Umfrage-Müdigkeit (0 = immer senden)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'csat.default_sample_rate')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('csat.default_sample_rate', '100', N'Prozentuale Stichprobenquote berechtigter Tickets (1-100)');

-- ----------------------------------------------------------------------------
-- 2. Erweiterung Service-Center (Standard: deaktiviert)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_centers', 'is_csat_enabled') IS NULL
    ALTER TABLE [service_centers] ADD [is_csat_enabled] BIT NOT NULL DEFAULT 0;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung Service-Katalog / Vorlagen (Standard: deaktiviert)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_catalog_items', 'is_csat_enabled') IS NULL
    ALTER TABLE [service_catalog_items] ADD [is_csat_enabled] BIT NOT NULL DEFAULT 0;

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für CSAT anlegen und Standardrollen zuweisen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'csat.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten' WHERE [slug] = 'csat.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('csat.manage', 'admin', N'CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'csat.view')
    UPDATE [permissions] SET [module] = 'audit', [description] = N'CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen' WHERE [slug] = 'csat.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('csat.view', 'audit', N'CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen');

-- csat.manage für Admin-Rolle
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] = 'csat.manage'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- csat.view für Admin, Teamlead und Revisor
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead', 'revisor') AND p.[slug] = 'csat.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- ----------------------------------------------------------------------------
-- 5. Tabelle für Feedback-Datensätze
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_feedback]', N'U') IS NULL
CREATE TABLE [ticket_feedback] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL UNIQUE,
    [service_center_id] INT NOT NULL,
    [catalog_item_id] INT NULL,
    [agent_id] INT NULL,
    [rating] SMALLINT NULL DEFAULT NULL,
    [comment] NVARCHAR(MAX) NULL,
    [token_hash] NVARCHAR(64) NOT NULL UNIQUE,
    [token_expires_at] DATETIME2 NOT NULL,
    [submitted_at] DATETIME2 NULL DEFAULT NULL,
    [ip_address_pseudonymized] NVARCHAR(45) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_feedback_sc_rating] ([service_center_id], [rating]),
    INDEX [idx_feedback_catalog_rating] ([catalog_item_id], [rating]),
    INDEX [idx_feedback_agent] ([agent_id]),
    INDEX [idx_feedback_submitted_at] ([submitted_at]),
    CONSTRAINT [fk_tf_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_tf_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_tf_catalog] FOREIGN KEY ([catalog_item_id]) REFERENCES [service_catalog_items] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION,
    CONSTRAINT [fk_tf_agent] FOREIGN KEY ([agent_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;
