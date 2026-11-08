-- ============================================================================
-- Migration: 055_add_procurement_ownership_and_triage_support.sql
-- Feature: F-046 - Rollen- und Stellen-Zuständigkeiten sowie Triage-Phase (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_requests', 'business_owner_type') IS NULL
    ALTER TABLE app_procurement_requests ADD business_owner_type NVARCHAR(32) NOT NULL DEFAULT 'role';

IF COL_LENGTH('app_procurement_requests', 'business_owner_value') IS NULL
    ALTER TABLE app_procurement_requests ADD business_owner_value NVARCHAR(150) NOT NULL DEFAULT '';

IF COL_LENGTH('app_procurement_requests', 'technical_owner_type') IS NULL
    ALTER TABLE app_procurement_requests ADD technical_owner_type NVARCHAR(32) NOT NULL DEFAULT 'role';

IF COL_LENGTH('app_procurement_requests', 'technical_owner_value') IS NULL
    ALTER TABLE app_procurement_requests ADD technical_owner_value NVARCHAR(150) NOT NULL DEFAULT '';
