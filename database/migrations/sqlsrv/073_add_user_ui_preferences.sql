-- ============================================================================
-- Migration 073: Persönliche UI-Präferenzen pro Benutzerkonto (F-076)
-- Ziel-DBMS: Microsoft SQL Server 2017+ (UTC, ohne Multiple-Cascade-Paths / Msg 1785)
-- ============================================================================

IF COL_LENGTH('users', 'ui_preferences') IS NULL
    ALTER TABLE users ADD ui_preferences NVARCHAR(MAX) NULL DEFAULT NULL;
