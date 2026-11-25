-- ============================================================================
-- Migration: 011_create_mail_administration_and_monitor.sql
-- Beschreibung: Allgemeine Mail-Konfiguration, Center-Mail-Profile & Monitor-Erweiterungen (F-006)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_center_profiles (Center-spezifische E-Mail-Vorlagen & Absenderregeln)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[mail_center_profiles]', N'U') IS NULL
CREATE TABLE [mail_center_profiles] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [service_center_id] INT NOT NULL UNIQUE,
    [inbound_account_id] INT NULL,
    [outbound_account_id] INT NULL,
    [sender_display_name] NVARCHAR(150) NULL,
    [email_signature_html] NVARCHAR(MAX) NULL,
    [email_signature_text] NVARCHAR(MAX) NULL,
    [auto_reply_enabled] BIT NOT NULL DEFAULT 1,
    [auto_reply_subject_template] NVARCHAR(255) NULL DEFAULT N'Eingangsbestätigung: [{ticket_number}] {subject}',
    [auto_reply_body_template] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_mcp_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_mcp_inbound_acc] FOREIGN KEY ([inbound_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
    CONSTRAINT [fk_mcp_outbound_acc] FOREIGN KEY ([outbound_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: system_settings (Globale Mailing-Parameter & Systemkonfiguration)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[system_settings]', N'U') IS NULL
CREATE TABLE [system_settings] (
    [setting_key] NVARCHAR(100) NOT NULL PRIMARY KEY,
    [setting_value] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
) ;

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_rate_limit_window_minutes')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_rate_limit_window_minutes', '15');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_rate_limit_max_emails')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_rate_limit_max_emails', '5');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_max_attachment_size_mb')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_max_attachment_size_mb', '10');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_global_disclaimer_html')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_global_disclaimer_html', N'<p style="color: #6c757d; font-size: 11px;">Diese E-Mail wurde automatisiert von ServiceAnker versendet. Vertraulichkeits- &amp; Datenschutzhinweise beachten.</p>');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_global_disclaimer_text')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_global_disclaimer_text', N'--' + CHAR(10) + N'Diese E-Mail wurde automatisiert von ServiceAnker versendet. Vertraulichkeits- & Datenschutzhinweise beachten.');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_fallback_sender_name')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_fallback_sender_name', 'ServiceAnker Service Desk');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_fallback_sender_email')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_fallback_sender_email', 'servicedesk@serviceanker.local');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_loop_protection_enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_loop_protection_enabled', '1');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'mail_auto_reply_enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value]) VALUES ('mail_auto_reply_enabled', '1');

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der mail_queue für erweiterte Diagnose & Tracking
-- ----------------------------------------------------------------------------
IF COL_LENGTH('mail_queue', 'service_center_id') IS NULL
    ALTER TABLE [mail_queue] ADD [service_center_id] INT NULL;
IF COL_LENGTH('mail_queue', 'cancelled_at') IS NULL
    ALTER TABLE [mail_queue] ADD [cancelled_at] DATETIME2 NULL;
IF COL_LENGTH('mail_queue', 'cancelled_by_user_id') IS NULL
    ALTER TABLE [mail_queue] ADD [cancelled_by_user_id] INT NULL;
IF COL_LENGTH('mail_queue', 'last_retried_at') IS NULL
    ALTER TABLE [mail_queue] ADD [last_retried_at] DATETIME2 NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('mail_queue') AND name = 'idx_mq_sc_status')
    CREATE INDEX [idx_mq_sc_status] ON [mail_queue] ([service_center_id], [status]);
IF OBJECT_ID(N'[fk_mq_sc]', N'F') IS NULL
    ALTER TABLE [mail_queue] ADD CONSTRAINT [fk_mq_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;
IF OBJECT_ID(N'[fk_mq_cancelled_user]', N'F') IS NULL
    ALTER TABLE [mail_queue] ADD CONSTRAINT [fk_mq_cancelled_user] FOREIGN KEY ([cancelled_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung der mail_ingest_logs für manuelle Nachbearbeitung (Reprocessing)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('mail_ingest_logs', 'service_center_id') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [service_center_id] INT NULL;
IF COL_LENGTH('mail_ingest_logs', 'raw_headers') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [raw_headers] NVARCHAR(MAX) NULL;
IF COL_LENGTH('mail_ingest_logs', 'reprocessed_at') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [reprocessed_at] DATETIME2 NULL;
IF COL_LENGTH('mail_ingest_logs', 'reprocessed_by_user_id') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [reprocessed_by_user_id] INT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('mail_ingest_logs') AND name = 'idx_mil_sc')
    CREATE INDEX [idx_mil_sc] ON [mail_ingest_logs] ([service_center_id]);
IF OBJECT_ID(N'[fk_mil_sc]', N'F') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD CONSTRAINT [fk_mil_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;
IF OBJECT_ID(N'[fk_mil_reprocessed_user]', N'F') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD CONSTRAINT [fk_mil_reprocessed_user] FOREIGN KEY ([reprocessed_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen für Mail-Administration & Monitor
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'mail.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Allgemeine Mailing-Administration, globale Limits & Templates verwalten' WHERE [slug] = 'mail.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('mail.manage', 'admin', N'Allgemeine Mailing-Administration, globale Limits & Templates verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'mail_queue.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen' WHERE [slug] = 'mail_queue.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('mail_queue.manage', 'admin', N'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'mail_monitor.view')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren' WHERE [slug] = 'mail_monitor.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('mail_monitor.view', 'admin', N'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren');

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('mail.manage', 'mail_queue.manage', 'mail_monitor.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] = 'mail_monitor.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN ('mail.view', 'mail_monitor.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
