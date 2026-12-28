-- ============================================================================
-- Migration: 101_add_ticket_number_aliases.sql (PostgreSQL 14+)
-- Feature: F-117 - Ticket-Umklassifizierung (Anfrage <-> Störung) mit
--                  Nummern-Alias & geführtem Eskalations-Einstieg
-- ============================================================================

-- 1. Neue Tabelle: ticket_number_aliases
CREATE TABLE IF NOT EXISTS "ticket_number_aliases" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL REFERENCES "tickets" ("id") ON DELETE CASCADE,
    "alias_number" VARCHAR(64) NOT NULL,
    "previous_type" VARCHAR(30) NOT NULL,
    "replaced_by_number" VARCHAR(64) NOT NULL,
    "reclassified_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "reason" TEXT NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_ticket_number_aliases_number" UNIQUE ("alias_number")
);

CREATE INDEX IF NOT EXISTS "idx_tna_ticket_created" ON "ticket_number_aliases" ("ticket_id", "created_at");
CREATE INDEX IF NOT EXISTS "idx_tna_reclassified_by" ON "ticket_number_aliases" ("reclassified_by_user_id");

-- 2. Neue RBAC-Berechtigung ticket.reclassify (idempotent) + Rollenzuweisung
INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'ticket.reclassify', 'ticket', 'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren', 0
WHERE NOT EXISTS (
    SELECT 1 FROM "permissions" WHERE "slug" = 'ticket.reclassify'
);

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" = 'ticket.reclassify'
WHERE r."slug" IN ('admin', 'teamlead', 'agent')
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );
