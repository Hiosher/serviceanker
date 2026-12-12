-- ============================================================================
-- Migration: 074_add_ticket_collaboration_and_adhoc_approvals.sql (SQL Server)
-- Feature: F-077 - Ticket-Kollaboration (Hinzuziehen & Zuarbeiten) und Ad-hoc-Genehmigungen
-- Hinweis: Sekundäre Benutzer-/Stammdaten-FKs nutzen ON DELETE NO ACTION zur
--          Vermeidung von SQL Server Msg 1785 (Multiple Cascade Paths).
-- ============================================================================

-- 1. Neue Tabelle: ticket_collaborations
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ticket_collaborations')
BEGIN
    CREATE TABLE [ticket_collaborations] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ticket_id] INT NOT NULL,
        [target_type] NVARCHAR(30) NOT NULL,
        [target_user_id] INT NULL,
        [target_custom_group_id] INT NULL,
        [target_ldap_group_name] NVARCHAR(150) NULL,
        [target_position_id] INT NULL,
        [target_service_center_id] INT NULL,
        [request_note] NVARCHAR(MAX) NOT NULL,
        [status] NVARCHAR(20) NOT NULL DEFAULT 'open',
        [requested_by_user_id] INT NOT NULL,
        [completed_by_user_id] INT NULL,
        [completion_note] NVARCHAR(MAX) NULL,
        [completed_at] DATETIME2 NULL DEFAULT NULL,
        [removed_by_user_id] INT NULL,
        [removal_reason] NVARCHAR(MAX) NULL,
        [removed_at] DATETIME2 NULL DEFAULT NULL,
        [confidential_acknowledged] TINYINT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_tcollab_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_target_user] FOREIGN KEY ([target_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_target_group] FOREIGN KEY ([target_custom_group_id]) REFERENCES [custom_groups] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_target_pos] FOREIGN KEY ([target_position_id]) REFERENCES [org_positions] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_target_sc] FOREIGN KEY ([target_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_req_by] FOREIGN KEY ([requested_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_comp_by] FOREIGN KEY ([completed_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION,
        CONSTRAINT [fk_tcollab_rem_by] FOREIGN KEY ([removed_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tcollab_ticket_status' AND object_id = OBJECT_ID('ticket_collaborations'))
BEGIN
    CREATE INDEX [idx_tcollab_ticket_status] ON [ticket_collaborations] ([ticket_id], [status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tcollab_target_user' AND object_id = OBJECT_ID('ticket_collaborations'))
BEGIN
    CREATE INDEX [idx_tcollab_target_user] ON [ticket_collaborations] ([target_user_id], [status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tcollab_target_group' AND object_id = OBJECT_ID('ticket_collaborations'))
BEGIN
    CREATE INDEX [idx_tcollab_target_group] ON [ticket_collaborations] ([target_custom_group_id], [status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tcollab_target_pos' AND object_id = OBJECT_ID('ticket_collaborations'))
BEGIN
    CREATE INDEX [idx_tcollab_target_pos] ON [ticket_collaborations] ([target_position_id], [status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tcollab_target_sc' AND object_id = OBJECT_ID('ticket_collaborations'))
BEGIN
    CREATE INDEX [idx_tcollab_target_sc] ON [ticket_collaborations] ([target_service_center_id], [status]);
END;

-- 2. Erweiterung: ticket_approvals
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'is_adhoc')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [is_adhoc] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'title')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [title] NVARCHAR(200) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'request_reason')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [request_reason] NVARCHAR(MAX) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'requested_by_user_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [requested_by_user_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'required_approvals_count')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [required_approvals_count] SMALLINT NOT NULL DEFAULT 1;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'cancelled_by_user_id')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [cancelled_by_user_id] INT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'cancellation_reason')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [cancellation_reason] NVARCHAR(MAX) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'cancelled_at')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [cancelled_at] DATETIME2 NULL DEFAULT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'confidential_acknowledged')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [confidential_acknowledged] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_appr_requested_by' AND object_id = OBJECT_ID('ticket_approvals'))
BEGIN
    CREATE INDEX [idx_appr_requested_by] ON [ticket_approvals] ([requested_by_user_id]);
END;

-- 3. Neue Tabelle: ticket_approval_votes
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ticket_approval_votes')
BEGIN
    CREATE TABLE [ticket_approval_votes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [approval_id] INT NOT NULL,
        [voter_user_id] INT NOT NULL,
        [decision] NVARCHAR(20) NOT NULL,
        [comment] NVARCHAR(MAX) NULL,
        [is_deputy_decision] TINYINT NOT NULL DEFAULT 0,
        [deputy_type] NVARCHAR(50) NULL,
        [decided_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uq_ticket_approval_vote_user] UNIQUE ([approval_id], [voter_user_id]),
        CONSTRAINT [fk_tav_approval] FOREIGN KEY ([approval_id]) REFERENCES [ticket_approvals] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
        CONSTRAINT [fk_tav_voter] FOREIGN KEY ([voter_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tav_approval' AND object_id = OBJECT_ID('ticket_approval_votes'))
BEGIN
    CREATE INDEX [idx_tav_approval] ON [ticket_approval_votes] ([approval_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tav_voter' AND object_id = OBJECT_ID('ticket_approval_votes'))
BEGIN
    CREATE INDEX [idx_tav_voter] ON [ticket_approval_votes] ([voter_user_id]);
END;

-- 4. Neue RBAC-Berechtigungen & Standard-Rollenzuordnungen
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ticket.collaborate')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('ticket.collaborate', 'ticket', 'Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu Tickets hinzuziehen');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ticket.approval.request')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('ticket.approval.request', 'ticket', 'Ad-hoc-Genehmigungen in der Ticket-Bearbeitung einholen und stornieren');
END;

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] IN ('ticket.collaborate', 'ticket.approval.request')
  AND r.[slug] IN ('admin', 'teamlead', 'agent')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
