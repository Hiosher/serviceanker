-- ============================================================================
-- Migration: 034_add_subtask_templates_to_service_catalog_items.sql
-- Feature: 015 / Hybrid-Routing - Vorlagen-Teilaufgaben & Standard-Routing
-- ============================================================================

-- Ergänzt die Tabelle [service_catalog_items] um die NVARCHAR(MAX)-Spalte [subtask_templates]
-- zur Speicherung vordefinierter Sub-Tasks, die bei Ticketerstellung automatisch erzeugt werden.

SET @col_sci_subtasks_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'subtask_templates'
);
SET @sql_col_sci_subtasks = IF(
    @col_sci_subtasks_exists = 0,
    'ALTER TABLE [service_catalog_items] ADD COLUMN [subtask_templates] NVARCHAR(MAX) NULL DEFAULT NULL AFTER [workflow_definition]',
    'SELECT 1'
);
PREPARE stmt_col_sci_subtasks FROM @sql_col_sci_subtasks;
EXECUTE stmt_col_sci_subtasks;
DEALLOCATE PREPARE stmt_col_sci_subtasks;
