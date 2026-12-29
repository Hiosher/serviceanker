-- ============================================================================
-- Migration: 103_add_ticket_follow_ups.sql (PostgreSQL 14+)
-- Feature: F-122 - Wiedervorlagen für Tickets (Follow-ups, Snooze & Fristerinnerungen)
-- ============================================================================

-- 1. Neue Tabelle: ticket_follow_ups
CREATE TABLE IF NOT EXISTS "ticket_follow_ups" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL REFERENCES "tickets" ("id") ON DELETE CASCADE,
    "status" VARCHAR(32) NOT NULL DEFAULT 'scheduled',
    "due_at" TIMESTAMP NOT NULL,
    "note" VARCHAR(500) NULL DEFAULT NULL,
    "auto_resume_on_due" SMALLINT NOT NULL DEFAULT 1,
    "cancel_on_reply" SMALLINT NOT NULL DEFAULT 1,
    "created_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "updated_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "triggered_at" TIMESTAMP NULL DEFAULT NULL,
    "notified_at" TIMESTAMP NULL DEFAULT NULL,
    "resolved_at" TIMESTAMP NULL DEFAULT NULL,
    "resolved_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "resolution_reason" VARCHAR(64) NULL DEFAULT NULL,
    "reschedule_count" INTEGER NOT NULL DEFAULT 0,
    "history_json" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_tfu_ticket_status" ON "ticket_follow_ups" ("ticket_id", "status");
CREATE INDEX IF NOT EXISTS "idx_tfu_status_due_at" ON "ticket_follow_ups" ("status", "due_at");

-- 2. Denormalisierte Schnellzugriffsspalten auf tickets
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'follow_up_at'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "follow_up_at" TIMESTAMP NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'follow_up_status'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "follow_up_status" VARCHAR(20) NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'follow_up_set_at'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "follow_up_set_at" TIMESTAMP NULL DEFAULT NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_tickets_follow_up" ON "tickets" ("follow_up_status", "follow_up_at");

-- 3. Standard-Konfiguration in system_settings (idempotent)
INSERT INTO "system_settings" ("setting_key", "setting_value", "description") VALUES
('ticket.follow_up.enabled', '1', 'Wiedervorlagen für Tickets aktiviert (0/1, F-122)'),
('ticket.follow_up.default_time', '09:00', 'Standard-Uhrzeit (HH:MM) für neue Ticket-Wiedervorlagen (F-122)'),
('ticket.follow_up.default_auto_resume', '1', 'Standard: Bei Fälligkeit Warten-Status still auf In Bearbeitung setzen (0/1, F-122)'),
('ticket.follow_up.default_cancel_on_reply', '1', 'Standard: Bei eingehender Kunden-/Drittantwort Wiedervorlage automatisch aufheben (0/1, F-122)'),
('ticket.follow_up.mandatory_on_pending', '0', 'Optional: Wiedervorlage beim Wechsel auf Warten verpflichtend erzwingen (0/1, F-122)')
ON CONFLICT ("setting_key") DO NOTHING;
