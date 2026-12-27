-- ============================================================================
-- Migration: 022_create_password_resets.sql
-- Feature: Benutzer-Kennwortreset per E-Mail & Self-Service
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: password_resets (Sichere Einmal-Tokens für Kennwort-Reset)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[password_resets]', N'U') IS NULL
CREATE TABLE [password_resets] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NOT NULL,
    [token_hash] NVARCHAR(64) NOT NULL ,
    [expires_at] DATETIME2 NOT NULL,
    [used_at] DATETIME2 NULL DEFAULT NULL,
    [created_by_user_id] INT NULL ,
    [ip_address] NVARCHAR(45) NULL,
    [user_agent] NVARCHAR(255) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_password_resets_token] ([token_hash]),
    INDEX [idx_password_resets_user] ([user_id]),
    INDEX [idx_password_resets_expires] ([expires_at], [used_at]),
    CONSTRAINT [fk_password_resets_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_password_resets_creator] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
) ;

