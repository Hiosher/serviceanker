-- ============================================================================
-- Migration: 099_secure_inbound_mail_threading_and_quarantine.sql (PostgreSQL 14+)
-- Feature: F-118 - Sicheres E-Mail-Thread-Matching, Mail-Auth-Prüfung &
--                  einheitliche Ingest-Quarantäne (H-01)
-- ============================================================================

-- 1. mail_accounts: Konfigurierbare Authentication-Results-Prüfung & Authserv-ID
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_accounts' AND column_name = 'auth_check_mode'
    ) THEN
        ALTER TABLE "mail_accounts"
            ADD COLUMN "auth_check_mode" VARCHAR(20) NOT NULL DEFAULT 'off';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_accounts' AND column_name = 'trusted_authserv_id'
    ) THEN
        ALTER TABLE "mail_accounts"
            ADD COLUMN "trusted_authserv_id" VARCHAR(191) NULL DEFAULT NULL;
    END IF;
END $$;

-- 2. mail_ingest_logs: Quarantäne-Status, Modul-Zuordnung & Payload-Retention
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_status'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_status" VARCHAR(20) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_reason'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_reason" VARCHAR(80) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_entity_type'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "matched_entity_type" VARCHAR(30) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_entity_id'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "matched_entity_id" INTEGER NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_via'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "matched_via" VARCHAR(30) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'auth_verification_status'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "auth_verification_status" VARCHAR(30) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_body_text'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_body_text" TEXT NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_from_name'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_from_name" VARCHAR(255) NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_cc_emails'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_cc_emails" TEXT NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_expires_at'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_expires_at" TIMESTAMP NULL DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_purged_at'
    ) THEN
        ALTER TABLE "mail_ingest_logs" ADD COLUMN "quarantine_purged_at" TIMESTAMP NULL DEFAULT NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_mil_quarantine"
    ON "mail_ingest_logs" ("quarantine_status", "quarantine_expires_at");

-- 3. Neue Tabelle: mail_quarantine_attachments
CREATE TABLE IF NOT EXISTS "mail_quarantine_attachments" (
    "id" BIGSERIAL PRIMARY KEY,
    "ingest_log_id" BIGINT NOT NULL,
    "original_filename" VARCHAR(255) NOT NULL,
    "storage_filename" VARCHAR(255) NOT NULL,
    "mime_type" VARCHAR(100) NOT NULL,
    "file_size_bytes" BIGINT NOT NULL,
    "sha256_hash" VARCHAR(64) NOT NULL,
    "is_purged" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mqa_ingest_log" FOREIGN KEY ("ingest_log_id") REFERENCES "mail_ingest_logs" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_mqa_ingest_log"
    ON "mail_quarantine_attachments" ("ingest_log_id", "is_purged");

-- 4. change_emails / app_procurement_emails / app_procurement_attachments: is_internal
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'change_emails' AND column_name = 'is_internal'
    ) THEN
        ALTER TABLE "change_emails" ADD COLUMN "is_internal" SMALLINT NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'app_procurement_emails' AND column_name = 'is_internal'
    ) THEN
        ALTER TABLE "app_procurement_emails" ADD COLUMN "is_internal" SMALLINT NOT NULL DEFAULT 0;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'app_procurement_attachments' AND column_name = 'is_internal'
    ) THEN
        ALTER TABLE "app_procurement_attachments" ADD COLUMN "is_internal" SMALLINT NOT NULL DEFAULT 0;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_ce_internal" ON "change_emails" ("change_id", "is_internal");
CREATE INDEX IF NOT EXISTS "idx_pe_internal" ON "app_procurement_emails" ("procurement_id", "is_internal");
CREATE INDEX IF NOT EXISTS "idx_proc_att_internal" ON "app_procurement_attachments" ("procurement_id", "is_internal");

-- 5. Standard-Aufbewahrungsfrist für Ingest-Quarantäne (30 Tage)
INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES (
    'mail_quarantine_retention_days',
    '30',
    'Aufbewahrungsfrist in Tagen für zwischengespeicherte Quarantäne-E-Mails und -Anhänge (F-118)'
)
ON CONFLICT ("setting_key") DO NOTHING;
