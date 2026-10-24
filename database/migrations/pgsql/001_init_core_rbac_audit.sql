-- ============================================================================
-- Migration: 001_init_core_rbac_audit.sql
-- Beschreibung: Initialisiert das Fundament für ServiceAnker (Meilenstein 1)
-- Enthält: Rollen, Berechtigungen (RBAC), Benutzer (inkl. DSGVO-Flags) & Audit-Log
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: roles (Die 6 festen ITIL-Systemrollen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "roles" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(50) NOT NULL UNIQUE ,
    "name" VARCHAR(100) NOT NULL ,
    "description" VARCHAR(255) NULL ,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: permissions (Feingranulare Berechtigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "permissions" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(100) NOT NULL UNIQUE ,
    "module" VARCHAR(50) NOT NULL ,
    "description" VARCHAR(255) NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "idx_permissions_module" ON "permissions" ("module");

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: role_permissions (Zuweisung Rolle <-> Berechtigung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "role_permissions" (
    "role_id" INTEGER NOT NULL,
    "permission_id" INTEGER NOT NULL,
    PRIMARY KEY ("role_id", "permission_id"),
    CONSTRAINT "fk_rp_role" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_rp_permission" FOREIGN KEY ("permission_id") REFERENCES "permissions" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

-- ----------------------------------------------------------------------------
-- 4. Tabelle: users (Benutzerkonten inkl. Brute-Force-Schutz & DSGVO-Flags)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "users" (
    "id" SERIAL PRIMARY KEY,
    "role_id" INTEGER NOT NULL,
    "username" VARCHAR(100) NOT NULL UNIQUE,
    "email" VARCHAR(191) NOT NULL UNIQUE,
    "password_hash" VARCHAR(255) NOT NULL ,
    "first_name" VARCHAR(100) NOT NULL,
    "last_name" VARCHAR(100) NOT NULL,
    "department" VARCHAR(100) NULL ,
    "phone" VARCHAR(50) NULL,
    "is_active" SMALLINT(1) NOT NULL DEFAULT 1 ,
    "is_anonymized" SMALLINT(1) NOT NULL DEFAULT 0 ,
    "anonymized_at" TIMESTAMP NULL DEFAULT NULL,
    "failed_login_attempts" SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    "locked_until" TIMESTAMP NULL DEFAULT NULL ,
    "last_login_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT "fk_users_role" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_users_role" ON "users" ("role_id");
CREATE INDEX IF NOT EXISTS "idx_users_active_anon" ON "users" ("is_active", "is_anonymized");

-- ----------------------------------------------------------------------------
-- 5. Tabelle: audit_logs (Revisionssicherer Append-Only Audit-Trail)
-- WICHTIG: Kein ON DELETE CASCADE auf actor_user_id, damit Logs niemals
--          automatisch verschwinden. Millisekunden-Präzision TIMESTAMP(3).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "audit_logs" (
    "id" BIGSERIAL PRIMARY KEY,
    "actor_user_id" INTEGER NULL ,
    "entity_type" VARCHAR(50) NOT NULL ,
    "entity_id" INTEGER NOT NULL ,
    "action" VARCHAR(50) NOT NULL ,
    "old_values" JSONB NULL ,
    "new_values" JSONB NULL ,
    "ip_address" VARCHAR(45) NULL ,
    "user_agent" VARCHAR(255) NULL,
    "created_at" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT "fk_audit_actor" FOREIGN KEY ("actor_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_audit_entity" ON "audit_logs" ("entity_type", "entity_id");
CREATE INDEX IF NOT EXISTS "idx_audit_actor" ON "audit_logs" ("actor_user_id");
CREATE INDEX IF NOT EXISTS "idx_audit_action" ON "audit_logs" ("action");
CREATE INDEX IF NOT EXISTS "idx_audit_created" ON "audit_logs" ("created_at");

