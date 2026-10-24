-- ============================================================================
-- Migration: 020_sla_matrix_and_rules_enhancements.sql
-- Beschreibung: System-Settings Sicherstellung für konfigurierbare Prioritätsmatrix
-- ============================================================================

IF OBJECT_ID(N'[system_settings]', N'U') IS NULL
CREATE TABLE [system_settings] (
    [setting_key] NVARCHAR(100) NOT NULL PRIMARY KEY,
    [setting_value] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP 
) ;
