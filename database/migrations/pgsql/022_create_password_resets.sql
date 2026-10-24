-- ============================================================================
-- Migration: 022_create_password_resets.sql
-- Feature: Benutzer-Kennwortreset per E-Mail & Self-Service
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: password_resets (Sichere Einmal-Tokens für Kennwort-Reset)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "password_resets" (
    "id" BIGSERIAL PRIMARY KEY,
    "user_id" INTEGER NOT NULL,
    "token_hash" VARCHAR(64) NOT NULL ,
    "expires_at" TIMESTAMP NOT NULL,
    "used_at" TIMESTAMP NULL DEFAULT NULL,
    "created_by_user_id" INTEGER NULL ,
    "ip_address" VARCHAR(45) NULL,
    "user_agent" VARCHAR(255) NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_password_resets_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_password_resets_creator" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_password_resets_token" ON "password_resets" ("token_hash");
CREATE INDEX IF NOT EXISTS "idx_password_resets_user" ON "password_resets" ("user_id");
CREATE INDEX IF NOT EXISTS "idx_password_resets_expires" ON "password_resets" ("expires_at", "used_at");

