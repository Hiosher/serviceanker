-- ============================================================================
-- Migration: 029_create_audit_view_ip_permission_and_dual_control.sql (SQL Server)
-- Feature: Separates Recht für IP-Sichtbarkeit & technisches Vier-Augen-Prinzip
-- ============================================================================

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'audit.view_ip')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description])
    VALUES ('audit.view_ip', 'audit', 'Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip)');
END

IF OBJECT_ID(N'permission_grant_requests', N'U') IS NULL
BEGIN
    CREATE TABLE [permission_grant_requests] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [permission_slug] NVARCHAR(100) NOT NULL,
        [role_id] INT NOT NULL,
        [requested_by_user_id] INT NOT NULL,
        [status] NVARCHAR(30) NOT NULL DEFAULT 'pending',
        [reason] NVARCHAR(MAX) NULL,
        [reviewed_by_user_id] INT NULL,
        [reviewed_at] DATETIME2 NULL DEFAULT NULL,
        [review_comment] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_pgr_status] ([status]),
        INDEX [idx_pgr_perm_role] ([permission_slug], [role_id]),
        INDEX [idx_pgr_requester] ([requested_by_user_id]),
        CONSTRAINT [fk_pgr_role] FOREIGN KEY ([role_id]) REFERENCES [roles] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT [fk_pgr_requester] FOREIGN KEY ([requested_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_pgr_reviewer] FOREIGN KEY ([reviewed_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL
    );
END
