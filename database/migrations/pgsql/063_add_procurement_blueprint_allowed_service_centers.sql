-- ============================================================================
-- Migration: 063_add_procurement_blueprint_allowed_service_centers.sql
-- Feature: F-050 - Blueprint Service-Center-Einschränkung & Pflichtfeld-Kopplung (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_blueprints"
    ADD COLUMN IF NOT EXISTS "allowed_service_center_ids_json" TEXT NULL;
