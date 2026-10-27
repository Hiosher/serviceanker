-- ============================================================================
-- Migration: 038_integrate_ai_domain_assistants.sql (PostgreSQL)
-- Feature: F-028 - Einbindung der aufgabenspezifischen KI-Module in die ITSM-Fachbereiche
-- ============================================================================

-- 1. Governance auf Service-Center-Ebene (Leitplanke 6)
ALTER TABLE "service_centers" ADD COLUMN IF NOT EXISTS "ai_enabled" SMALLINT NOT NULL DEFAULT 1;

-- 2. Caching für Ticket-Zusammenfassungen (Leitplanke 3 & Performance)
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "ai_summary" TEXT NULL;
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "ai_summary_generated_at" TIMESTAMP NULL;
