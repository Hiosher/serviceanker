-- ============================================================================
-- Migration: 036_ticket_activity_and_user_reads.sql (PostgreSQL)
-- Feature: F-024 - Ticket-Aktivitätstracking, Antwortindikatoren & Ungelesen-Status
-- ============================================================================

-- 1. Spalten in tickets für Aktivitätstracking ergänzen
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "last_activity_at" TIMESTAMP NULL;
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "last_activity_author_name" VARCHAR(150) NULL;
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "last_activity_is_requester" SMALLINT NOT NULL DEFAULT 0;

CREATE INDEX IF NOT EXISTS "idx_tickets_last_activity" ON "tickets" ("last_activity_at");
CREATE INDEX IF NOT EXISTS "idx_tickets_last_req" ON "tickets" ("last_activity_is_requester");

-- 2. Bestehende Tickets initialisieren
UPDATE "tickets"
SET "last_activity_at" = "updated_at"
WHERE "last_activity_at" IS NULL;

-- 3. Tabelle für Ungelesen-Tracking
CREATE TABLE IF NOT EXISTS "ticket_user_reads" (
    "ticket_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "last_read_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("ticket_id", "user_id"),
    CONSTRAINT "fk_tur_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_tur_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_tur_user" ON "ticket_user_reads" ("user_id");
