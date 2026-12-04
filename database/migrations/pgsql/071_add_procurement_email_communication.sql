-- ============================================================================
-- Migration 071: Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (F-072)
-- Ziel-DBMS: PostgreSQL 14+ (UTC)
-- ============================================================================

-- 1. Optionale Hersteller-Kontaktdaten an app_procurement_requests
ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "vendor_contact_name" VARCHAR(255) NULL DEFAULT NULL;

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "vendor_contact_email" VARCHAR(255) NULL DEFAULT NULL;

-- 2. E-Mail-Korrespondenz-Tabelle für Beschaffungsakten (APP#)
CREATE TABLE IF NOT EXISTS "app_procurement_emails" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NULL DEFAULT NULL,
    "direction" VARCHAR(20) NOT NULL DEFAULT 'outbound',
    "recipient_type" VARCHAR(30) NOT NULL DEFAULT 'third_party',
    "action_type" VARCHAR(20) NOT NULL DEFAULT 'compose',
    "from_email" VARCHAR(255) NOT NULL,
    "from_name" VARCHAR(255) NULL DEFAULT NULL,
    "to_email" VARCHAR(255) NOT NULL,
    "to_name" VARCHAR(255) NULL DEFAULT NULL,
    "cc_emails" TEXT NULL DEFAULT NULL,
    "subject" VARCHAR(255) NOT NULL,
    "body_text" TEXT NOT NULL,
    "message_id" VARCHAR(255) NULL DEFAULT NULL,
    "in_reply_to" VARCHAR(255) NULL DEFAULT NULL,
    "references_header" TEXT NULL DEFAULT NULL,
    "reply_to_email_id" INTEGER NULL DEFAULT NULL,
    "sent_by_user_id" INTEGER NULL DEFAULT NULL,
    "mail_account_id" INTEGER NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_pe_procurement" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_pe_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_pe_sender" FOREIGN KEY ("sent_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_pe_account" FOREIGN KEY ("mail_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_pe_proc_created" ON "app_procurement_emails" ("procurement_id", "created_at");
CREATE INDEX IF NOT EXISTS "idx_pe_message_id" ON "app_procurement_emails" ("message_id");
CREATE INDEX IF NOT EXISTS "idx_pe_gate" ON "app_procurement_emails" ("gate_instance_id");

-- 3. Verknüpfung importierter E-Mail-Anhänge in app_procurement_attachments
ALTER TABLE "app_procurement_attachments"
    ADD COLUMN IF NOT EXISTS "procurement_email_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_proc_att_email'
    ) THEN
        ALTER TABLE "app_procurement_attachments"
            ADD CONSTRAINT "fk_proc_att_email"
            FOREIGN KEY ("procurement_email_id")
            REFERENCES "app_procurement_emails" ("id")
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_proc_att_email" ON "app_procurement_attachments" ("procurement_email_id");

-- 4. RBAC-Berechtigung procurement.email.send anlegen & Rollen zuweisen
INSERT INTO "permissions" ("slug", "module", "description")
VALUES (
    'procurement.email.send',
    'app_procurement',
    'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten'
)
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'agent', 'approver')
  AND p."slug" = 'procurement.email.send'
ON CONFLICT DO NOTHING;
