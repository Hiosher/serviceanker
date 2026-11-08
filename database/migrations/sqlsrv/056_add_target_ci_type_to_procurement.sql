-- ============================================================================
-- Migration: 056_add_target_ci_type_to_procurement.sql
-- Feature: F-046 - CMDB-Gerätetyp Zuordnung für Blueprints und Anträge (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_blueprints', 'default_ci_type') IS NULL
    ALTER TABLE app_procurement_blueprints ADD default_ci_type NVARCHAR(50) NOT NULL DEFAULT 'software';

IF COL_LENGTH('app_procurement_requests', 'target_ci_type') IS NULL
    ALTER TABLE app_procurement_requests ADD target_ci_type NVARCHAR(50) NOT NULL DEFAULT 'software';

UPDATE app_procurement_blueprints
SET default_ci_type = 'cloud_service'
WHERE slug LIKE '%saas%' OR slug LIKE '%cloud%';

UPDATE app_procurement_requests
SET target_ci_type = 'cloud_service'
WHERE deployment_model = 'saas';
