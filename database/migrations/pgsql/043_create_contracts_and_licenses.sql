-- ============================================================================
-- Migration: 043_create_contracts_and_licenses.sql (PostgreSQL)
-- Feature: F-035 - IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)
-- ============================================================================

-- 1. Tabelle für Verträge
CREATE TABLE IF NOT EXISTS "contracts" (
    "id" SERIAL PRIMARY KEY,
    "contract_number" VARCHAR(64) NOT NULL UNIQUE,
    "title" VARCHAR(255) NOT NULL,
    "contract_type" VARCHAR(64) NOT NULL,
    "vendor_name" VARCHAR(150) NOT NULL,
    "cost_center" VARCHAR(64) NULL,
    "cost_amount" NUMERIC(12, 2) NULL,
    "cost_interval" VARCHAR(32) NOT NULL DEFAULT 'yearly',
    "start_date" DATE NOT NULL,
    "end_date" DATE NULL,
    "cancellation_period_days" INTEGER NOT NULL DEFAULT 90,
    "auto_renewal_months" INTEGER NOT NULL DEFAULT 12,
    "status" VARCHAR(32) NOT NULL DEFAULT 'active',
    "responsible_user_id" INTEGER NOT NULL,
    "notes" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_contract_user" FOREIGN KEY ("responsible_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_contract_status" ON "contracts" ("status");
CREATE INDEX IF NOT EXISTS "idx_contract_end_date" ON "contracts" ("end_date");

-- 2. Verknüpfungstabelle zwischen Verträgen und CMDB-Assets
CREATE TABLE IF NOT EXISTS "contract_asset_links" (
    "id" SERIAL PRIMARY KEY,
    "contract_id" INTEGER NOT NULL,
    "ci_item_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cal_contract" FOREIGN KEY ("contract_id") REFERENCES "contracts" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cal_asset" FOREIGN KEY ("ci_item_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_contract_asset" UNIQUE ("contract_id", "ci_item_id")
);

-- 3. Tabelle für Software-Lizenzen (Pools)
CREATE TABLE IF NOT EXISTS "software_licenses" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(255) NOT NULL,
    "publisher" VARCHAR(150) NOT NULL,
    "license_model" VARCHAR(64) NOT NULL,
    "total_quantity" INTEGER NOT NULL DEFAULT 1,
    "contract_id" INTEGER NULL,
    "expiry_date" DATE NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_lic_contract" FOREIGN KEY ("contract_id") REFERENCES "contracts" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_lic_contract" ON "software_licenses" ("contract_id");

-- 4. Tabelle für Lizenzzuweisungen
CREATE TABLE IF NOT EXISTS "license_assignments" (
    "id" SERIAL PRIMARY KEY,
    "license_id" INTEGER NOT NULL,
    "user_id" INTEGER NULL,
    "ci_item_id" INTEGER NULL,
    "assigned_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_la_license" FOREIGN KEY ("license_id") REFERENCES "software_licenses" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_la_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_la_asset" FOREIGN KEY ("ci_item_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_la_license" ON "license_assignments" ("license_id");
CREATE INDEX IF NOT EXISTS "idx_la_user" ON "license_assignments" ("user_id");
CREATE INDEX IF NOT EXISTS "idx_la_asset" ON "license_assignments" ("ci_item_id");

-- 5. Tabelle für DIN 66399 Entsorgungsnachweise
CREATE TABLE IF NOT EXISTS "asset_disposals" (
    "id" SERIAL PRIMARY KEY,
    "ci_item_id" INTEGER NOT NULL UNIQUE,
    "disposal_date" DATE NOT NULL,
    "disposal_company" VARCHAR(150) NOT NULL,
    "security_level" VARCHAR(32) NOT NULL DEFAULT 'H-5',
    "certificate_number" VARCHAR(100) NOT NULL,
    "disposed_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ad_asset" FOREIGN KEY ("ci_item_id") REFERENCES "configuration_items" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_ad_user" FOREIGN KEY ("disposed_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

-- 6. Modul-Setting
INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES ('module.contract_and_license_management.enabled', '1', 'IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)')
ON CONFLICT ("setting_key") DO UPDATE SET "description" = EXCLUDED."description";

-- 7. Berechtigungen registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('contract.view', 'contract_and_license_management', 'Verträge und zugehörige Assets/Lizenzen einsehen'),
('contract.create', 'contract_and_license_management', 'Neue Verträge anlegen'),
('contract.edit', 'contract_and_license_management', 'Bestehende Verträge bearbeiten und verknüpfen'),
('contract.delete', 'contract_and_license_management', 'Verträge löschen'),
('contract.manage', 'contract_and_license_management', 'Vollständige Vertragsverwaltung'),
('license.view', 'contract_and_license_management', 'Lizenzpools und Compliance-Dashboard einsehen'),
('license.assign', 'contract_and_license_management', 'Lizenzen an Benutzer oder CIs zuweisen oder entziehen'),
('license.manage', 'contract_and_license_management', 'Lizenzpools anlegen, bearbeiten und verwalten'),
('asset.dispose', 'contract_and_license_management', 'DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 8. Berechtigungen den Rollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.delete', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'contract.view', 'contract.create', 'contract.edit', 'contract.manage',
    'license.view', 'license.assign', 'license.manage', 'asset.dispose'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'contract.view', 'contract.create', 'contract.edit', 'license.view', 'asset.dispose'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'contract.view', 'license.view'
)
ON CONFLICT DO NOTHING;

