-- ============================================================================
-- Migration: 057_add_governance_form_schema_to_blueprints.sql
-- Feature: F-046 - Formular-Baukasten für Schritt 2 (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_blueprints"
    ADD COLUMN IF NOT EXISTS "governance_form_schema_json" TEXT NULL;
