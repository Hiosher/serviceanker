-- ============================================================================
-- Migration 072: Internationalisierung (i18n) & Mehrsprachigkeit (F-074)
-- Ziel-DBMS: PostgreSQL 14+ (UTC)
-- ============================================================================

-- 1. Persönliche Sprachpräferenz pro Benutzerkonto (NULL = Instanz-Standard folgen)
ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "locale" VARCHAR(10) NULL DEFAULT NULL;

-- 2. Sprach-Dimension für bearbeitbare System-E-Mail-Vorlagen (F-068 / F-074)
ALTER TABLE "email_notification_templates"
    ADD COLUMN IF NOT EXISTS "locale" VARCHAR(10) NOT NULL DEFAULT 'de';

ALTER TABLE "email_notification_templates"
    ALTER COLUMN "scope_key" TYPE VARCHAR(96);

-- Bestehende scope_key-Werte idempotent um ':{locale}' ergänzen
UPDATE "email_notification_templates"
SET "scope_key" = 'global:' || "template_key" || ':' || "locale"
WHERE "service_center_id" IS NULL
  AND "scope_key" = 'global:' || "template_key";

UPDATE "email_notification_templates"
SET "scope_key" = 'sc:' || CAST("service_center_id" AS VARCHAR(20)) || ':' || "template_key" || ':' || "locale"
WHERE "service_center_id" IS NOT NULL
  AND "scope_key" = 'sc:' || CAST("service_center_id" AS VARCHAR(20)) || ':' || "template_key";

CREATE INDEX IF NOT EXISTS "idx_email_tpl_key_sc_locale"
    ON "email_notification_templates" ("template_key", "service_center_id", "locale");
