-- ============================================================================
-- Migration: 024_extend_catalog_templates_and_workflows.sql
-- Feature: 015 - Dynamische Vorlagenlogik, CMDB-Integration & Genehmigungsworkflows
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Ergänzt die Tabelle `service_catalog_items` um die JSON-Spalte `workflow_definition`
-- zur Speicherung mehrstufiger Genehmigungsketten, Bedingungen und Dataowner-Mappings.

SET @col_sci_wf_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'workflow_definition'
);
SET @sql_col_sci_wf = IF(
    @col_sci_wf_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `workflow_definition` JSON NULL DEFAULT NULL AFTER `is_csat_enabled`',
    'SELECT 1'
);
PREPARE stmt_col_sci_wf FROM @sql_col_sci_wf;
EXECUTE stmt_col_sci_wf;
DEALLOCATE PREPARE stmt_col_sci_wf;

SET FOREIGN_KEY_CHECKS = 1;
