-- ============================================================================
-- Migration: 032_create_irm_target_system_imports_and_reconciliation.sql (PostgreSQL)
-- Feature: 014 - Identity & Rights Management (IRM)
-- Erweiterung: Soll-Ist Rezertifizierung & Zielsystem-Importe (Snapshots & Vorlagen)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "irm_target_import_templates" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NULL,
    "name" VARCHAR(150) NOT NULL,
    "description" TEXT NULL,
    "delimiter" VARCHAR(5) NOT NULL DEFAULT ';',
    "user_mapping_field" VARCHAR(50) NOT NULL DEFAULT 'email',
    "user_column_name" VARCHAR(100) NOT NULL DEFAULT 'email',
    "entitlement_mapping_field" VARCHAR(50) NOT NULL DEFAULT 'identifier',
    "entitlement_column_name" VARCHAR(100) NOT NULL DEFAULT 'entitlement',
    "account_name_column" VARCHAR(100) NULL,
    "account_status_column" VARCHAR(100) NULL,
    "valid_until_column" VARCHAR(100) NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_targ_templ_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS "irm_target_system_snapshots" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NOT NULL,
    "import_template_id" INTEGER NULL,
    "name" VARCHAR(150) NOT NULL,
    "imported_by" INTEGER NOT NULL,
    "snapshot_date" DATE NOT NULL,
    "filename" VARCHAR(255) NOT NULL,
    "total_records" INTEGER NOT NULL DEFAULT 0,
    "matched_users_count" INTEGER NOT NULL DEFAULT 0,
    "unmatched_users_count" INTEGER NOT NULL DEFAULT 0,
    "notes" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_targ_snap_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_targ_snap_templ" FOREIGN KEY ("import_template_id") REFERENCES "irm_target_import_templates"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_targ_snap_user" FOREIGN KEY ("imported_by") REFERENCES "users"("id") ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS "irm_target_system_snapshot_items" (
    "id" SERIAL PRIMARY KEY,
    "snapshot_id" INTEGER NOT NULL,
    "raw_user_identifier" VARCHAR(191) NOT NULL,
    "raw_entitlement_identifier" VARCHAR(191) NOT NULL,
    "raw_account_name" VARCHAR(191) NULL,
    "raw_account_status" VARCHAR(50) NULL,
    "raw_valid_until" VARCHAR(50) NULL,
    "matched_user_id" INTEGER NULL,
    "matched_entitlement_id" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_snap_item_snap" FOREIGN KEY ("snapshot_id") REFERENCES "irm_target_system_snapshots"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_snap_item_user" FOREIGN KEY ("matched_user_id") REFERENCES "users"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_snap_item_ent" FOREIGN KEY ("matched_entitlement_id") REFERENCES "irm_entitlements"("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_snap_item_lookup" ON "irm_target_system_snapshot_items" ("snapshot_id", "matched_user_id", "matched_entitlement_id");

ALTER TABLE "irm_certification_campaigns" ADD COLUMN IF NOT EXISTS "campaign_type" VARCHAR(30) NOT NULL DEFAULT 'soll_soll';
ALTER TABLE "irm_certification_campaigns" ADD COLUMN IF NOT EXISTS "target_snapshot_id" INTEGER NULL;

ALTER TABLE "irm_certification_items" ALTER COLUMN "user_entitlement_id" DROP NOT NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "snapshot_item_id" INTEGER NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "delta_status" VARCHAR(30) NOT NULL DEFAULT 'conform';
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "target_user_identifier" VARCHAR(191) NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "target_entitlement_identifier" VARCHAR(191) NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "target_account_name" VARCHAR(191) NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "user_id" INTEGER NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "entitlement_id" INTEGER NULL;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "regularized_user_entitlement_id" INTEGER NULL;

INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('irm.target_systems.import', 'irm', 'Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead') AND p."slug" = 'irm.target_systems.import'
ON CONFLICT DO NOTHING;
