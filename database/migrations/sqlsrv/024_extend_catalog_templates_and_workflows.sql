-- ============================================================================
-- Migration: 024_extend_catalog_templates_and_workflows.sql
-- Feature: 015 - Dynamische Vorlagenlogik, CMDB-Integration & Genehmigungsworkflows
-- ============================================================================

-- Ergänzt die Tabelle [service_catalog_items] um die NVARCHAR(MAX)-Spalte [workflow_definition]
-- zur Speicherung mehrstufiger Genehmigungsketten, Bedingungen und Dataowner-Mappings.

IF COL_LENGTH('service_catalog_items', 'workflow_definition') IS NULL
    ALTER TABLE [service_catalog_items] ADD [workflow_definition] NVARCHAR(MAX) NULL DEFAULT NULL;
