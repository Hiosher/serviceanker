-- ============================================================================
-- Migration: 017_ticket_email_communication.sql
-- Beschreibung: Outbound Ticket-Mailing an Melder & Dritte sowie Inbound Reply-Threading
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_emails (Protokollierung aller ein- und ausgehenden E-Mails pro Ticket)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_emails" (
    "id" BIGSERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "comment_id" INTEGER NULL,
    "direction" VARCHAR(20) NOT NULL,
    "recipient_type" VARCHAR(30) NOT NULL DEFAULT 'requester',
    "sender_email" VARCHAR(191) NOT NULL,
    "sender_name" VARCHAR(150) NULL,
    "recipient_email" VARCHAR(191) NOT NULL,
    "recipient_name" VARCHAR(150) NULL,
    "cc_emails" TEXT NULL,
    "subject" VARCHAR(255) NOT NULL,
    "body_text" TEXT NOT NULL,
    "body_html" TEXT NULL,
    "message_id" VARCHAR(191) NOT NULL UNIQUE,
    "in_reply_to" VARCHAR(191) NULL,
    "references_header" TEXT NULL,
    "mail_account_id" INTEGER NULL,
    "service_center_id" INTEGER NOT NULL,
    "created_by_user_id" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_te_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_te_comment" FOREIGN KEY ("comment_id") REFERENCES "ticket_comments" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_te_mail_account" FOREIGN KEY ("mail_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_te_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_te_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_te_ticket" ON "ticket_emails" ("ticket_id");
CREATE INDEX IF NOT EXISTS "idx_te_in_reply_to" ON "ticket_emails" ("in_reply_to");
CREATE INDEX IF NOT EXISTS "idx_te_recipient" ON "ticket_emails" ("recipient_email");
CREATE INDEX IF NOT EXISTS "idx_te_created_at" ON "ticket_emails" ("created_at");

-- ----------------------------------------------------------------------------
-- 2. Erweiterung der Tabelle ticket_comments um E-Mail-Herkunfts-Metadaten
-- ----------------------------------------------------------------------------
ALTER TABLE "ticket_comments"
    ADD COLUMN IF NOT EXISTS "is_email" SMALLINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "email_id" BIGINT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tc_email') THEN
        ALTER TABLE "ticket_comments"
            ADD CONSTRAINT "fk_tc_email" FOREIGN KEY ("email_id") REFERENCES "ticket_emails" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 3. Neue Permission: ticket.email.send
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('ticket.email.send', 'ticket', 'Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte.')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Rollen-Zuweisung für admin, teamlead, agent
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'agent')
  AND p."slug" = 'ticket.email.send'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
