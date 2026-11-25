-- ============================================================================
-- Migration: 007_create_service_centers.sql
-- Beschreibung: Multi-Service-Center (IT, Orga, HR etc.), Agent-Zuordnung
--               und Ticket-Verschiebung für Enterprise Service Management (F-002)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_centers (Organisationseinheiten: IT, Orga, HR, etc.)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_centers]', N'U') IS NULL
CREATE TABLE [service_centers] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(50) NOT NULL UNIQUE,
    [code_prefix] NVARCHAR(10) NOT NULL DEFAULT 'IT',
    [name] NVARCHAR(100) NOT NULL,
    [description] NVARCHAR(255) NULL,
    [contact_email] NVARCHAR(191) NULL,
    [default_sla_profile_id] INT NULL,
    [is_confidential] BIT NOT NULL DEFAULT 0,
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_sc_active] ([is_active]),
    CONSTRAINT [fk_sc_sla] FOREIGN KEY ([default_sla_profile_id]) REFERENCES [sla_profiles] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_center_users (n:m Zuweisung von Agents/Teamleads)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_center_users]', N'U') IS NULL
CREATE TABLE [service_center_users] (
    [service_center_id] INT NOT NULL,
    [user_id] INT NOT NULL,
    [is_primary] BIT NOT NULL DEFAULT 0,
    [assigned_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    PRIMARY KEY ([service_center_id], [user_id]),
    INDEX [idx_scu_user] ([user_id]),
    CONSTRAINT [fk_scu_center] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_scu_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 3. Initial-Seeding: Standard-Service-Center (IT, Orga, HR)
-- ----------------------------------------------------------------------------
SET IDENTITY_INSERT [service_centers] ON;
IF NOT EXISTS (SELECT 1 FROM [service_centers] WHERE [id] = 1)
    INSERT INTO [service_centers] ([id], [slug], [code_prefix], [name], [description], [contact_email], [is_confidential], [is_active])
    VALUES (1, 'it', 'IT', N'IT-Service', N'IT Support, Infrastruktur und Plattformbetrieb', 'it-service@serviceanker.local', 0, 1);
IF NOT EXISTS (SELECT 1 FROM [service_centers] WHERE [id] = 2)
    INSERT INTO [service_centers] ([id], [slug], [code_prefix], [name], [description], [contact_email], [is_confidential], [is_active])
    VALUES (2, 'orga', 'ORGA', N'Organisation', N'Interne Organisation, Liegenschaften und Beschaffung', 'orga@serviceanker.local', 0, 1);
IF NOT EXISTS (SELECT 1 FROM [service_centers] WHERE [id] = 3)
    INSERT INTO [service_centers] ([id], [slug], [code_prefix], [name], [description], [contact_email], [is_confidential], [is_active])
    VALUES (3, 'hr', 'HR', N'Personal (HR)', N'Personalwesen, Arbeitsverträge und vertrauliche Mitarbeiteranfragen', 'hr@serviceanker.local', 1, 1);
SET IDENTITY_INSERT [service_centers] OFF;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: service_catalog_items (Vorgegebenes Ziel-Service-Center pro Vorlage)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_catalog_items', 'default_service_center_id') IS NULL
    ALTER TABLE [service_catalog_items] ADD [default_service_center_id] INT NOT NULL DEFAULT 1;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('service_catalog_items') AND name = 'idx_catalog_sc')
    CREATE INDEX [idx_catalog_sc] ON [service_catalog_items] ([default_service_center_id]);
IF OBJECT_ID(N'[fk_catalog_sc]', N'F') IS NULL
    ALTER TABLE [service_catalog_items] ADD CONSTRAINT [fk_catalog_sc] FOREIGN KEY ([default_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: routing_rules (Routing an ein Ziel-Service-Center)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('routing_rules', 'target_service_center_id') IS NULL
    ALTER TABLE [routing_rules] ADD [target_service_center_id] INT NULL;
IF OBJECT_ID(N'[fk_routing_sc]', N'F') IS NULL
    ALTER TABLE [routing_rules] ADD CONSTRAINT [fk_routing_sc] FOREIGN KEY ([target_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 6. Erweiterung: tickets (Zugeordnetes Service-Center pro Ticket)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('tickets', 'service_center_id') IS NULL
    ALTER TABLE [tickets] ADD [service_center_id] INT NOT NULL DEFAULT 1;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('tickets') AND name = 'idx_tickets_sc_status')
    CREATE INDEX [idx_tickets_sc_status] ON [tickets] ([service_center_id], [status]);
IF OBJECT_ID(N'[fk_tickets_sc]', N'F') IS NULL
    ALTER TABLE [tickets] ADD CONSTRAINT [fk_tickets_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE NO ACTION ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 7. Bestehende Agents & Teamleads dem IT-Service-Center (ID 1) zuordnen
-- ----------------------------------------------------------------------------
INSERT INTO [service_center_users] ([service_center_id], [user_id], [is_primary])
SELECT 1, u.[id], 1
FROM [users] u
JOIN [roles] r ON r.[id] = u.[role_id]
WHERE r.[slug] IN ('agent', 'teamlead', 'admin')
  AND NOT EXISTS (SELECT 1 FROM [service_center_users] scu WHERE scu.[service_center_id] = 1 AND scu.[user_id] = u.[id]);

-- ----------------------------------------------------------------------------
-- 8. RBAC-Berechtigungen für Service-Center definieren & zuweisen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'service_center.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'Service-Center anlegen, bearbeiten und Agenten zuweisen' WHERE [slug] = 'service_center.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('service_center.manage', 'admin', N'Service-Center anlegen, bearbeiten und Agenten zuweisen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ticket.transfer_center')
    UPDATE [permissions] SET [module] = 'ticket', [description] = N'Tickets an ein anderes Service-Center verschieben/übertragen' WHERE [slug] = 'ticket.transfer_center';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('ticket.transfer_center', 'ticket', N'Tickets an ein anderes Service-Center verschieben/übertragen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'service_center.view_all')
    UPDATE [permissions] SET [module] = 'audit', [description] = N'Systemweiter Lesezugriff auf alle Service-Center' WHERE [slug] = 'service_center.view_all';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('service_center.view_all', 'audit', N'Systemweiter Lesezugriff auf alle Service-Center');

-- service_center.manage an Admin zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] = 'service_center.manage'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- ticket.transfer_center an Admin, Teamlead, Agent zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead', 'agent') AND p.[slug] = 'ticket.transfer_center'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- service_center.view_all an Admin und Revisor zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'revisor') AND p.[slug] = 'service_center.view_all'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
