-- ============================================================================
-- Migration 072: Internationalisierung (i18n) & Mehrsprachigkeit (F-074)
-- Ziel-DBMS: Microsoft SQL Server 2017+ (UTC, ohne Multiple-Cascade-Paths / Msg 1785)
-- ============================================================================

-- 1. Persönliche Sprachpräferenz pro Benutzerkonto (NULL = Instanz-Standard folgen)
IF COL_LENGTH('users', 'locale') IS NULL
    ALTER TABLE users ADD locale NVARCHAR(10) NULL DEFAULT NULL;

-- 2. Sprach-Dimension für bearbeitbare System-E-Mail-Vorlagen (F-068 / F-074)
IF COL_LENGTH('email_notification_templates', 'locale') IS NULL
    ALTER TABLE email_notification_templates ADD locale NVARCHAR(10) NOT NULL CONSTRAINT df_email_tpl_locale DEFAULT N'de';

-- Unique-Constraint für Spaltenerweiterung temporär berücksichtigen (SQL Server erlaubt ALTER COLUMN nur nach Drop/Recreate von uq_email_tpl_scope_key)
IF EXISTS (SELECT 1 FROM sys.key_constraints WHERE name = 'uq_email_tpl_scope_key' AND parent_object_id = OBJECT_ID('email_notification_templates'))
BEGIN
    ALTER TABLE email_notification_templates DROP CONSTRAINT uq_email_tpl_scope_key;
    ALTER TABLE email_notification_templates ALTER COLUMN scope_key NVARCHAR(96) NOT NULL;
    ALTER TABLE email_notification_templates ADD CONSTRAINT uq_email_tpl_scope_key UNIQUE (scope_key);
END;

-- Bestehende scope_key-Werte idempotent um ':{locale}' ergänzen
UPDATE email_notification_templates
SET scope_key = N'global:' + template_key + N':' + locale
WHERE service_center_id IS NULL
  AND scope_key = N'global:' + template_key;

UPDATE email_notification_templates
SET scope_key = N'sc:' + CAST(service_center_id AS NVARCHAR(20)) + N':' + template_key + N':' + locale
WHERE service_center_id IS NOT NULL
  AND scope_key = N'sc:' + CAST(service_center_id AS NVARCHAR(20)) + N':' + template_key;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_email_tpl_key_sc_locale' AND object_id = OBJECT_ID('email_notification_templates'))
    CREATE INDEX idx_email_tpl_key_sc_locale ON email_notification_templates (template_key, service_center_id, locale);
