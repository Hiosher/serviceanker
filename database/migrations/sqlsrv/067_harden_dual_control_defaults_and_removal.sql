-- ============================================================================
-- Migration: 067_harden_dual_control_defaults_and_removal.sql (SQL Server)
-- Feature: F-070 - Härtung des 4-Augen-Prinzips (Admin-Standardrechte & 4AP-Aufhebung)
-- ============================================================================

-- 1. Kritische Administrationsrechte standardmäßig mit 4AP vorbelegen
UPDATE [permissions]
SET [requires_dual_control] = 1
WHERE [slug] IN ('user.manage', 'role.manage', 'system.settings');

-- 2. role_id in permission_grant_requests für globale 4AP-Aufhebungsanträge nullable machen
IF EXISTS (
    SELECT 1 FROM sys.columns
    WHERE object_id = OBJECT_ID('permission_grant_requests')
      AND name = 'role_id'
      AND is_nullable = 0
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM sys.indexes
        WHERE object_id = OBJECT_ID('permission_grant_requests')
          AND name = 'idx_pgr_perm_role'
    )
    BEGIN
        DROP INDEX [idx_pgr_perm_role] ON [permission_grant_requests];
    END;

    ALTER TABLE [permission_grant_requests] ALTER COLUMN [role_id] INT NULL;

    CREATE INDEX [idx_pgr_perm_role] ON [permission_grant_requests] ([permission_slug], [role_id]);
END;
