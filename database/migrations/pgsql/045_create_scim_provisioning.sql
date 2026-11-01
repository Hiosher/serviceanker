-- ============================================================================
-- Migration: 045_create_scim_provisioning.sql (PostgreSQL)
-- Feature: F-034 - SCIM 2.0 Enterprise Identity Provisioning API (RFC 7643 / RFC 7644)
-- ============================================================================

-- 1. Tabelle für SCIM API-Tokens
CREATE TABLE IF NOT EXISTS "scim_api_tokens" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(100) NOT NULL,
    "token_hash" VARCHAR(64) NOT NULL UNIQUE,
    "token_prefix" VARCHAR(16) NOT NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "expires_at" TIMESTAMP NULL,
    "last_used_at" TIMESTAMP NULL,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_scim_token_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

-- 2. Tabelle für SCIM Gruppen- und Rollen-Mappings
CREATE TABLE IF NOT EXISTS "scim_group_mappings" (
    "id" SERIAL PRIMARY KEY,
    "scim_group_name" VARCHAR(150) NOT NULL UNIQUE,
    "target_role_id" INTEGER NOT NULL,
    "target_service_center_id" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_scim_map_role" FOREIGN KEY ("target_role_id") REFERENCES "roles" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_scim_map_sc" FOREIGN KEY ("target_service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL
);

-- 3. Erweiterung der users-Tabelle um SCIM External ID
ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "scim_external_id" VARCHAR(191) NULL UNIQUE;

-- 4. Modul-Default-Einstellung in system_settings
INSERT INTO "system_settings" ("setting_key", "setting_value")
VALUES ('module.scim.enabled', '0')
ON CONFLICT ("setting_key") DO NOTHING;

-- 5. RBAC-Berechtigungen für SCIM 2.0 registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('scim.manage', 'scim', 'SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten'),
('scim.view', 'scim', 'SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'scim.manage', 'scim.view'
)
ON CONFLICT DO NOTHING;

-- Revisor: Revisionssicherer Lesezugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'scim.view'
)
ON CONFLICT DO NOTHING;

