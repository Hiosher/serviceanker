-- ============================================================================
-- Migration: 057_add_governance_form_schema_to_blueprints.sql
-- Feature: F-046 - Formular-Baukasten für Schritt 2 (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_blueprints', 'governance_form_schema_json') IS NULL
    ALTER TABLE app_procurement_blueprints ADD governance_form_schema_json NVARCHAR(MAX) NULL;
