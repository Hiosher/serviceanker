-- ============================================================================
-- Migration: 013_create_cmdb_qr_and_discovery.sql
-- Feature: F-010 – Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung configuration_items um Barcode-, Tag- und Discovery-Felder
-- ----------------------------------------------------------------------------
ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "asset_tag" VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS "barcode_data" VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS "last_discovery_sync_at" TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS "discovery_source" VARCHAR(50) NULL DEFAULT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS "uq_ci_asset_tag" ON "configuration_items" ("asset_tag");
CREATE INDEX IF NOT EXISTS "idx_ci_asset_tag" ON "configuration_items" ("asset_tag");
CREATE INDEX IF NOT EXISTS "idx_ci_discovery_sync" ON "configuration_items" ("last_discovery_sync_at");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: cmdb_api_keys (Authentifizierung für automatisierte Scanner)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "cmdb_api_keys" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(100) NOT NULL,
    "api_key_hash" VARCHAR(64) NOT NULL UNIQUE,
    "allowed_ci_types" JSONB NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "last_used_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "idx_cmdb_api_key_active" ON "cmdb_api_keys" ("is_active");

-- ----------------------------------------------------------------------------
-- 3. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('cmdb.manage',     'cmdb', 'Configuration Items, QR-Labels und Asset-Tags verwalten'),
    ('cmdb.api_ingest', 'cmdb', 'CMDB Ingest-API für Discovery-Scanner nutzen'),
    ('cmdb.view',       'cmdb', 'Configuration Items und Asset-Historie einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Rolle Asset Manager anlegen falls noch nicht vorhanden
INSERT INTO "roles" ("name", "slug", "description")
VALUES ('Asset Manager', 'asset_manager', 'CMDB- und Asset-Lifecycle-Verwaltung')
ON CONFLICT ("slug") DO NOTHING;

-- Admin erhält alle CMDB-Rechte
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Asset Manager erhält alle CMDB-Rechte
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'asset_manager' AND p."slug" IN ('cmdb.manage', 'cmdb.api_ingest', 'cmdb.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Agent, Teamlead und Revisor erhalten cmdb.view
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('agent', 'teamlead', 'revisor') AND p."slug" = 'cmdb.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
