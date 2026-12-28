-- ============================================================================
-- Migration: 099_secure_inbound_mail_threading_and_quarantine.sql (MS SQL Server 2017+)
-- Feature: F-118 - Sicheres E-Mail-Thread-Matching, Mail-Auth-Prüfung &
--                  einheitliche Ingest-Quarantäne (H-01)
-- ============================================================================

-- 1. mail_accounts: Konfigurierbare Authentication-Results-Prüfung & Authserv-ID
IF COL_LENGTH('mail_accounts', 'auth_check_mode') IS NULL
BEGIN
    ALTER TABLE [mail_accounts]
        ADD [auth_check_mode] NVARCHAR(20) NOT NULL CONSTRAINT [DF_mail_accounts_auth_check_mode] DEFAULT N'off';
END;

IF COL_LENGTH('mail_accounts', 'trusted_authserv_id') IS NULL
BEGIN
    ALTER TABLE [mail_accounts]
        ADD [trusted_authserv_id] NVARCHAR(191) NULL DEFAULT NULL;
END;

-- 2. mail_ingest_logs: Quarantäne-Status, Modul-Zuordnung & Payload-Retention
IF COL_LENGTH('mail_ingest_logs', 'quarantine_status') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_status] NVARCHAR(20) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_reason') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_reason] NVARCHAR(80) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'matched_entity_type') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [matched_entity_type] NVARCHAR(30) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'matched_entity_id') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [matched_entity_id] INT NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'matched_via') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [matched_via] NVARCHAR(30) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'auth_verification_status') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [auth_verification_status] NVARCHAR(30) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_body_text') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_body_text] NVARCHAR(MAX) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_from_name') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_from_name] NVARCHAR(255) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_cc_emails') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_cc_emails] NVARCHAR(MAX) NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_expires_at') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_expires_at] DATETIME2 NULL DEFAULT NULL;
IF COL_LENGTH('mail_ingest_logs', 'quarantine_purged_at') IS NULL
    ALTER TABLE [mail_ingest_logs] ADD [quarantine_purged_at] DATETIME2 NULL DEFAULT NULL;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_mil_quarantine' AND object_id = OBJECT_ID('mail_ingest_logs')
)
BEGIN
    CREATE INDEX [idx_mil_quarantine]
        ON [mail_ingest_logs] ([quarantine_status], [quarantine_expires_at]);
END;

-- 3. Neue Tabelle: mail_quarantine_attachments
IF OBJECT_ID(N'[mail_quarantine_attachments]', N'U') IS NULL
BEGIN
    CREATE TABLE [mail_quarantine_attachments] (
        [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
        [ingest_log_id] BIGINT NOT NULL,
        [original_filename] NVARCHAR(255) NOT NULL,
        [storage_filename] NVARCHAR(255) NOT NULL,
        [mime_type] NVARCHAR(100) NOT NULL,
        [file_size_bytes] BIGINT NOT NULL,
        [sha256_hash] NVARCHAR(64) NOT NULL,
        [is_purged] BIT NOT NULL CONSTRAINT [DF_mqa_is_purged] DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_mqa_ingest_log] FOREIGN KEY ([ingest_log_id]) REFERENCES [mail_ingest_logs] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION
    );
    CREATE INDEX [idx_mqa_ingest_log] ON [mail_quarantine_attachments] ([ingest_log_id], [is_purged]);
END;

-- 4. change_emails / app_procurement_emails / app_procurement_attachments: is_internal
IF COL_LENGTH('change_emails', 'is_internal') IS NULL
BEGIN
    ALTER TABLE [change_emails]
        ADD [is_internal] BIT NOT NULL CONSTRAINT [DF_change_emails_is_internal] DEFAULT 0;
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_ce_internal' AND object_id = OBJECT_ID('change_emails'))
BEGIN
    CREATE INDEX [idx_ce_internal] ON [change_emails] ([change_id], [is_internal]);
END;

IF COL_LENGTH('app_procurement_emails', 'is_internal') IS NULL
BEGIN
    ALTER TABLE [app_procurement_emails]
        ADD [is_internal] BIT NOT NULL CONSTRAINT [DF_app_procurement_emails_is_internal] DEFAULT 0;
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_pe_internal' AND object_id = OBJECT_ID('app_procurement_emails'))
BEGIN
    CREATE INDEX [idx_pe_internal] ON [app_procurement_emails] ([procurement_id], [is_internal]);
END;

IF COL_LENGTH('app_procurement_attachments', 'is_internal') IS NULL
BEGIN
    ALTER TABLE [app_procurement_attachments]
        ADD [is_internal] BIT NOT NULL CONSTRAINT [DF_app_procurement_attachments_is_internal] DEFAULT 0;
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_proc_att_internal' AND object_id = OBJECT_ID('app_procurement_attachments'))
BEGIN
    CREATE INDEX [idx_proc_att_internal] ON [app_procurement_attachments] ([procurement_id], [is_internal]);
END;

-- 5. Standard-Aufbewahrungsfrist für Ingest-Quarantäne (30 Tage)
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = N'mail_quarantine_retention_days')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES (
        N'mail_quarantine_retention_days',
        N'30',
        N'Aufbewahrungsfrist in Tagen für zwischengespeicherte Quarantäne-E-Mails und -Anhänge (F-118)'
    );
END;
