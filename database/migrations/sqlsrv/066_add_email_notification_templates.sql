-- ============================================================================
-- Migration: 066_add_email_notification_templates.sql (SQL Server)
-- Feature: F-068 - Bearbeitbare System-E-Mail-Vorlagen in der E-Mail-Administration
-- ============================================================================

IF OBJECT_ID('email_notification_templates', 'U') IS NULL
BEGIN
    CREATE TABLE email_notification_templates (
        id INT IDENTITY(1,1) PRIMARY KEY,
        template_key NVARCHAR(64) NOT NULL,
        service_center_id INT NULL,
        scope_key NVARCHAR(80) NOT NULL,
        subject_template NVARCHAR(255) NOT NULL,
        body_template NVARCHAR(MAX) NOT NULL,
        is_active BIT NOT NULL DEFAULT 1,
        updated_by_user_id INT NULL,
        created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT uq_email_tpl_scope_key UNIQUE (scope_key),
        CONSTRAINT fk_email_tpl_sc FOREIGN KEY (service_center_id) REFERENCES service_centers (id) ON DELETE CASCADE,
        CONSTRAINT fk_email_tpl_user FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_email_tpl_key_sc' AND object_id = OBJECT_ID('email_notification_templates'))
    CREATE INDEX idx_email_tpl_key_sc ON email_notification_templates (template_key, service_center_id);
