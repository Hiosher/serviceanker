-- ============================================================================
-- Migration: 091_add_cmdb_numbering_templates.sql (PostgreSQL 14+)
-- Beschreibung: Konfigurierbare CMDB-Nummernkreise (CI-Nummer & Inventarnummer)
--               in Typ-Vorlagen inkl. persistenter Sequenz-Tabelle (F-107)
-- ============================================================================

-- 1. Erweiterung: cmdb_type_templates um Nummernkreis-Vorgaben
ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "ci_number_pattern" VARCHAR(80) NULL DEFAULT NULL;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "ci_number_reset_period" VARCHAR(20) NOT NULL DEFAULT 'yearly';

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "ci_number_allow_manual" SMALLINT NOT NULL DEFAULT 1;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "asset_tag_pattern" VARCHAR(80) NULL DEFAULT NULL;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "asset_tag_reset_period" VARCHAR(20) NOT NULL DEFAULT 'never';

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "asset_tag_counter_scope" VARCHAR(20) NOT NULL DEFAULT 'per_type';

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "asset_tag_allow_manual" SMALLINT NOT NULL DEFAULT 1;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "asset_tag_auto_channels" SMALLINT NOT NULL DEFAULT 0;

-- 2. Neue Tabelle: cmdb_number_sequences
CREATE TABLE IF NOT EXISTS "cmdb_number_sequences" (
    "id" SERIAL PRIMARY KEY,
    "field_type" VARCHAR(20) NOT NULL,
    "scope_key" VARCHAR(40) NOT NULL,
    "period_key" VARCHAR(16) NOT NULL,
    "last_number" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_cmdb_num_seq_scope" UNIQUE ("field_type", "scope_key", "period_key")
);

CREATE INDEX IF NOT EXISTS "idx_cmdb_num_seq_field_scope"
    ON "cmdb_number_sequences" ("field_type", "scope_key");

-- 3. Standard-Vorlagen für CI-Nummern der 6 CI-Typen vorbelegen (Inventarnummer Opt-in)
UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-SRV-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'server' AND "ci_number_pattern" IS NULL;

UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-WS-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'workstation' AND "ci_number_pattern" IS NULL;

UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-NET-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'network' AND "ci_number_pattern" IS NULL;

UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-SW-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'software' AND "ci_number_pattern" IS NULL;

UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-CLD-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'cloud_service' AND "ci_number_pattern" IS NULL;

UPDATE "cmdb_type_templates"
SET "ci_number_pattern" = 'CI-DB-{JJ}####', "ci_number_reset_period" = 'yearly'
WHERE "ci_type" = 'database' AND "ci_number_pattern" IS NULL;
