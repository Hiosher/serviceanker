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
    [service_center_id] INT NOT NULL UNIQUE ,
    [inbound_account_id] INT NULL ,
    [outbound_account_id] INT NULL ,
    [sender_display_name] NVARCHAR(150) NULL ,
    [email_signature_html] NVARCHAR(MAX) NULL ,
    [email_signature_text] NVARCHAR(MAX) NULL ,
    [auto_reply_enabled] TINYINT(1) NOT NULL DEFAULT 1 ,
    [auto_reply_subject_template] NVARCHAR(255) NULL DEFAULT 'Eingangsbestätigung: [{ticket_number}] {subject}',
    [auto_reply_body_template] NVARCHAR(MAX) NULL ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT [fk_mcp_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_mcp_inbound_acc] FOREIGN KEY ([inbound_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_mcp_outbound_acc] FOREIGN KEY ([outbound_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE SET NULL ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: system_settings (Globale Mailing-Parameter & Systemkonfiguration)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[system_settings]', N'U') IS NULL
CREATE TABLE [system_settings] (
    [setting_key] NVARCHAR(100) NOT NULL PRIMARY KEY,
    [setting_value] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP 
) ;

INSERT INTO [system_settings] ([setting_key], [setting_value])
VALUES
    ('mail_rate_limit_window_minutes', '15'),
    ('mail_rate_limit_max_emails', '5'),
    ('mail_max_attachment_size_mb', '10'),
    ('mail_global_disclaimer_html', '<p style="color: #6c757d; font-size: 11px;">Diese E-Mail wurde automatisiert von ServiceAnker ITSM versendet. Vertraulichkeits- &amp; Datenschutzhinweise beachten.</p>'),
    ('mail_global_disclaimer_text', '--\nDiese E-Mail wurde automatisiert von ServiceAnker ITSM versendet. Vertraulichkeits- & Datenschutzhinweise beachten.'),
    ('mail_fallback_sender_name', 'ServiceAnker Service Desk'),
    ('mail_fallback_sender_email', 'servicedesk@serviceanker.local'),
    ('mail_loop_protection_enabled', '1'),
    ('mail_auto_reply_enabled', '1')
ON DUPLICATE KEY UPDATE [setting_key] = [setting_key];

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der mail_queue für erweiterte Diagnose & Tracking
-- ----------------------------------------------------------------------------
SET @col_mq_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'mail_queue'
      AND column_name = 'service_center_id'
);
SET @sql_col_mq_sc = IF(
    @col_mq_sc_exists = 0,
    'ALTER TABLE [mail_queue] ADD COLUMN [service_center_id] INT NULL DEFAULT NULL AFTER [mail_account_id], ADD COLUMN [cancelled_at] DATETIME2 NULL DEFAULT NULL AFTER [sent_at], ADD COLUMN [cancelled_by_user_id] INT NULL DEFAULT NULL AFTER [cancelled_at], ADD COLUMN [last_retried_at] DATETIME2 NULL DEFAULT NULL AFTER [cancelled_by_user_id], ADD INDEX [idx_mq_sc_status] ([service_center_id], [status]), ADD CONSTRAINT [fk_mq_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL ON UPDATE CASCADE, ADD CONSTRAINT [fk_mq_cancelled_user] FOREIGN KEY ([cancelled_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_mq_sc FROM @sql_col_mq_sc;
EXECUTE stmt_mq_sc;
DEALLOCATE PREPARE stmt_mq_sc;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung der mail_ingest_logs für manuelle Nachbearbeitung (Reprocessing)
-- ----------------------------------------------------------------------------
SET @col_mil_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'mail_ingest_logs'
      AND column_name = 'service_center_id'
);
SET @sql_col_mil_sc = IF(
    @col_mil_sc_exists = 0,
    'ALTER TABLE [mail_ingest_logs] ADD COLUMN [service_center_id] INT NULL DEFAULT NULL AFTER [mail_account_id], ADD COLUMN [raw_headers] NVARCHAR(MAX) NULL COMMENT \'Header für Nachvollziehbarkeit & manuelles Reprocessing\' AFTER [suppression_reason], ADD COLUMN [reprocessed_at] DATETIME2 NULL DEFAULT NULL AFTER [raw_headers], ADD COLUMN [reprocessed_by_user_id] INT NULL DEFAULT NULL AFTER [reprocessed_at], ADD INDEX [idx_mil_sc] ([service_center_id]), ADD CONSTRAINT [fk_mil_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL ON UPDATE CASCADE, ADD CONSTRAINT [fk_mil_reprocessed_user] FOREIGN KEY ([reprocessed_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_mil_sc FROM @sql_col_mil_sc;
EXECUTE stmt_mil_sc;
DEALLOCATE PREPARE stmt_mil_sc;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen für Mail-Administration & Monitor
-- ----------------------------------------------------------------------------
INSERT INTO [permissions] ([slug], [module], [description])
VALUES
    ('mail.manage',        'admin', 'Allgemeine Mailing-Administration, globale Limits & Templates verwalten'),
    ('mail_queue.manage',  'admin', 'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen'),
    ('mail_monitor.view',  'admin', 'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren')
ON DUPLICATE KEY UPDATE
    [module] = VALUES([module]),
    [description] = VALUES([description]);

INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('mail.manage', 'mail_queue.manage', 'mail_monitor.view');

INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] = 'mail_monitor.view';

INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN ('mail.view', 'mail_monitor.view');

