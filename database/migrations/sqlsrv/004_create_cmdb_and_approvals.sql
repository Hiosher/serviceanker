-- ============================================================================
-- Migration: 004_create_cmdb_and_approvals.sql
-- Beschreibung: Meilenstein 4 – CMDB, CI-Abhängigkeiten, Ticket-Asset-Verknüpfung,
--               mehrstufige Approvals, Problem Management (KEDB) & Knowledge Base
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: configuration_items (CMDB Basis-Assets)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[configuration_items]', N'U') IS NULL
CREATE TABLE [configuration_items] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ci_number] NVARCHAR(32) NOT NULL UNIQUE ,
    [name] NVARCHAR(255) NOT NULL ,
    [type] NVARCHAR(40) NOT NULL ,
    [status] NVARCHAR(40) NOT NULL DEFAULT 'operational' ,
    [owner_id] INT NULL ,
    [location] NVARCHAR(150) NULL ,
    [ip_address] NVARCHAR(45) NULL ,
    [attributes] NVARCHAR(MAX) NULL ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_ci_type] ([type]),
    INDEX [idx_ci_status] ([status]),
    INDEX [idx_ci_owner] ([owner_id]),
    CONSTRAINT [fk_ci_owner] FOREIGN KEY ([owner_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ci_relationships (Topologie & Abhängigkeiten zwischen CIs)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ci_relationships]', N'U') IS NULL
CREATE TABLE [ci_relationships] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [parent_ci_id] INT NOT NULL ,
    [child_ci_id] INT NOT NULL ,
    [relation_type] NVARCHAR(40) NOT NULL ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY [uq_ci_relationship] ([parent_ci_id], [child_ci_id], [relation_type]),
    INDEX [idx_rel_parent] ([parent_ci_id]),
    INDEX [idx_rel_child] ([child_ci_id]),
    CONSTRAINT [fk_rel_parent] FOREIGN KEY ([parent_ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_rel_child] FOREIGN KEY ([child_ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: ticket_asset_links (Verknüpfung Ticket <-> CI für Root Cause Analysis)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_asset_links]', N'U') IS NULL
CREATE TABLE [ticket_asset_links] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [ci_id] INT NOT NULL,
    [impact_type] NVARCHAR(40) NOT NULL DEFAULT 'affected' ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY [uq_ticket_ci] ([ticket_id], [ci_id]),
    INDEX [idx_link_ticket] ([ticket_id]),
    INDEX [idx_link_ci] ([ci_id]),
    CONSTRAINT [fk_tal_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_tal_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_approvals (Mehrstufige Genehmigungsworkflows für Requests & Changes)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_approvals]', N'U') IS NULL
CREATE TABLE [ticket_approvals] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [step_number] TINYINT UNSIGNED NOT NULL DEFAULT 1 ,
    [approver_id] INT NULL ,
    [role_slug] NVARCHAR(50) NOT NULL DEFAULT 'approver' ,
    [status] NVARCHAR(30) NOT NULL DEFAULT 'pending' ,
    [comment] NVARCHAR(MAX) NULL ,
    [decided_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_appr_ticket] ([ticket_id]),
    INDEX [idx_appr_status] ([status]),
    INDEX [idx_appr_step] ([step_number]),
    CONSTRAINT [fk_appr_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_appr_user] FOREIGN KEY ([approver_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: known_errors (Problem Management: KEDB - Known Error Database)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[known_errors]', N'U') IS NULL
CREATE TABLE [known_errors] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [kedb_number] NVARCHAR(32) NOT NULL UNIQUE ,
    [problem_ticket_id] INT NULL ,
    [title] NVARCHAR(255) NOT NULL,
    [root_cause] NVARCHAR(MAX) NOT NULL ,
    [workaround] NVARCHAR(MAX) NOT NULL ,
    [status] NVARCHAR(40) NOT NULL DEFAULT 'workaround_available' ,
    [created_by] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_kedb_problem] ([problem_ticket_id]),
    INDEX [idx_kedb_status] ([status]),
    CONSTRAINT [fk_kedb_problem] FOREIGN KEY ([problem_ticket_id]) REFERENCES [tickets] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_kedb_author] FOREIGN KEY ([created_by]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: kb_articles (Wissensdatenbank für Self-Service & Ticket Deflection)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[kb_articles]', N'U') IS NULL
CREATE TABLE [kb_articles] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [title] NVARCHAR(255) NOT NULL,
    [slug] NVARCHAR(255) NOT NULL UNIQUE,
    [category] NVARCHAR(100) NOT NULL,
    [content] NVARCHAR(MAX) NOT NULL ,
    [solution] NVARCHAR(MAX) NULL ,
    [is_public] TINYINT(1) NOT NULL DEFAULT 1 ,
    [author_id] INT NOT NULL,
    [view_count] INT NOT NULL DEFAULT 0,
    [helpful_count] INT NOT NULL DEFAULT 0,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_kb_category] ([category]),
    INDEX [idx_kb_public] ([is_public]),
    FULLTEXT INDEX [idx_kb_search] ([title], [content]),
    CONSTRAINT [fk_kb_author] FOREIGN KEY ([author_id]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

