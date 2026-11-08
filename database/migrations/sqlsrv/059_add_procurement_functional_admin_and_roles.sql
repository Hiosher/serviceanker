-- ============================================================================
-- Migration: 059_add_procurement_functional_admin_and_roles.sql (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_requests', 'functional_admin_user_id') IS NULL
    ALTER TABLE app_procurement_requests ADD functional_admin_user_id INT NULL;

IF COL_LENGTH('app_procurement_requests', 'functional_admin_type') IS NULL
    ALTER TABLE app_procurement_requests ADD functional_admin_type NVARCHAR(32) NOT NULL DEFAULT 'role';

IF COL_LENGTH('app_procurement_requests', 'functional_admin_value') IS NULL
    ALTER TABLE app_procurement_requests ADD functional_admin_value NVARCHAR(150) NOT NULL DEFAULT '';
