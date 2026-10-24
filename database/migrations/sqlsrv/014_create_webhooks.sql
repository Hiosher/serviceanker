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
    [secret_token] NVARCHAR(100) NULL ,
    [subscribed_events] NVARCHAR(MAX) NOT NULL ,
    [filter_service_center_id] INT NULL,
    [payload_format] NVARCHAR(20) NOT NULL DEFAULT 'generic_json' ,
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
    [status] NVARCHAR(20) NOT NULL DEFAULT 'queued' ,
    [attempts] TINYINT UNSIGNED NOT NULL DEFAULT 0,
    [last_http_code] INT NULL,
    [last_error] NVARCHAR(MAX) NULL,
    [scheduled_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [delivered_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [last_used_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_mat_active] ([is_active]),
    CONSTRAINT [fk_mat_sc] FOREIGN KEY ([default_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL
) ;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: tickets (Alarm-Deduplizierung für Monitoring-Trigger)
-- ----------------------------------------------------------------------------
SET @col_ext_alarm_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'tickets' 
      AND column_name = 'external_alarm_id'
);
SET @sql_col_ext_alarm = IF(
    @col_ext_alarm_exists = 0,
    'ALTER TABLE [tickets] ADD COLUMN [external_alarm_id] NVARCHAR(100) NULL AFTER [master_ticket_id], ADD INDEX [idx_tickets_ext_alarm] ([external_alarm_id])',
    'SELECT 1'
);
PREPARE stmt_col_ext_alarm FROM @sql_col_ext_alarm;
EXECUTE stmt_col_ext_alarm;
DEALLOCATE PREPARE stmt_col_ext_alarm;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO [permissions] ([slug], [module], [description])
VALUES
    ('webhook.manage', 'webhooks', 'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen'),
    ('webhook.view',   'webhooks', 'Webhook-Konfigurationen, Logs und Queue-Status einsehen')
ON DUPLICATE KEY UPDATE
    [module] = VALUES([module]),
    [description] = VALUES([description]);

-- Admin erhält vollen Zugriff
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('webhook.manage', 'webhook.view');

-- Teamlead und Revisor erhalten Lesezugriff
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('teamlead', 'revisor') AND p.[slug] = 'webhook.view';

