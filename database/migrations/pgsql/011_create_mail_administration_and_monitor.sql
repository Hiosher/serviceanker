-- ============================================================================
-- Migration: 011_create_mail_administration_and_monitor.sql
-- Beschreibung: Allgemeine Mail-Konfiguration, Center-Mail-Profile & Monitor-Erweiterungen (F-006)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_center_profiles (Center-spezifische E-Mail-Vorlagen & Absenderregeln)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "mail_center_profiles" (
    "id" SERIAL PRIMARY KEY,
    "service_center_id" INTEGER NOT NULL UNIQUE,
    "inbound_account_id" INTEGER NULL,
    "outbound_account_id" INTEGER NULL,
    "sender_display_name" VARCHAR(150) NULL,
    "email_signature_html" TEXT NULL,
    "email_signature_text" TEXT NULL,
    "auto_reply_enabled" SMALLINT NOT NULL DEFAULT 1,
    "auto_reply_subject_template" VARCHAR(255) NULL DEFAULT 'Eingangsbestätigung: [{ticket_number}] {subject}',
    "auto_reply_body_template" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mcp_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_mcp_inbound_acc" FOREIGN KEY ("inbound_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_mcp_outbound_acc" FOREIGN KEY ("outbound_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: system_settings (Globale Mailing-Parameter & Systemkonfiguration)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "system_settings" (
    "setting_key" VARCHAR(100) NOT NULL PRIMARY KEY,
    "setting_value" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO "system_settings" ("setting_key", "setting_value")
VALUES
    ('mail_rate_limit_window_minutes', '15'),
    ('mail_rate_limit_max_emails', '5'),
    ('mail_max_attachment_size_mb', '10'),
    ('mail_global_disclaimer_html', '<p style="color: #6c757d; font-size: 11px;">Diese E-Mail wurde automatisiert von ServiceAnker versendet. Vertraulichkeits- &amp; Datenschutzhinweise beachten.</p>'),
    ('mail_global_disclaimer_text', E'--\nDiese E-Mail wurde automatisiert von ServiceAnker versendet. Vertraulichkeits- & Datenschutzhinweise beachten.'),
    ('mail_fallback_sender_name', 'ServiceAnker Service Desk'),
    ('mail_fallback_sender_email', 'servicedesk@serviceanker.local'),
    ('mail_loop_protection_enabled', '1'),
    ('mail_auto_reply_enabled', '1')
ON CONFLICT ("setting_key") DO NOTHING;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der mail_queue für erweiterte Diagnose & Tracking
-- ----------------------------------------------------------------------------
ALTER TABLE "mail_queue"
    ADD COLUMN IF NOT EXISTS "service_center_id" INTEGER NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "cancelled_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "cancelled_by_user_id" INTEGER NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "last_retried_at" TIMESTAMP NULL DEFAULT NULL;

CREATE INDEX IF NOT EXISTS "idx_mq_sc_status" ON "mail_queue" ("service_center_id", "status");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_mq_sc') THEN
        ALTER TABLE "mail_queue" ADD CONSTRAINT "fk_mq_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_mq_cancelled_user') THEN
        ALTER TABLE "mail_queue" ADD CONSTRAINT "fk_mq_cancelled_user" FOREIGN KEY ("cancelled_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung der mail_ingest_logs für manuelle Nachbearbeitung (Reprocessing)
-- ----------------------------------------------------------------------------
ALTER TABLE "mail_ingest_logs"
    ADD COLUMN IF NOT EXISTS "service_center_id" INTEGER NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "raw_headers" TEXT NULL,
    ADD COLUMN IF NOT EXISTS "reprocessed_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "reprocessed_by_user_id" INTEGER NULL DEFAULT NULL;

CREATE INDEX IF NOT EXISTS "idx_mil_sc" ON "mail_ingest_logs" ("service_center_id");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_mil_sc') THEN
        ALTER TABLE "mail_ingest_logs" ADD CONSTRAINT "fk_mil_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_mil_reprocessed_user') THEN
        ALTER TABLE "mail_ingest_logs" ADD CONSTRAINT "fk_mil_reprocessed_user" FOREIGN KEY ("reprocessed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen für Mail-Administration & Monitor
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('mail.manage',        'admin', 'Allgemeine Mailing-Administration, globale Limits & Templates verwalten'),
    ('mail_queue.manage',  'admin', 'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen'),
    ('mail_monitor.view',  'admin', 'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('mail.manage', 'mail_queue.manage', 'mail_monitor.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" = 'mail_monitor.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN ('mail.view', 'mail_monitor.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
