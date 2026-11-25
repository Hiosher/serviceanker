-- ============================================================================
-- Migration: 010_create_mail_accounts_ms_graph.sql
-- Beschreibung: Multi-Account E-Mail-Integration (Microsoft Graph API & IMAP/SMTP)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_accounts (Konfigurierte E-Mail-Postfächer für Ingest & Versand)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[mail_accounts]', N'U') IS NULL
CREATE TABLE [mail_accounts] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(120) NOT NULL,
    [email_address] NVARCHAR(191) NOT NULL UNIQUE,
    [from_name] NVARCHAR(150) NOT NULL DEFAULT 'ServiceAnker Service Desk',
    [provider_type] NVARCHAR(30) NOT NULL DEFAULT 'ms_graph',
    [target_service_center_id] INT NOT NULL DEFAULT 1,
    [default_category] NVARCHAR(100) NOT NULL DEFAULT N'E-Mail & Kommunikation',

    -- Microsoft Graph (OAuth 2.0 Client Credentials Flow)
    [tenant_id] NVARCHAR(100) NULL,
    [client_id] NVARCHAR(100) NULL,
    [client_secret_encrypted] NVARCHAR(MAX) NULL,
    [graph_mailbox_upn] NVARCHAR(191) NULL,
    [graph_folder] NVARCHAR(100) NOT NULL DEFAULT 'Inbox',
    [graph_post_action] NVARCHAR(30) NOT NULL DEFAULT 'mark_read',
    [graph_archive_folder] NVARCHAR(100) NULL DEFAULT 'Archive',
    [cached_access_token_encrypted] NVARCHAR(MAX) NULL,
    [token_expires_at] DATETIME2 NULL DEFAULT NULL,

    -- Klassisches IMAP / SMTP (Alternative zu MS Graph)
    [imap_host] NVARCHAR(191) NULL,
    [imap_port] INT NULL DEFAULT 993,
    [imap_encryption] NVARCHAR(20) NULL DEFAULT 'ssl',
    [imap_username] NVARCHAR(191) NULL,
    [imap_password_encrypted] NVARCHAR(MAX) NULL,
    [smtp_host] NVARCHAR(191) NULL,
    [smtp_port] INT NULL DEFAULT 587,
    [smtp_encryption] NVARCHAR(20) NULL DEFAULT 'starttls',
    [smtp_username] NVARCHAR(191) NULL,
    [smtp_password_encrypted] NVARCHAR(MAX) NULL,

    -- Steuerung & Betriebsstatus
    [is_ingest_enabled] BIT NOT NULL DEFAULT 1,
    [is_outbound_enabled] BIT NOT NULL DEFAULT 1,
    [is_default_outbound] BIT NOT NULL DEFAULT 0,
    [import_attachments] BIT NOT NULL DEFAULT 1,
    [last_polled_at] DATETIME2 NULL DEFAULT NULL,
    [last_poll_status] NVARCHAR(30) NULL,
    [last_poll_message] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_mail_acc_ingest] ([is_ingest_enabled], [provider_type]),
    INDEX [idx_mail_acc_sc] ([target_service_center_id], [is_outbound_enabled]),
    CONSTRAINT [fk_mail_acc_sc] FOREIGN KEY ([target_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: mail_queue (Verknüpfung mit dem absendenden Mail-Account)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('mail_queue', 'mail_account_id') IS NULL
    ALTER TABLE [mail_queue] ADD [mail_account_id] INT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('mail_queue') AND name = 'idx_mail_queue_account')
    CREATE INDEX [idx_mail_queue_account] ON [mail_queue] ([mail_account_id]);
IF OBJECT_ID(N'[fk_mail_queue_account]', N'F') IS NULL
    ALTER TABLE [mail_queue] ADD CONSTRAINT [fk_mail_queue_account] FOREIGN KEY ([mail_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: mail_ingest_logs (Nachvollziehbarkeit des Eingangs-Postfachs)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('mail_ingest_logs', 'mail_account_id') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [mail_account_id] INT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('mail_ingest_logs') AND name = 'idx_ingest_account')
    CREATE INDEX [idx_ingest_account] ON [mail_ingest_logs] ([mail_account_id]);
IF OBJECT_ID(N'[fk_ingest_mail_account]', N'F') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD CONSTRAINT [fk_ingest_mail_account] FOREIGN KEY ([mail_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 4. RBAC-Berechtigungen für E-Mail- & MS-Graph-Integration
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'mail_account.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'E-Mail-Postfächer (Microsoft Graph & IMAP/SMTP) anlegen, bearbeiten und testen' WHERE [slug] = 'mail_account.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('mail_account.manage', 'admin', N'E-Mail-Postfächer (Microsoft Graph & IMAP/SMTP) anlegen, bearbeiten und testen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'mail_account.view')
    UPDATE [permissions] SET [module] = 'audit', [description] = N'Revisionssicherer Lesezugriff auf E-Mail-Postfächer und Ingest-Status' WHERE [slug] = 'mail_account.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('mail_account.view', 'audit', N'Revisionssicherer Lesezugriff auf E-Mail-Postfächer und Ingest-Status');

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('mail_account.manage', 'mail_account.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] = 'mail_account.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
