-- ============================================================================
-- Migration: 063_add_procurement_blueprint_allowed_service_centers.sql
-- Feature: F-050 - Blueprint Service-Center-Einschränkung & Pflichtfeld-Kopplung (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_blueprints', 'allowed_service_center_ids_json') IS NULL
    ALTER TABLE app_procurement_blueprints ADD allowed_service_center_ids_json NVARCHAR(MAX) NULL;
