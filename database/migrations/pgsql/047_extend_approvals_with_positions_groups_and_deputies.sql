-- ============================================================================
-- Migration: 047_extend_approvals_with_positions_groups_and_deputies.sql (PostgreSQL)
-- Feature: F-039 - Erweiterte Genehmiger-Quellen & Stellvertreter-Regelung
-- ============================================================================

-- 1. Spalten in ticket_approvals ergänzen
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "approver_source" VARCHAR(30) NOT NULL DEFAULT 'role';
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "deputy_user_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "decided_by_user_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "position_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "custom_group_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "ldap_group_name" VARCHAR(150) NULL;

CREATE INDEX IF NOT EXISTS "idx_appr_deputy" ON "ticket_approvals" ("deputy_user_id");
CREATE INDEX IF NOT EXISTS "idx_appr_position" ON "ticket_approvals" ("position_id");
CREATE INDEX IF NOT EXISTS "idx_appr_custom_group" ON "ticket_approvals" ("custom_group_id");

-- 2. Tabelle für Benutzer-Stellvertreter (user_deputies)
CREATE TABLE IF NOT EXISTS "user_deputies" (
    "id" SERIAL PRIMARY KEY,
    "user_id" INTEGER NOT NULL,
    "deputy_user_id" INTEGER NOT NULL,
    "valid_from" DATE NULL,
    "valid_until" DATE NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uniq_user_deputy" UNIQUE ("user_id", "deputy_user_id"),
    CONSTRAINT "fk_ud_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ud_deputy" FOREIGN KEY ("deputy_user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_deputy_user" ON "user_deputies" ("deputy_user_id");
CREATE INDEX IF NOT EXISTS "idx_user_deputy_active" ON "user_deputies" ("user_id", "is_active");

-- 3. RBAC-Berechtigung für Stellvertreter-Verwaltung
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('user.deputies.manage', 'ticketing', 'Eigene Stellvertreter für Freigaben und Genehmigungsworkflows verwalten')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- Berechtigung allen relevanten Rollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE p."slug" = 'user.deputies.manage'
  AND r."slug" IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor')
ON CONFLICT DO NOTHING;

