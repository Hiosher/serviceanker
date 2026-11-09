-- ============================================================================
-- Migration: 062_add_replaces_procurement_id.sql
-- Feature: F-049 - Anwendungsbeschaffung Neuantrag aus abgelehntem Vorgang (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_requests', 'replaces_procurement_id') IS NULL
BEGIN
    ALTER TABLE app_procurement_requests ADD replaces_procurement_id INT NULL;
    ALTER TABLE app_procurement_requests ADD CONSTRAINT fk_proc_replaces_procurement_id FOREIGN KEY (replaces_procurement_id) REFERENCES app_procurement_requests(id) ON DELETE NO ACTION;
END;
