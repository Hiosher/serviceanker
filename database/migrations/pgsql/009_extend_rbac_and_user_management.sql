-- ============================================================================
-- Migration: 009_extend_rbac_and_user_management.sql
-- Beschreibung: Erweiterung der Rollen-Tabelle um Custom-Role-Flags & Basistyp
--               sowie Erweiterung der Benutzer-Tabelle um auth_source und Deaktivierung
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: roles (Schutz von Systemrollen & ITIL-Basistyp)
-- ----------------------------------------------------------------------------
ALTER TABLE "roles"
    ADD COLUMN IF NOT EXISTS "is_system" SMALLINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "base_role" VARCHAR(50) NOT NULL DEFAULT 'requester';

CREATE INDEX IF NOT EXISTS "idx_roles_system" ON "roles" ("is_system");

-- Bestehende 6 Standardrollen als geschützte Systemrollen markieren
UPDATE "roles" SET "is_system" = 1, "base_role" = "slug" WHERE "slug" IN ('requester', 'agent', 'teamlead', 'approver', 'revisor', 'admin');

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: users (Vorbereitung auth_source für F-003 & Deaktivierungs-Metadaten)
-- ----------------------------------------------------------------------------
ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "auth_source" VARCHAR(20) NOT NULL DEFAULT 'local',
    ADD COLUMN IF NOT EXISTS "deactivated_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "deactivated_by_user_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "must_change_password" SMALLINT NOT NULL DEFAULT 0;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_users_deactivated_by') THEN
        ALTER TABLE "users"
            ADD CONSTRAINT "fk_users_deactivated_by" FOREIGN KEY ("deactivated_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 3. Neue Berechtigung: role.manage
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('role.manage', 'admin', 'Rollen und Berechtigungs-Matrix verwalten')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- role.manage der Admin-Rolle zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" = 'role.manage'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
