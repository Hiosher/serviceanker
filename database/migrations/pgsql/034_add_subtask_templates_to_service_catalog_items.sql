-- ============================================================================
-- Migration: 034_add_subtask_templates_to_service_catalog_items.sql
-- Feature: 015 / Hybrid-Routing - Vorlagen-Teilaufgaben & Standard-Routing
-- ============================================================================

-- Ergänzt die Tabelle "service_catalog_items" um die JSONB-Spalte "subtask_templates"
-- zur Speicherung vordefinierter Sub-Tasks, die bei Ticketerstellung automatisch erzeugt werden.

ALTER TABLE "service_catalog_items"
    ADD COLUMN IF NOT EXISTS "subtask_templates" JSONB NULL DEFAULT NULL;
