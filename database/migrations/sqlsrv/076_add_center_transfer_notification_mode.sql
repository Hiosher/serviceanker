-- ============================================================================
-- Migration: 076_add_center_transfer_notification_mode.sql (SQL Server)
-- Feature: F-080 - Konfigurierbare Weiterleitungs-Benachrichtigungen je Service-Center
-- ============================================================================

DECLARE @colExisted BIT = 0;
IF EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID('mail_center_profiles') AND name = 'transfer_notification_mode')
BEGIN
    SET @colExisted = 1;
END;

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID('mail_center_profiles') AND name = 'transfer_notification_mode')
BEGIN
    ALTER TABLE [mail_center_profiles] ADD [transfer_notification_mode] NVARCHAR(30) NOT NULL DEFAULT N'agents';
END;

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID('mail_center_profiles') AND name = 'transfer_notification_email')
BEGIN
    ALTER TABLE [mail_center_profiles] ADD [transfer_notification_email] NVARCHAR(191) NULL DEFAULT NULL;
END;

IF @colExisted = 0
BEGIN
    EXEC sp_executesql N'
        UPDATE mcp
        SET mcp.[transfer_notification_mode] = N''distribution_email'',
            mcp.[transfer_notification_email] = LTRIM(RTRIM(sc.[contact_email]))
        FROM [mail_center_profiles] mcp
        INNER JOIN [service_centers] sc ON sc.[id] = mcp.[service_center_id]
        WHERE sc.[contact_email] IS NOT NULL
          AND LTRIM(RTRIM(sc.[contact_email])) <> N'''';
    ';

    EXEC sp_executesql N'
        INSERT INTO [mail_center_profiles] (
            [service_center_id],
            [auto_reply_enabled],
            [transfer_notification_mode],
            [transfer_notification_email]
        )
        SELECT sc.[id], 1, N''distribution_email'', LTRIM(RTRIM(sc.[contact_email]))
        FROM [service_centers] sc
        LEFT JOIN [mail_center_profiles] mcp ON mcp.[service_center_id] = sc.[id]
        WHERE mcp.[id] IS NULL
          AND sc.[contact_email] IS NOT NULL
          AND LTRIM(RTRIM(sc.[contact_email])) <> N'''';
    ';
END;
