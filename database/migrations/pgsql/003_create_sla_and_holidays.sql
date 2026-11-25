-- ============================================================================
-- Migration: 003_create_sla_and_holidays.sql
-- Beschreibung: Meilenstein 3 – ITIL-Logik & Automatisierung
-- Enthält: SLA-Profile, Geschäftszeiten, Feiertagskalender, SLA-Pause-Tracking,
--          Ticket-SLA-Felder, Regel-Routing, Sub-Tasks, SMTP-Mail-Queue & IMAP-Ingest-Log
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: sla_profiles (Geschäftszeiten, Reaktions- & Lösungszeiten je Priorität)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "sla_profiles" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(60) NOT NULL UNIQUE ,
    "name" VARCHAR(120) NOT NULL ,
    "priority" VARCHAR(30) NOT NULL UNIQUE ,
    "response_time_minutes" INTEGER NOT NULL ,
    "resolution_time_minutes" INTEGER NOT NULL ,
    "warning_threshold_percent" SMALLINT NOT NULL DEFAULT 80,
    "timezone" VARCHAR(64) NOT NULL DEFAULT 'Europe/Berlin',
    "calendar_code" VARCHAR(30) NOT NULL DEFAULT 'DE-BUND',
    "is_24x7" SMALLINT NOT NULL DEFAULT 0,
    "business_days" JSONB NOT NULL,
    "work_start_time" TIME NOT NULL DEFAULT '08:00:00',
    "work_end_time" TIME NOT NULL DEFAULT '17:00:00',
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "idx_sla_priority" ON "sla_profiles" ("priority");
CREATE INDEX IF NOT EXISTS "idx_sla_active" ON "sla_profiles" ("is_active");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: holidays (Regionale Feiertagskalender für Netto-SLA-Berechnung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "holidays" (
    "id" SERIAL PRIMARY KEY,
    "calendar_code" VARCHAR(30) NOT NULL DEFAULT 'DE-BUND',
    "holiday_date" DATE NOT NULL,
    "name" VARCHAR(120) NOT NULL,
    "is_half_day" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_holidays_calendar_date" UNIQUE ("calendar_code", "holiday_date")
);
CREATE INDEX IF NOT EXISTS "idx_holidays_date" ON "holidays" ("holiday_date");

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der Tabelle: tickets (SLA-Zuweisung, Fristen & E-Mail-Thread-ID)
-- ----------------------------------------------------------------------------
ALTER TABLE "tickets"
    ADD COLUMN IF NOT EXISTS "sla_profile_id" INTEGER NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "first_response_due_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "first_responded_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "resolution_due_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "sla_paused_seconds" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "sla_warning_sent_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "sla_breached_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "external_message_id" VARCHAR(255) NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS "idx_tickets_sla_due" ON "tickets" ("status", "resolution_due_at");
CREATE INDEX IF NOT EXISTS "idx_tickets_ext_msgid" ON "tickets" ("external_message_id");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tickets_sla_profile') THEN
        ALTER TABLE "tickets" ADD CONSTRAINT "fk_tickets_sla_profile" FOREIGN KEY ("sla_profile_id") REFERENCES "sla_profiles" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: sla_pauses (SLA-Pause-Tracking nach dem Stop-Watch-Prinzip)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "sla_pauses" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "pause_status" VARCHAR(40) NOT NULL ,
    "reason" VARCHAR(255) NULL ,
    "started_at" TIMESTAMP NOT NULL ,
    "ended_at" TIMESTAMP NULL DEFAULT NULL ,
    "net_paused_seconds" INTEGER NOT NULL DEFAULT 0 ,
    "created_by_user_id" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_sla_pauses_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_sla_pauses_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_sla_pauses_ticket" ON "sla_pauses" ("ticket_id", "ended_at");

-- ----------------------------------------------------------------------------
-- 5. Tabelle: routing_rules (Event-gesteuerte Regel-Engine für Routing & Sub-Tasks)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "routing_rules" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL ,
    "match_category" VARCHAR(100) NULL ,
    "match_catalog_slug" VARCHAR(100) NULL ,
    "target_agent_id" INTEGER NULL ,
    "subtask_templates" JSONB NULL ,
    "priority_order" INTEGER NOT NULL DEFAULT 10,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_routing_agent" FOREIGN KEY ("target_agent_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_routing_active_order" ON "routing_rules" ("is_active", "priority_order");

-- ----------------------------------------------------------------------------
-- 6. Tabelle: ticket_subtasks (Parallele Teilaufgaben aus Workflow-Automatisierung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_subtasks" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "title" VARCHAR(255) NOT NULL,
    "assigned_group" VARCHAR(100) NOT NULL ,
    "is_completed" SMALLINT NOT NULL DEFAULT 0,
    "completed_by_user_id" INTEGER NULL,
    "completed_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_subtasks_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_subtasks_completed_by" FOREIGN KEY ("completed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_subtasks_ticket" ON "ticket_subtasks" ("ticket_id", "is_completed");

-- ----------------------------------------------------------------------------
-- 7. Tabelle: mail_queue (Asynchrone SMTP-Versand-Warteschlange gemäß Regel 7)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "mail_queue" (
    "id" BIGSERIAL PRIMARY KEY,
    "ticket_id" INTEGER NULL,
    "recipient_email" VARCHAR(191) NOT NULL,
    "recipient_name" VARCHAR(150) NULL,
    "subject" VARCHAR(255) NOT NULL,
    "body_text" TEXT NOT NULL,
    "event_name" VARCHAR(100) NOT NULL ,
    "message_id_header" VARCHAR(255) NOT NULL UNIQUE ,
    "in_reply_to_header" VARCHAR(255) NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'queued' ,
    "attempts" SMALLINT NOT NULL DEFAULT 0,
    "max_attempts" SMALLINT NOT NULL DEFAULT 3,
    "last_error" TEXT NULL,
    "scheduled_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "sent_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mail_queue_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_mail_queue_dispatch" ON "mail_queue" ("status", "scheduled_at");
CREATE INDEX IF NOT EXISTS "idx_mail_queue_ticket" ON "mail_queue" ("ticket_id");

-- ----------------------------------------------------------------------------
-- 8. Tabelle: mail_ingest_logs (IMAP-Import-Audit, Duplikatschutz & Rate-Limiting)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "mail_ingest_logs" (
    "id" BIGSERIAL PRIMARY KEY,
    "message_id" VARCHAR(255) NOT NULL UNIQUE ,
    "in_reply_to" VARCHAR(255) NULL,
    "sender_email" VARCHAR(191) NOT NULL,
    "subject" VARCHAR(255) NOT NULL,
    "ticket_id" INTEGER NULL,
    "action_taken" VARCHAR(40) NOT NULL ,
    "suppression_reason" VARCHAR(255) NULL,
    "processed_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ingest_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ingest_sender_rate" ON "mail_ingest_logs" ("sender_email", "processed_at");
CREATE INDEX IF NOT EXISTS "idx_ingest_ticket" ON "mail_ingest_logs" ("ticket_id");

