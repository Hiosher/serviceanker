-- ============================================================================
-- Migration: 076_add_center_transfer_notification_mode.sql (PostgreSQL)
-- Feature: F-080 - Konfigurierbare Weiterleitungs-Benachrichtigungen je Service-Center
-- ============================================================================

DO $$
DECLARE
    col_existed BOOLEAN;
BEGIN
    SELECT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'mail_center_profiles'
          AND column_name = 'transfer_notification_mode'
    ) INTO col_existed;

    ALTER TABLE "mail_center_profiles"
        ADD COLUMN IF NOT EXISTS "transfer_notification_mode" VARCHAR(30) NOT NULL DEFAULT 'agents';
    ALTER TABLE "mail_center_profiles"
        ADD COLUMN IF NOT EXISTS "transfer_notification_email" VARCHAR(191) NULL DEFAULT NULL;

    IF NOT col_existed THEN
        UPDATE "mail_center_profiles" mcp
        SET "transfer_notification_mode" = 'distribution_email',
            "transfer_notification_email" = TRIM(sc."contact_email")
        FROM "service_centers" sc
        WHERE sc."id" = mcp."service_center_id"
          AND sc."contact_email" IS NOT NULL
          AND TRIM(sc."contact_email") <> '';

        INSERT INTO "mail_center_profiles" (
            "service_center_id",
            "auto_reply_enabled",
            "transfer_notification_mode",
            "transfer_notification_email"
        )
        SELECT sc."id", 1, 'distribution_email', TRIM(sc."contact_email")
        FROM "service_centers" sc
        LEFT JOIN "mail_center_profiles" mcp ON mcp."service_center_id" = sc."id"
        WHERE mcp."id" IS NULL
          AND sc."contact_email" IS NOT NULL
          AND TRIM(sc."contact_email") <> ''
        ON CONFLICT ("service_center_id") DO NOTHING;
    END IF;
END $$;
