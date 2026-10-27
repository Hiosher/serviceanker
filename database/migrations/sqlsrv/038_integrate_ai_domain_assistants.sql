-- ============================================================================
-- Migration: 038_integrate_ai_domain_assistants.sql (SQL Server)
-- Feature: F-028 - Einbindung der aufgabenspezifischen KI-Module in die ITSM-Fachbereiche
-- ============================================================================

-- 1. Governance auf Service-Center-Ebene (Leitplanke 6)
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[service_centers]') AND name = 'ai_enabled')
BEGIN
    ALTER TABLE [service_centers] ADD [ai_enabled] BIT NOT NULL DEFAULT 1;
END;

-- 2. Caching für Ticket-Zusammenfassungen (Leitplanke 3 & Performance)
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'ai_summary')
BEGIN
    ALTER TABLE [tickets] ADD [ai_summary] NVARCHAR(MAX) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'ai_summary_generated_at')
BEGIN
    ALTER TABLE [tickets] ADD [ai_summary_generated_at] DATETIME2 NULL;
END;
