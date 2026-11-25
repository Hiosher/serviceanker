-- ============================================================================
-- Migration: 014_create_webhooks.sql
-- Feature: F-011 – Webhook- & Event-Automation-Engine (Outbound Webhooks & REST Trigger)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: webhook_subscriptions (Abonnements für ausgehende Webhooks)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[webhook_subscriptions]', N'U') IS NULL
CREATE TABLE [webhook_subscriptions] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(120) NOT NULL,
    [target_url] NVARCHAR(255) NOT NULL,
    [http_method] NVARCHAR(10) NOT NULL DEFAULT 'POST',
    [secret_token] NVARCHAR(100) NULL,
    [subscribed_events] NVARCHAR(MAX) NOT NULL,
    [filter_service_center_id] INT NULL,
    [payload_format] NVARCHAR(20) NOT NULL DEFAULT 'generic_json',
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_ws_active] ([is_active]),
    CONSTRAINT [fk_ws_sc] FOREIGN KEY ([filter_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: webhook_queue (Asynchrone Ausgangs-Warteschlange)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[webhook_queue]', N'U') IS NULL
CREATE TABLE [webhook_queue] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [subscription_id] INT NOT NULL,
    [event_name] NVARCHAR(100) NOT NULL,
    [payload_json] NVARCHAR(MAX) NOT NULL,
    [status] NVARCHAR(20) NOT NULL DEFAULT 'queued',
    [attempts] INT NOT NULL DEFAULT 0,
    [last_http_code] INT NULL,
    [last_error] NVARCHAR(MAX) NULL,
    [scheduled_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [delivered_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_wh_dispatch] ([status], [scheduled_at]),
    CONSTRAINT [fk_wq_sub] FOREIGN KEY ([subscription_id]) REFERENCES [webhook_subscriptions] ([id]) ON DELETE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: monitoring_api_tokens (Inbound Monitoring Authentifizierung)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[monitoring_api_tokens]', N'U') IS NULL
CREATE TABLE [monitoring_api_tokens] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(120) NOT NULL,
    [token_hash] NVARCHAR(64) NOT NULL UNIQUE,
    [default_service_center_id] INT NULL,
    [is_active] BIT NOT NULL DEFAULT 1,
    [last_used_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_mat_active] ([is_active]),
    CONSTRAINT [fk_mat_sc] FOREIGN KEY ([default_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL
) ;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: tickets (Alarm-Deduplizierung für Monitoring-Trigger)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('tickets', 'external_alarm_id') IS NULL
    ALTER TABLE [tickets] ADD [external_alarm_id] NVARCHAR(100) NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('tickets') AND name = 'idx_tickets_ext_alarm')
    CREATE INDEX [idx_tickets_ext_alarm] ON [tickets] ([external_alarm_id]);

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'webhook.manage')
    UPDATE [permissions] SET [module] = 'webhooks', [description] = N'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen' WHERE [slug] = 'webhook.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('webhook.manage', 'webhooks', N'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'webhook.view')
    UPDATE [permissions] SET [module] = 'webhooks', [description] = N'Webhook-Konfigurationen, Logs und Queue-Status einsehen' WHERE [slug] = 'webhook.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('webhook.view', 'webhooks', N'Webhook-Konfigurationen, Logs und Queue-Status einsehen');

-- Admin erhält vollen Zugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('webhook.manage', 'webhook.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Teamlead und Revisor erhalten Lesezugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('teamlead', 'revisor') AND p.[slug] = 'webhook.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
