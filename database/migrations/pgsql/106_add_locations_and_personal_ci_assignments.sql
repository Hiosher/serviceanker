-- ============================================================================
-- Migration: 106_add_locations_and_personal_ci_assignments.sql (PostgreSQL 14+)
-- Feature: F-126 - Hierarchische Standorte (Standort -> Gebäude -> Etage -> Raum),
--                  Benutzer-Standort & persönliche CI-Zuordnung mit Ausgabehistorie
-- ============================================================================

-- 1. Neue Tabelle: locations
CREATE TABLE IF NOT EXISTS "locations" (
    "id" SERIAL PRIMARY KEY,
    "parent_id" INTEGER NULL DEFAULT NULL REFERENCES "locations" ("id") ON DELETE RESTRICT,
    "type" VARCHAR(20) NOT NULL,
    "name" VARCHAR(150) NOT NULL,
    "code" VARCHAR(50) NULL DEFAULT NULL,
    "description" VARCHAR(500) NULL DEFAULT NULL,
    "sort_order" INTEGER NOT NULL DEFAULT 100,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_locations_parent" ON "locations" ("parent_id");
CREATE INDEX IF NOT EXISTS "idx_locations_type_active" ON "locations" ("type", "is_active");
CREATE INDEX IF NOT EXISTS "idx_locations_sort" ON "locations" ("parent_id", "sort_order", "name");

-- 2. Erweiterung: configuration_items um location_id und assigned_user_id
ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "location_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_location_id') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_location_id"
            FOREIGN KEY ("location_id")
            REFERENCES "locations" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_ci_location_id" ON "configuration_items" ("location_id");

ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "assigned_user_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_assigned_user_id') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_assigned_user_id"
            FOREIGN KEY ("assigned_user_id")
            REFERENCES "users" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_ci_assigned_user_id" ON "configuration_items" ("assigned_user_id");

-- 3. Erweiterung: users um location_id
ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "location_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_users_location_id') THEN
        ALTER TABLE "users"
            ADD CONSTRAINT "fk_users_location_id"
            FOREIGN KEY ("location_id")
            REFERENCES "locations" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_users_location_id" ON "users" ("location_id");

-- 4. Neue Tabelle: ci_user_assignments (Ausgabehistorie am CI)
CREATE TABLE IF NOT EXISTS "ci_user_assignments" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NOT NULL REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    "user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "user_display_name_snapshot" VARCHAR(200) NOT NULL,
    "assigned_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "unassigned_at" TIMESTAMP NULL DEFAULT NULL,
    "assigned_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "unassigned_by_user_id" INTEGER NULL DEFAULT NULL REFERENCES "users" ("id") ON DELETE SET NULL,
    "assign_note" VARCHAR(500) NULL DEFAULT NULL,
    "return_note" VARCHAR(500) NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_ci_assign_ci_active" ON "ci_user_assignments" ("ci_id", "unassigned_at");
CREATE INDEX IF NOT EXISTS "idx_ci_assign_user_active" ON "ci_user_assignments" ("user_id", "unassigned_at");
CREATE INDEX IF NOT EXISTS "idx_ci_assign_assigned_at" ON "ci_user_assignments" ("ci_id", "assigned_at");

-- 5. Erweiterung: cmdb_type_templates um supports_personal_assignment
ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "supports_personal_assignment" SMALLINT NOT NULL DEFAULT 0;

UPDATE "cmdb_type_templates"
SET "supports_personal_assignment" = 1
WHERE "ci_type" = 'workstation';

-- 6. Neue RBAC-Berechtigungen location.view & location.manage (idempotent)
INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'location.view', 'location', 'Standorte, Gebäude, Etagen und Räume einsehen', 0
WHERE NOT EXISTS (
    SELECT 1 FROM "permissions" WHERE "slug" = 'location.view'
);

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'location.manage', 'location', 'Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen', 0
WHERE NOT EXISTS (
    SELECT 1 FROM "permissions" WHERE "slug" = 'location.manage'
);

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" = 'location.view'
WHERE r."slug" IN ('admin', 'teamlead', 'agent', 'asset_manager', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" = 'location.manage'
WHERE r."slug" IN ('admin', 'asset_manager')
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );
