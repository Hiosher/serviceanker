-- ============================================================================
-- Migration 073: Persönliche UI-Präferenzen pro Benutzerkonto (F-076)
-- Ziel-DBMS: PostgreSQL 14+ (UTC)
-- ============================================================================

ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "ui_preferences" TEXT NULL DEFAULT NULL;
