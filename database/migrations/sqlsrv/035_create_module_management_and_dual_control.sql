-- ============================================================================
-- Migration: 035_create_module_management_and_dual_control.sql (SQL Server)
-- Feature: F-019 - Modulare Architektur & Modulverwaltung (Dual Control)
-- ============================================================================

IF OBJECT_ID(N'module_activation_requests', N'U') IS NULL
BEGIN
    CREATE TABLE [module_activation_requests] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [module_key] NVARCHAR(50) NOT NULL,
        [requested_state] BIT NOT NULL DEFAULT 1,
        [reason] NVARCHAR(MAX) NOT NULL,
        [requested_by_user_id] INT NOT NULL,
        [status] NVARCHAR(30) NOT NULL DEFAULT 'pending',
        [reviewed_by_user_id] INT NULL,
        [reviewed_at] DATETIME2 NULL DEFAULT NULL,
        [review_comment] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_mar_status] ([status]),
        INDEX [idx_mar_module] ([module_key]),
        INDEX [idx_mar_requester] ([requested_by_user_id]),
        CONSTRAINT [fk_mar_requester] FOREIGN KEY ([requested_by_user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_mar_reviewer] FOREIGN KEY ([reviewed_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL
    );
END

MERGE INTO [system_settings] AS target
USING (VALUES 
    ('module.ticketing.enabled', '1', 'Incident- und Service-Request-Management'),
    ('module.change_management.enabled', '1', 'Enterprise Change Management'),
    ('module.cmdb.enabled', '1', 'Configuration Management Database & Inventar'),
    ('module.irm.enabled', '1', 'Identity & Rights Management'),
    ('module.knowledge_base.enabled', '1', 'Wissensdatenbank und FAQ'),
    ('module.reporting_csat.enabled', '1', 'Kennzahlen, Berichte und CSAT-Umfragen'),
    ('module.status_page.enabled', '1', 'Systemstatus und Dienstverfügbarkeit')
) AS source ([setting_key], [setting_value], [description])
ON target.[setting_key] = source.[setting_key]
WHEN MATCHED THEN
    UPDATE SET target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([setting_key], [setting_value], [description])
    VALUES (source.[setting_key], source.[setting_value], source.[description]);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'system.modules.manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description])
    VALUES ('system.modules.manage', 'admin', 'Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten');
END

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] = 'system.modules.manage'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp 
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
