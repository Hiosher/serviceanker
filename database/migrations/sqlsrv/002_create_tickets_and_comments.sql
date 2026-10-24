-- ============================================================================
-- Migration: 002_create_tickets_and_comments.sql
-- Beschreibung: Ticketing-Kern, dynamischer Service-Katalog, Kommentare,
--               Dateianhänge & Agent Collision Detection (Meilenstein 2)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_catalog_items (Vorlagen für Service Requests inkl. NVARCHAR(MAX)-Schema)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_catalog_items]', N'U') IS NULL
CREATE TABLE [service_catalog_items] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(100) NOT NULL UNIQUE ,
    [name] NVARCHAR(150) NOT NULL ,
    [category] NVARCHAR(100) NOT NULL ,
    [description] NVARCHAR(MAX) NOT NULL ,
    [form_schema] NVARCHAR(MAX) NOT NULL ,
    [default_impact] NVARCHAR(20) NOT NULL DEFAULT 'low',
    [default_urgency] NVARCHAR(20) NOT NULL DEFAULT 'medium',
    [default_priority] NVARCHAR(30) NOT NULL DEFAULT 'p3_medium',
    [requires_approval] TINYINT(1) NOT NULL DEFAULT 0 ,
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_catalog_category] ([category]),
    INDEX [idx_catalog_active] ([is_active])
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: tickets (Strikte Trennung Incident vs. Service Request, Optimistic Locking)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[tickets]', N'U') IS NULL
CREATE TABLE [tickets] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_number] NVARCHAR(32) NOT NULL UNIQUE ,
    [type] NVARCHAR(30) NOT NULL ,
    [catalog_item_id] INT NULL ,
    [requester_id] INT NOT NULL ,
    [assigned_agent_id] INT NULL ,
    [master_ticket_id] INT NULL ,
    [title] NVARCHAR(255) NOT NULL,
    [description] NVARCHAR(MAX) NOT NULL,
    [category] NVARCHAR(100) NOT NULL,
    [status] NVARCHAR(40) NOT NULL DEFAULT 'new' ,
    [impact] NVARCHAR(20) NOT NULL DEFAULT 'medium' ,
    [urgency] NVARCHAR(20) NOT NULL DEFAULT 'medium' ,
    [priority] NVARCHAR(30) NOT NULL DEFAULT 'p3_medium' ,
    [custom_fields] NVARCHAR(MAX) NULL ,
    [resolution_summary] NVARCHAR(MAX) NULL ,
    [version] INT NOT NULL DEFAULT 1 ,
    [resolved_at] DATETIME2 NULL DEFAULT NULL,
    [closed_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_tickets_type_status] ([type], [status]),
    INDEX [idx_tickets_priority] ([priority]),
    INDEX [idx_tickets_requester] ([requester_id]),
    INDEX [idx_tickets_agent] ([assigned_agent_id]),
    INDEX [idx_tickets_created] ([created_at]),
    FULLTEXT INDEX [ft_tickets_search] ([title], [description]),
    CONSTRAINT [fk_tickets_catalog] FOREIGN KEY ([catalog_item_id]) REFERENCES [service_catalog_items] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT [fk_tickets_requester] FOREIGN KEY ([requester_id]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT [fk_tickets_agent] FOREIGN KEY ([assigned_agent_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_tickets_master] FOREIGN KEY ([master_ticket_id]) REFERENCES [tickets] ([id]) ON DELETE SET NULL ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: ticket_comments (Öffentliche Kundenkommunikation vs. interne Agenten-Notizen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_comments]', N'U') IS NULL
CREATE TABLE [ticket_comments] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [author_id] INT NOT NULL,
    [body] NVARCHAR(MAX) NOT NULL,
    [is_internal] TINYINT(1) NOT NULL DEFAULT 0 ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_comments_ticket] ([ticket_id], [is_internal], [created_at]),
    INDEX [idx_comments_author] ([author_id]),
    CONSTRAINT [fk_comments_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_comments_author] FOREIGN KEY ([author_id]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_attachments (Sicheres Dateianhang-Management außerhalb von public/)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_attachments]', N'U') IS NULL
CREATE TABLE [ticket_attachments] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [comment_id] INT NULL,
    [uploaded_by_user_id] INT NOT NULL,
    [original_filename] NVARCHAR(255) NOT NULL ,
    [stored_uuid_filename] NVARCHAR(100) NOT NULL UNIQUE ,
    [mime_type] NVARCHAR(120) NOT NULL ,
    [size_bytes] INT NOT NULL,
    [sha256_hash] CHAR(64) NOT NULL ,
    [is_internal] TINYINT(1) NOT NULL DEFAULT 0 ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_attachments_ticket] ([ticket_id], [is_internal]),
    INDEX [idx_attachments_comment] ([comment_id]),
    CONSTRAINT [fk_attachments_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_attachments_comment] FOREIGN KEY ([comment_id]) REFERENCES [ticket_comments] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_attachments_uploader] FOREIGN KEY ([uploaded_by_user_id]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: ticket_locks (Agent Collision Detection via Fetch-Heartbeat)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_locks]', N'U') IS NULL
CREATE TABLE [ticket_locks] (
    [ticket_id] INT NOT NULL,
    [user_id] INT NOT NULL,
    [mode] NVARCHAR(20) NOT NULL DEFAULT 'viewing' ,
    [last_heartbeat_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ([ticket_id], [user_id]),
    INDEX [idx_locks_heartbeat] ([ticket_id], [last_heartbeat_at]),
    CONSTRAINT [fk_locks_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_locks_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
) ;

