-- ============================================================================
-- Migration: 056_add_target_ci_type_to_procurement.sql
-- Feature: F-046 - CMDB-Gerätetyp Zuordnung für Blueprints und Anträge (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_blueprints"
    ADD COLUMN IF NOT EXISTS "default_ci_type" VARCHAR(50) NOT NULL DEFAULT 'software';

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "target_ci_type" VARCHAR(50) NOT NULL DEFAULT 'software';

UPDATE "app_procurement_blueprints"
SET "default_ci_type" = 'cloud_service'
WHERE "slug" LIKE '%saas%' OR "slug" LIKE '%cloud%';

UPDATE "app_procurement_requests"
SET "target_ci_type" = 'cloud_service'
WHERE "deployment_model" = 'saas';
