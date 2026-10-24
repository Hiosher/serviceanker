-- ============================================================================
-- Migration: 027_create_import_export_module.sql (PostgreSQL)
-- Feature: 017 - Konfigurierbares Import- & Export-Modul (F-017)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "import_export_templates" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "type" VARCHAR(10) NOT NULL,
    "domain" VARCHAR(64) NOT NULL,
    "entity_type" VARCHAR(64) NOT NULL,
    "format" VARCHAR(10) NOT NULL DEFAULT 'csv',
    "matching_key" VARCHAR(64) NULL,
    "field_mappings" JSONB NOT NULL,
    "filter_criteria" JSONB NULL,
    "description" VARCHAR(255) NULL,
    "created_by" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_iet_created_by" FOREIGN KEY ("created_by") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_iet_domain_type" ON "import_export_templates" ("domain", "type");

CREATE TABLE IF NOT EXISTS "import_jobs" (
    "id" SERIAL PRIMARY KEY,
    "template_id" INTEGER NULL,
    "domain" VARCHAR(64) NOT NULL,
    "entity_type" VARCHAR(64) NOT NULL,
    "mode" VARCHAR(20) NOT NULL DEFAULT 'upsert',
    "transaction_mode" VARCHAR(30) NOT NULL DEFAULT 'rollback_on_error',
    "status" VARCHAR(20) NOT NULL DEFAULT 'previewed',
    "source_filename" VARCHAR(255) NOT NULL,
    "stored_filepath" VARCHAR(255) NOT NULL,
    "file_hash_sha256" CHAR(64) NOT NULL,
    "total_rows" INTEGER NOT NULL DEFAULT 0,
    "inserted_rows" INTEGER NOT NULL DEFAULT 0,
    "updated_rows" INTEGER NOT NULL DEFAULT 0,
    "skipped_rows" INTEGER NOT NULL DEFAULT 0,
    "failed_rows" INTEGER NOT NULL DEFAULT 0,
    "error_summary" JSONB NULL,
    "error_filepath" VARCHAR(255) NULL,
    "user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "completed_at" TIMESTAMP NULL,
    CONSTRAINT "fk_ij_template" FOREIGN KEY ("template_id") REFERENCES "import_export_templates" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_ij_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_ij_domain_status" ON "import_jobs" ("domain", "status");
CREATE INDEX IF NOT EXISTS "idx_ij_created_at" ON "import_jobs" ("created_at");

INSERT INTO "permissions" ("slug", "module", "description") VALUES
('data.templates.manage', 'data', 'Import- und Export-Vorlagen fuer alle Bereiche verwalten'),
('data.history.view',     'data', 'Verlauf und Pruefprotokolle aller Datenimporte einsehen'),
('data.cmdb.import',      'data', 'Configuration Items und Inventardaten importieren'),
('data.cmdb.export',      'data', 'Configuration Items und Inventardaten exportieren'),
('data.irm.import',       'data', 'Stellen und Berechtigungen (IRM) importieren'),
('data.irm.export',       'data', 'Stellen und Berechtigungen (IRM) exportieren')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id" FROM "roles" r CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."module" = 'data'
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id" FROM "roles" r CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN ('data.history.view', 'data.cmdb.export', 'data.irm.export')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id" FROM "roles" r CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" = 'data.history.view'
ON CONFLICT DO NOTHING;
