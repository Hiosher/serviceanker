-- ============================================================================
-- Migration: 097_add_users_last_totp_time_step.sql (MS SQL Server 2017+)
-- Sicherheitshärtung (SEC-05): Atomarer TOTP-Anti-Replay-Schutz auf DB-Ebene
-- ============================================================================

IF COL_LENGTH('users', 'last_totp_time_step') IS NULL
BEGIN
    ALTER TABLE [users]
        ADD [last_totp_time_step] BIGINT NULL DEFAULT NULL;
END;
