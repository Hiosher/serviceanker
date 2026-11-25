-- ============================================================================
-- Migration: 010_create_mail_accounts_ms_graph.sql
-- Beschreibung: Multi-Account E-Mail-Integration (Microsoft Graph API & IMAP/SMTP)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_accounts (Konfigurierte E-Mail-Postfächer für Ingest & Versand)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "mail_accounts" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(120) NOT NULL,
    "email_address" VARCHAR(191) NOT NULL UNIQUE,
    "from_name" VARCHAR(150) NOT NULL DEFAULT 'ServiceAnker Service Desk',
    "provider_type" VARCHAR(30) NOT NULL DEFAULT 'ms_graph',
    "target_service_center_id" INTEGER NOT NULL DEFAULT 1,
    "default_category" VARCHAR(100) NOT NULL DEFAULT 'E-Mail & Kommunikation',

    -- Microsoft Graph (OAuth 2.0 Client Credentials Flow)
    "tenant_id" VARCHAR(100) NULL,
    "client_id" VARCHAR(100) NULL,
    "client_secret_encrypted" TEXT NULL,
    "graph_mailbox_upn" VARCHAR(191) NULL,
    "graph_folder" VARCHAR(100) NOT NULL DEFAULT 'Inbox',
    "graph_post_action" VARCHAR(30) NOT NULL DEFAULT 'mark_read',
    "graph_archive_folder" VARCHAR(100) NULL DEFAULT 'Archive',
    "cached_access_token_encrypted" TEXT NULL,
    "token_expires_at" TIMESTAMP NULL DEFAULT NULL,

    -- Klassisches IMAP / SMTP (Alternative zu MS Graph)
    "imap_host" VARCHAR(191) NULL,
    "imap_port" INTEGER NULL DEFAULT 993,
    "imap_encryption" VARCHAR(20) NULL DEFAULT 'ssl',
    "imap_username" VARCHAR(191) NULL,
    "imap_password_encrypted" TEXT NULL,
    "smtp_host" VARCHAR(191) NULL,
    "smtp_port" INTEGER NULL DEFAULT 587,
    "smtp_encryption" VARCHAR(20) NULL DEFAULT 'starttls',
    "smtp_username" VARCHAR(191) NULL,
    "smtp_password_encrypted" TEXT NULL,

    -- Steuerung & Betriebsstatus
    "is_ingest_enabled" SMALLINT NOT NULL DEFAULT 1,
    "is_outbound_enabled" SMALLINT NOT NULL DEFAULT 1,
    "is_default_outbound" SMALLINT NOT NULL DEFAULT 0,
    "import_attachments" SMALLINT NOT NULL DEFAULT 1,
    "last_polled_at" TIMESTAMP NULL DEFAULT NULL,
    "last_poll_status" VARCHAR(30) NULL,
    "last_poll_message" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mail_acc_sc" FOREIGN KEY ("target_service_center_id") REFERENCES "service_centers" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_mail_acc_ingest" ON "mail_accounts" ("is_ingest_enabled", "provider_type");
CREATE INDEX IF NOT EXISTS "idx_mail_acc_sc" ON "mail_accounts" ("target_service_center_id", "is_outbound_enabled");

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: mail_queue (Verknüpfung mit dem absendenden Mail-Account)
-- ----------------------------------------------------------------------------
ALTER TABLE "mail_queue"
    ADD COLUMN IF NOT EXISTS "mail_account_id" INTEGER NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS "idx_mail_queue_account" ON "mail_queue" ("mail_account_id");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_mail_queue_account') THEN
        ALTER TABLE "mail_queue"
            ADD CONSTRAINT "fk_mail_queue_account" FOREIGN KEY ("mail_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: mail_ingest_logs (Nachvollziehbarkeit des Eingangs-Postfachs)
-- ----------------------------------------------------------------------------
ALTER TABLE "mail_ingest_logs"
    ADD COLUMN IF NOT EXISTS "mail_account_id" INTEGER NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS "idx_ingest_account" ON "mail_ingest_logs" ("mail_account_id");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ingest_mail_account') THEN
        ALTER TABLE "mail_ingest_logs"
            ADD CONSTRAINT "fk_ingest_mail_account" FOREIGN KEY ("mail_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 4. RBAC-Berechtigungen für E-Mail- & MS-Graph-Integration
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('mail_account.manage', 'admin', 'E-Mail-Postfächer (Microsoft Graph & IMAP/SMTP) anlegen, bearbeiten und testen'),
    ('mail_account.view',   'audit', 'Revisionssicherer Lesezugriff auf E-Mail-Postfächer und Ingest-Status')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('mail_account.manage', 'mail_account.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" = 'mail_account.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
