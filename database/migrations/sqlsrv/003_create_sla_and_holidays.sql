-- ============================================================================
-- Migration: 003_create_sla_and_holidays.sql
-- Beschreibung: Meilenstein 3 – ITIL-Logik & Automatisierung
-- Enthält: SLA-Profile, Geschäftszeiten, Feiertagskalender, SLA-Pause-Tracking,
--          Ticket-SLA-Felder, Regel-Routing, Sub-Tasks, SMTP-Mail-Queue & IMAP-Ingest-Log
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: sla_profiles (Geschäftszeiten, Reaktions- & Lösungszeiten je Priorität)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[sla_profiles]', N'U') IS NULL
CREATE TABLE [sla_profiles] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(60) NOT NULL UNIQUE ,
    [name] NVARCHAR(120) NOT NULL ,
    [priority] NVARCHAR(30) NOT NULL UNIQUE ,
    [response_time_minutes] INT NOT NULL ,
    [resolution_time_minutes] INT NOT NULL ,
    [warning_threshold_percent] INT NOT NULL DEFAULT 80,
    [timezone] NVARCHAR(64) NOT NULL DEFAULT 'Europe/Berlin',
    [calendar_code] NVARCHAR(30) NOT NULL DEFAULT 'DE-BUND',
    [is_24x7] BIT NOT NULL DEFAULT 0,
    [business_days] NVARCHAR(MAX) NOT NULL,
    [work_start_time] TIME NOT NULL DEFAULT '08:00:00',
    [work_end_time] TIME NOT NULL DEFAULT '17:00:00',
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_sla_priority] ([priority]),
    INDEX [idx_sla_active] ([is_active])
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: holidays (Regionale Feiertagskalender für Netto-SLA-Berechnung)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[holidays]', N'U') IS NULL
CREATE TABLE [holidays] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [calendar_code] NVARCHAR(30) NOT NULL DEFAULT 'DE-BUND',
    [holiday_date] DATE NOT NULL,
    [name] NVARCHAR(120) NOT NULL,
    [is_half_day] BIT NOT NULL DEFAULT 0,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [uq_holidays_calendar_date] UNIQUE ([calendar_code], [holiday_date]),
    INDEX [idx_holidays_date] ([holiday_date])
) ;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der Tabelle: tickets (SLA-Zuweisung, Fristen & E-Mail-Thread-ID)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('tickets', 'sla_profile_id') IS NULL
    ALTER TABLE [tickets] ADD [sla_profile_id] INT NULL;
IF COL_LENGTH('tickets', 'first_response_due_at') IS NULL
    ALTER TABLE [tickets] ADD [first_response_due_at] DATETIME2 NULL;
IF COL_LENGTH('tickets', 'first_responded_at') IS NULL
    ALTER TABLE [tickets] ADD [first_responded_at] DATETIME2 NULL;
IF COL_LENGTH('tickets', 'resolution_due_at') IS NULL
    ALTER TABLE [tickets] ADD [resolution_due_at] DATETIME2 NULL;
IF COL_LENGTH('tickets', 'sla_paused_seconds') IS NULL
    ALTER TABLE [tickets] ADD [sla_paused_seconds] INT NOT NULL DEFAULT 0;
IF COL_LENGTH('tickets', 'sla_warning_sent_at') IS NULL
    ALTER TABLE [tickets] ADD [sla_warning_sent_at] DATETIME2 NULL;
IF COL_LENGTH('tickets', 'sla_breached_at') IS NULL
    ALTER TABLE [tickets] ADD [sla_breached_at] DATETIME2 NULL;
IF COL_LENGTH('tickets', 'external_message_id') IS NULL
    ALTER TABLE [tickets] ADD [external_message_id] NVARCHAR(255) NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('tickets') AND name = 'idx_tickets_sla_due')
    CREATE INDEX [idx_tickets_sla_due] ON [tickets] ([status], [resolution_due_at]);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('tickets') AND name = 'idx_tickets_ext_msgid')
    CREATE INDEX [idx_tickets_ext_msgid] ON [tickets] ([external_message_id]);
IF OBJECT_ID(N'[fk_tickets_sla_profile]', N'F') IS NULL
    ALTER TABLE [tickets] ADD CONSTRAINT [fk_tickets_sla_profile] FOREIGN KEY ([sla_profile_id]) REFERENCES [sla_profiles] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: sla_pauses (SLA-Pause-Tracking nach dem Stop-Watch-Prinzip)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[sla_pauses]', N'U') IS NULL
CREATE TABLE [sla_pauses] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [pause_status] NVARCHAR(40) NOT NULL,
    [reason] NVARCHAR(255) NULL,
    [started_at] DATETIME2 NOT NULL,
    [ended_at] DATETIME2 NULL DEFAULT NULL,
    [net_paused_seconds] INT NOT NULL DEFAULT 0,
    [created_by_user_id] INT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_sla_pauses_ticket] ([ticket_id], [ended_at]),
    CONSTRAINT [fk_sla_pauses_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_sla_pauses_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: routing_rules (Event-gesteuerte Regel-Engine für Routing & Sub-Tasks)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[routing_rules]', N'U') IS NULL
CREATE TABLE [routing_rules] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(150) NOT NULL,
    [match_category] NVARCHAR(100) NULL,
    [match_catalog_slug] NVARCHAR(100) NULL,
    [target_agent_id] INT NULL,
    [subtask_templates] NVARCHAR(MAX) NULL,
    [priority_order] INT NOT NULL DEFAULT 10,
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_routing_active_order] ([is_active], [priority_order]),
    CONSTRAINT [fk_routing_agent] FOREIGN KEY ([target_agent_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: ticket_subtasks (Parallele Teilaufgaben aus Workflow-Automatisierung)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_subtasks]', N'U') IS NULL
CREATE TABLE [ticket_subtasks] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL,
    [title] NVARCHAR(255) NOT NULL,
    [assigned_group] NVARCHAR(100) NOT NULL,
    [is_completed] BIT NOT NULL DEFAULT 0,
    [completed_by_user_id] INT NULL,
    [completed_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_subtasks_ticket] ([ticket_id], [is_completed]),
    CONSTRAINT [fk_subtasks_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_subtasks_completed_by] FOREIGN KEY ([completed_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 7. Tabelle: mail_queue (Asynchrone SMTP-Versand-Warteschlange gemäß Regel 7)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[mail_queue]', N'U') IS NULL
CREATE TABLE [mail_queue] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NULL,
    [recipient_email] NVARCHAR(191) NOT NULL,
    [recipient_name] NVARCHAR(150) NULL,
    [subject] NVARCHAR(255) NOT NULL,
    [body_text] NVARCHAR(MAX) NOT NULL,
    [event_name] NVARCHAR(100) NOT NULL,
    [message_id_header] NVARCHAR(255) NOT NULL UNIQUE,
    [in_reply_to_header] NVARCHAR(255) NULL,
    [status] NVARCHAR(30) NOT NULL DEFAULT 'queued',
    [attempts] INT NOT NULL DEFAULT 0,
    [max_attempts] INT NOT NULL DEFAULT 3,
    [last_error] NVARCHAR(MAX) NULL,
    [scheduled_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [sent_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_mail_queue_dispatch] ([status], [scheduled_at]),
    INDEX [idx_mail_queue_ticket] ([ticket_id]),
    CONSTRAINT [fk_mail_queue_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 8. Tabelle: mail_ingest_logs (IMAP-Import-Audit, Duplikatschutz & Rate-Limiting)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[mail_ingest_logs]', N'U') IS NULL
CREATE TABLE [mail_ingest_logs] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [message_id] NVARCHAR(255) NOT NULL UNIQUE,
    [in_reply_to] NVARCHAR(255) NULL,
    [sender_email] NVARCHAR(191) NOT NULL,
    [subject] NVARCHAR(255) NOT NULL,
    [ticket_id] INT NULL,
    [action_taken] NVARCHAR(40) NOT NULL,
    [suppression_reason] NVARCHAR(255) NULL,
    [processed_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_ingest_sender_rate] ([sender_email], [processed_at]),
    INDEX [idx_ingest_ticket] ([ticket_id]),
    CONSTRAINT [fk_ingest_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

