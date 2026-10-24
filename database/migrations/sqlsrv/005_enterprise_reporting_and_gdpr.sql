-- ============================================================================
-- Migration: 005_enterprise_reporting_and_gdpr.sql
-- Beschreibung: Meilenstein 5 – Enterprise Reporting, Revisor-Prüfpfad & DSGVO
-- Enthält: Protokolltabelle für automatisierte DSGVO-Pseudonymisierungsläufe
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: gdpr_cleanup_logs (Protokollierung nächtlicher DSGVO-Bereinigungen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[gdpr_cleanup_logs]', N'U') IS NULL
CREATE TABLE [gdpr_cleanup_logs] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [executed_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    [retention_days] INT NOT NULL DEFAULT 365 ,
    [users_anonymized] INT NOT NULL DEFAULT 0 ,
    [tickets_scrubbed] INT NOT NULL DEFAULT 0 ,
    [comments_scrubbed] INT NOT NULL DEFAULT 0 ,
    [attachments_deleted] INT NOT NULL DEFAULT 0 ,
    [status] NVARCHAR(30) NOT NULL DEFAULT 'completed' ,
    [details] NVARCHAR(MAX) NULL ,
    INDEX [idx_gdpr_exec] ([executed_at]),
    INDEX [idx_gdpr_status] ([status])
) ;

