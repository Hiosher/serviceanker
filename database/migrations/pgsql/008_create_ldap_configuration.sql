-- ============================================================================
-- Migration: 008_create_ldap_configuration.sql
-- Beschreibung: Tabellen für LDAP(S)-Konfiguration, Gruppen-Mappings und Sync-Status
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ldap_configs (Zentrale LDAP/AD-Verbindungskonfiguration)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ldap_configs" (
    "id" SERIAL PRIMARY KEY,
    "is_enabled" SMALLINT NOT NULL DEFAULT 0,
    "server_name" VARCHAR(100) NOT NULL DEFAULT 'Primary Domain Controller',
    "host" VARCHAR(191) NOT NULL,
    "port" INTEGER NOT NULL DEFAULT 636,
    "encryption" VARCHAR(20) NOT NULL DEFAULT 'ldaps',
    "verify_cert" SMALLINT NOT NULL DEFAULT 1,
    "ca_cert_path" VARCHAR(255) NULL,
    "bind_dn" VARCHAR(255) NULL,
    "bind_password_encrypted" TEXT NULL,
    "base_dn" VARCHAR(255) NOT NULL,
    "user_search_filter" VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(sAMAccountName={username}))',
    "user_sync_filter" VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))',
    "group_base_dn" VARCHAR(255) NULL,
    "group_search_filter" VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=group)(cn=*))',
    "group_member_attribute" VARCHAR(50) NOT NULL DEFAULT 'member',
    "attribute_mapping" JSONB NOT NULL,
    "default_role_id" INTEGER NOT NULL,
    "jit_provisioning" SMALLINT NOT NULL DEFAULT 1,
    "sync_on_login" SMALLINT NOT NULL DEFAULT 1,
    "deactivate_missing_users" SMALLINT NOT NULL DEFAULT 1,
    "last_sync_at" TIMESTAMP NULL DEFAULT NULL,
    "last_sync_status" VARCHAR(30) NULL,
    "last_sync_message" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ldap_default_role" FOREIGN KEY ("default_role_id") REFERENCES "roles" ("id") ON DELETE RESTRICT
);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ldap_group_mappings (Zuordnung LDAP-Gruppe <-> ServiceAnker-Rolle & Service-Center)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ldap_group_mappings" (
    "id" SERIAL PRIMARY KEY,
    "ldap_config_id" INTEGER NOT NULL,
    "group_dn" VARCHAR(255) NOT NULL,
    "group_name" VARCHAR(100) NOT NULL,
    "target_role_id" INTEGER NOT NULL,
    "target_service_center_id" INTEGER NULL,
    "priority" INTEGER NOT NULL DEFAULT 10,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_lgm_config" FOREIGN KEY ("ldap_config_id") REFERENCES "ldap_configs" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_lgm_role" FOREIGN KEY ("target_role_id") REFERENCES "roles" ("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_ldap_mapping_group" ON "ldap_group_mappings" ("group_dn");

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: users (Kennzeichnung von LDAP-Benutzern & eindeutige GUID)
-- ----------------------------------------------------------------------------
ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "auth_source" VARCHAR(20) NOT NULL DEFAULT 'local',
    ADD COLUMN IF NOT EXISTS "ldap_guid" VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS "ldap_dn" VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS "ldap_synced_at" TIMESTAMP NULL DEFAULT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS "uniq_users_ldap_guid" ON "users" ("ldap_guid");
CREATE INDEX IF NOT EXISTS "idx_users_auth_source" ON "users" ("auth_source");

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für LDAP-Administration (RBAC)
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('ldap.manage', 'admin', 'LDAP-Konfiguration und Gruppen-Mappings verwalten'),
    ('ldap.sync',   'admin', 'LDAP-Synchronisation manuell starten'),
    ('ldap.view',   'admin', 'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Admin erhält alle 3 Berechtigungen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('ldap.manage', 'ldap.sync', 'ldap.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Revisor erhält ldap.view (Read-Only)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" = 'ldap.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
