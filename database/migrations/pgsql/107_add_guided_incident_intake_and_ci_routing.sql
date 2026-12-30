-- ============================================================================
-- Migration: 107_add_guided_incident_intake_and_ci_routing.sql (PostgreSQL 14+)
-- Feature: F-127 - Service-Center-Support-Level (1st/2nd-Level),
--                  CI-1st/2nd-Level-Routing (inkl. Typ-Vorlagen-Vererbung),
--                  Admin-konfigurierbare Störungs-Einstiegsbereiche &
--                  geführte 3-stufige Störungserfassung
-- ============================================================================

-- 1. Erweiterung: service_centers um support_level
ALTER TABLE "service_centers"
    ADD COLUMN IF NOT EXISTS "support_level" VARCHAR(20) NOT NULL DEFAULT 'first_level';

CREATE INDEX IF NOT EXISTS "idx_sc_support_level" ON "service_centers" ("support_level", "is_active");

-- 2. Neue Tabelle: incident_intake_areas
CREATE TABLE IF NOT EXISTS "incident_intake_areas" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(60) NOT NULL UNIQUE,
    "name" VARCHAR(100) NOT NULL,
    "description" VARCHAR(255) NULL DEFAULT NULL,
    "icon" VARCHAR(40) NOT NULL DEFAULT 'help-circle',
    "ci_types_json" TEXT NULL DEFAULT NULL,
    "default_service_center_id" INTEGER NULL DEFAULT NULL REFERENCES "service_centers" ("id") ON DELETE SET NULL,
    "sort_order" INTEGER NOT NULL DEFAULT 100,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_intake_areas_active_sort" ON "incident_intake_areas" ("is_active", "sort_order", "name");

INSERT INTO "incident_intake_areas" ("slug", "name", "description", "icon", "ci_types_json", "sort_order", "is_active")
SELECT 'hardware', 'Hardware & Arbeitsplatz', 'PC, Notebook, Monitor, Drucker, Telefon oder Zubehör', 'monitor', '["workstation","network"]', 10, 1
WHERE NOT EXISTS (SELECT 1 FROM "incident_intake_areas" WHERE "slug" = 'hardware');

INSERT INTO "incident_intake_areas" ("slug", "name", "description", "icon", "ci_types_json", "sort_order", "is_active")
SELECT 'software', 'Software & Anwendungen', 'Programme, E-Mail, Fachanwendungen, Zugriffe oder Cloud-Dienste', 'layers', '["software","cloud_service"]', 20, 1
WHERE NOT EXISTS (SELECT 1 FROM "incident_intake_areas" WHERE "slug" = 'software');

INSERT INTO "incident_intake_areas" ("slug", "name", "description", "icon", "ci_types_json", "sort_order", "is_active")
SELECT 'other', 'Sonstiges', 'Allgemeine Störungen oder wenn kein Bereich eindeutig passt', 'help-circle', NULL, 90, 1
WHERE NOT EXISTS (SELECT 1 FROM "incident_intake_areas" WHERE "slug" = 'other');

-- 3. Erweiterung: service_catalog_items um intake_area_id
ALTER TABLE "service_catalog_items"
    ADD COLUMN IF NOT EXISTS "intake_area_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_sci_intake_area') THEN
        ALTER TABLE "service_catalog_items"
            ADD CONSTRAINT "fk_sci_intake_area"
            FOREIGN KEY ("intake_area_id")
            REFERENCES "incident_intake_areas" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_sci_intake_area" ON "service_catalog_items" ("intake_area_id");

-- 3b. service_catalog_items.default_service_center_id optional (NULL) erlauben (F-127)
ALTER TABLE "service_catalog_items"
    ALTER COLUMN "default_service_center_id" DROP NOT NULL,
    ALTER COLUMN "default_service_center_id" DROP DEFAULT;

-- 4. Erweiterung: cmdb_type_templates um Standard-1st/2nd-Level-SC & Melder-Sichtbarkeit
ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "default_first_level_service_center_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cmdb_tpl_1st_sc') THEN
        ALTER TABLE "cmdb_type_templates"
            ADD CONSTRAINT "fk_cmdb_tpl_1st_sc"
            FOREIGN KEY ("default_first_level_service_center_id")
            REFERENCES "service_centers" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_cmdb_tpl_1st_sc" ON "cmdb_type_templates" ("default_first_level_service_center_id");

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "default_second_level_service_center_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cmdb_tpl_2nd_sc') THEN
        ALTER TABLE "cmdb_type_templates"
            ADD CONSTRAINT "fk_cmdb_tpl_2nd_sc"
            FOREIGN KEY ("default_second_level_service_center_id")
            REFERENCES "service_centers" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_cmdb_tpl_2nd_sc" ON "cmdb_type_templates" ("default_second_level_service_center_id");

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "incident_intake_visible" SMALLINT NOT NULL DEFAULT 0;

UPDATE "cmdb_type_templates"
SET "incident_intake_visible" = 1
WHERE "ci_type" IN ('software', 'cloud_service');

-- 5. Erweiterung: configuration_items um 1st/2nd-Level-SC & incident_selectable
ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "first_level_service_center_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_1st_sc') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_1st_sc"
            FOREIGN KEY ("first_level_service_center_id")
            REFERENCES "service_centers" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_ci_1st_sc" ON "configuration_items" ("first_level_service_center_id");

ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "second_level_service_center_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_2nd_sc') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_2nd_sc"
            FOREIGN KEY ("second_level_service_center_id")
            REFERENCES "service_centers" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_ci_2nd_sc" ON "configuration_items" ("second_level_service_center_id");

ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "incident_selectable" SMALLINT NULL DEFAULT NULL;

-- 6. Erweiterung: tickets um intake_area_id
ALTER TABLE "tickets"
    ADD COLUMN IF NOT EXISTS "intake_area_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tickets_intake_area') THEN
        ALTER TABLE "tickets"
            ADD CONSTRAINT "fk_tickets_intake_area"
            FOREIGN KEY ("intake_area_id")
            REFERENCES "incident_intake_areas" ("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_tickets_intake_area" ON "tickets" ("intake_area_id");
