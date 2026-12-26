-- ============================================================================
-- Migration: 096_add_ticket_co_requesters.sql (PostgreSQL 14+)
-- Feature: F-114 - Mehrere Melder (Mitmelder / Co-Requester) & „Im Auftrag melden“
--                  bei Incidents und Service Requests
-- ============================================================================

-- 1. Ersteller-Nachweis auf tickets
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'created_by_user_id'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "created_by_user_id" INTEGER NULL DEFAULT NULL
            REFERENCES "users" ("id") ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_tickets_created_by" ON "tickets" ("created_by_user_id");

-- 2. Neue Tabelle: ticket_co_requesters
CREATE TABLE IF NOT EXISTS "ticket_co_requesters" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL REFERENCES "tickets" ("id") ON DELETE CASCADE,
    "user_id" INTEGER NOT NULL REFERENCES "users" ("id") ON DELETE CASCADE,
    "added_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "confidential_acknowledged" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_ticket_co_requester" UNIQUE ("ticket_id", "user_id")
);

CREATE INDEX IF NOT EXISTS "idx_tcr_user" ON "ticket_co_requesters" ("user_id");
CREATE INDEX IF NOT EXISTS "idx_tcr_ticket" ON "ticket_co_requesters" ("ticket_id");

-- 3. Service-Center-Steuerung: service_centers.allow_requester_co_requesters
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'service_centers'
          AND column_name = 'allow_requester_co_requesters'
    ) THEN
        ALTER TABLE "service_centers"
            ADD COLUMN "allow_requester_co_requesters" SMALLINT NOT NULL DEFAULT 1;
        UPDATE "service_centers"
            SET "allow_requester_co_requesters" = 0
            WHERE "is_confidential" = 1;
    END IF;
END $$;

-- 4. Vorlagen-Steuerung: service_catalog_items.allow_co_requesters & allow_on_behalf_of
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'service_catalog_items'
          AND column_name = 'allow_co_requesters'
    ) THEN
        ALTER TABLE "service_catalog_items"
            ADD COLUMN "allow_co_requesters" SMALLINT NOT NULL DEFAULT 1;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'service_catalog_items'
          AND column_name = 'allow_on_behalf_of'
    ) THEN
        ALTER TABLE "service_catalog_items"
            ADD COLUMN "allow_on_behalf_of" SMALLINT NOT NULL DEFAULT 1;
    END IF;
END $$;
