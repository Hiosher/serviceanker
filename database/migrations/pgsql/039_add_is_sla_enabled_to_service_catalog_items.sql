-- ============================================================================
-- Migration: 039_add_is_sla_enabled_to_service_catalog_items.sql (PostgreSQL)
-- Feature: F-029 - Optionale Deaktivierung von Fristen (SLA) auf Vorlagen-Ebene
-- ============================================================================

-- 1. Spalte is_sla_enabled in service_catalog_items ergänzen
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "is_sla_enabled" SMALLINT NOT NULL DEFAULT 1;

-- 2. Spalte is_sla_exempt in tickets ergänzen
ALTER TABLE "tickets" ADD COLUMN IF NOT EXISTS "is_sla_exempt" SMALLINT NOT NULL DEFAULT 0;

-- 3. Index für SLA-Monitor & Abfragen
CREATE INDEX IF NOT EXISTS "idx_tickets_sla_exempt" ON "tickets" ("is_sla_exempt", "status");
