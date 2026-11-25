-- ============================================================================
-- Migration: 034_add_subtask_templates_to_service_catalog_items.sql
-- Feature: 015 / Hybrid-Routing - Vorlagen-Teilaufgaben & Standard-Routing
-- ============================================================================

-- Ergänzt die Tabelle [service_catalog_items] um die NVARCHAR(MAX)-Spalte [subtask_templates]
-- zur Speicherung vordefinierter Sub-Tasks, die bei Ticketerstellung automatisch erzeugt werden.

IF COL_LENGTH('service_catalog_items', 'subtask_templates') IS NULL
    ALTER TABLE [service_catalog_items] ADD [subtask_templates] NVARCHAR(MAX) NULL DEFAULT NULL;
