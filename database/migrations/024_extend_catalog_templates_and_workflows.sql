-- ============================================================================
-- Migration: 024_extend_catalog_templates_and_workflows.sql
-- Feature: 015 - Dynamische Vorlagenlogik, CMDB-Integration & Genehmigungsworkflows
-- ============================================================================

-- Ergänzt die Tabelle `service_catalog_items` um die JSON-Spalte `workflow_definition`
-- zur Speicherung mehrstufiger Genehmigungsketten, Bedingungen und Dataowner-Mappings.

ALTER TABLE `service_catalog_items`
    ADD COLUMN IF NOT EXISTS `workflow_definition` JSON NULL DEFAULT NULL AFTER `is_csat_enabled`;
