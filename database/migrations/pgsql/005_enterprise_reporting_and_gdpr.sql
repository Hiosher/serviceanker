-- ============================================================================
-- Migration: 005_enterprise_reporting_and_gdpr.sql
-- Beschreibung: Meilenstein 5 – Enterprise Reporting, Revisor-Prüfpfad & DSGVO
-- Enthält: Protokolltabelle für automatisierte DSGVO-Pseudonymisierungsläufe
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: gdpr_cleanup_logs (Protokollierung nächtlicher DSGVO-Bereinigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "gdpr_cleanup_logs" (
    "id" SERIAL PRIMARY KEY,
    "executed_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    "retention_days" INTEGER NOT NULL DEFAULT 365 ,
    "users_anonymized" INTEGER NOT NULL DEFAULT 0 ,
    "tickets_scrubbed" INTEGER NOT NULL DEFAULT 0 ,
    "comments_scrubbed" INTEGER NOT NULL DEFAULT 0 ,
    "attachments_deleted" INTEGER NOT NULL DEFAULT 0 ,
    "status" VARCHAR(30) NOT NULL DEFAULT 'completed' ,
    "details" TEXT NULL
);
CREATE INDEX IF NOT EXISTS "idx_gdpr_exec" ON "gdpr_cleanup_logs" ("executed_at");
CREATE INDEX IF NOT EXISTS "idx_gdpr_status" ON "gdpr_cleanup_logs" ("status");

