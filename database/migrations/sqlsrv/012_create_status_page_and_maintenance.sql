-- ============================================================================
-- Migration: 012_create_status_page_and_maintenance.sql
-- Beschreibung: Wartungsfenster, Service-Status-Page & Incident-Broadcast-Banner (F-009)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: monitored_services (Zentrale Geschäftsanwendungen & Services)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[monitored_services]', N'U') IS NULL
CREATE TABLE [monitored_services] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [service_center_id] INT NOT NULL,
    [name] NVARCHAR(120) NOT NULL,
    [description] NVARCHAR(255) NULL,
    [current_status] NVARCHAR(30) NOT NULL DEFAULT 'operational',
    [ci_id] INT NULL,
    [display_order] INT NOT NULL DEFAULT 10,
    [is_visible_public] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_ms_status] ([current_status]),
    INDEX [idx_ms_sc] ([service_center_id]),
    INDEX [idx_ms_ci] ([ci_id]),
    CONSTRAINT [fk_ms_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_ms_ci] FOREIGN KEY ([ci_id]) REFERENCES [configuration_items] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_incidents_broadcasts (Störungen, Wartungsfenster & Banner)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_incidents_broadcasts]', N'U') IS NULL
CREATE TABLE [service_incidents_broadcasts] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [service_id] INT NULL,
    [title] NVARCHAR(200) NOT NULL,
    [message] NVARCHAR(MAX) NOT NULL,
    [severity] NVARCHAR(30) NOT NULL DEFAULT 'warning',
    [status] NVARCHAR(30) NOT NULL DEFAULT 'investigating',
    [start_time] DATETIME2 NOT NULL,
    [end_time] DATETIME2 NULL DEFAULT NULL,
    [pause_sla] BIT NOT NULL DEFAULT 0,
    [show_banner_in_portal] BIT NOT NULL DEFAULT 1,
    [created_by_user_id] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_sib_service] ([service_id]),
    INDEX [idx_sib_status] ([status]),
    INDEX [idx_sib_start_end] ([start_time], [end_time]),
    INDEX [idx_sib_banner] ([show_banner_in_portal], [status]),
    INDEX [idx_sib_pause_sla] ([pause_sla], [status]),
    CONSTRAINT [fk_sib_service] FOREIGN KEY ([service_id]) REFERENCES [monitored_services] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION,
    CONSTRAINT [fk_sib_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: service_broadcast_subscribers (Abonnenten / 'Ich bin auch betroffen')
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_broadcast_subscribers]', N'U') IS NULL
CREATE TABLE [service_broadcast_subscribers] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [broadcast_id] INT NOT NULL,
    [user_id] INT NULL,
    [email] NVARCHAR(191) NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [uq_sbs_broadcast_email] UNIQUE ([broadcast_id], [email]),
    INDEX [idx_sbs_broadcast] ([broadcast_id]),
    INDEX [idx_sbs_user] ([user_id]),
    CONSTRAINT [fk_sbs_broadcast] FOREIGN KEY ([broadcast_id]) REFERENCES [service_incidents_broadcasts] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_sbs_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_broadcast_tickets (Verknüpfung von Tickets mit Großstörungen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_broadcast_tickets]', N'U') IS NULL
CREATE TABLE [service_broadcast_tickets] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [broadcast_id] INT NOT NULL,
    [ticket_id] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [uq_sbt_broadcast_ticket] UNIQUE ([broadcast_id], [ticket_id]),
    INDEX [idx_sbt_broadcast] ([broadcast_id]),
    INDEX [idx_sbt_ticket] ([ticket_id]),
    CONSTRAINT [fk_sbt_broadcast] FOREIGN KEY ([broadcast_id]) REFERENCES [service_incidents_broadcasts] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_sbt_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) für Status-Page & Wartungsfenster
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'service_status.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Wartungsfenster, Status-Services und Broadcasts verwalten' WHERE [slug] = 'service_status.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('service_status.manage', 'admin', N'Wartungsfenster, Status-Services und Broadcasts verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'service_status.view')
    UPDATE [permissions] SET [module] = 'service_status', [description] = N'Status-Page, Wartungen und Störungen einsehen' WHERE [slug] = 'service_status.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('service_status.view', 'service_status', N'Status-Page, Wartungen und Störungen einsehen');

-- service_status.manage für Admin & Teamlead
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead') AND p.[slug] = 'service_status.manage'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- service_status.view für Admin, Teamlead, Agent, Revisor
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead', 'agent', 'revisor') AND p.[slug] = 'service_status.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
