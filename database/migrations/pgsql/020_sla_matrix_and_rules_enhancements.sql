-- ============================================================================
-- Migration: 020_sla_matrix_and_rules_enhancements.sql
-- Beschreibung: System-Settings Sicherstellung für konfigurierbare Prioritätsmatrix
-- ============================================================================

CREATE TABLE IF NOT EXISTS "system_settings" (
    "setting_key" VARCHAR(100) NOT NULL PRIMARY KEY,
    "setting_value" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
