-- ============================================================================
-- Migration: 049_create_dynamic_dual_control_and_privileged_roles.sql (SQL Server)
-- Feature: F-042 - Dynamische 4-Augen-Prinzip-Verwaltung (4AP) für Berechtigungen und privilegierte Rollen
-- ============================================================================

-- 1. Spalte requires_dual_control in Tabelle permissions ergänzen
IF NOT EXISTS (
    SELECT 1 FROM sys.columns 
    WHERE object_id = OBJECT_ID('permissions') AND name = 'requires_dual_control'
)
BEGIN
    ALTER TABLE [permissions] ADD [requires_dual_control] TINYINT NOT NULL DEFAULT 0;
END;

UPDATE [permissions] SET [requires_dual_control] = 1 WHERE [slug] = 'audit.view_ip';

-- 2. Tabelle permission_grant_requests für privilegierte Rollenzuweisungen erweitern
IF NOT EXISTS (
    SELECT 1 FROM sys.columns 
    WHERE object_id = OBJECT_ID('permission_grant_requests') AND name = 'grant_type'
)
BEGIN
    ALTER TABLE [permission_grant_requests] ADD [grant_type] NVARCHAR(30) NOT NULL DEFAULT 'permission';
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.columns 
    WHERE object_id = OBJECT_ID('permission_grant_requests') AND name = 'target_user_id'
)
BEGIN
    ALTER TABLE [permission_grant_requests] ADD [target_user_id] INT NULL;
    ALTER TABLE [permission_grant_requests] ADD CONSTRAINT [fk_pgr_target_user] FOREIGN KEY ([target_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;
END;

ALTER TABLE [permission_grant_requests] ALTER COLUMN [permission_slug] NVARCHAR(100) NULL;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes 
    WHERE object_id = OBJECT_ID('permission_grant_requests') AND name = 'idx_pgr_type_status'
)
BEGIN
    CREATE INDEX [idx_pgr_type_status] ON [permission_grant_requests] ([grant_type], [status]);
END;

