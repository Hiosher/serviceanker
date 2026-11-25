-- ============================================================================
-- Migration: 021_service_center_decommission_and_groups.sql
-- Beschreibung: Außerbetriebnahme von Service-Centern und Unterstützung von
--               LDAP-Gruppen sowie benutzerdefinierten Gruppen als Bearbeiter
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung Tabelle service_centers: Felder für Außerbetriebnahme
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_centers', 'decommissioned_at') IS NULL
    ALTER TABLE [service_centers] ADD [decommissioned_at] DATETIME2 NULL;
IF COL_LENGTH('service_centers', 'decommissioned_by_user_id') IS NULL
    ALTER TABLE [service_centers] ADD [decommissioned_by_user_id] INT NULL;
IF COL_LENGTH('service_centers', 'decommission_reason') IS NULL
    ALTER TABLE [service_centers] ADD [decommission_reason] NVARCHAR(255) NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('service_centers') AND name = 'idx_sc_decommissioned')
    CREATE INDEX [idx_sc_decommissioned] ON [service_centers] ([decommissioned_at]);
IF OBJECT_ID(N'[fk_sc_decommissioned_by]', N'F') IS NULL
    ALTER TABLE [service_centers] ADD CONSTRAINT [fk_sc_decommissioned_by] FOREIGN KEY ([decommissioned_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE NO ACTION;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: custom_groups (Benutzerdefinierte Gruppen / Teams)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[custom_groups]', N'U') IS NULL
CREATE TABLE [custom_groups] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(50) NOT NULL UNIQUE,
    [name] NVARCHAR(100) NOT NULL,
    [description] NVARCHAR(255) NULL,
    [is_active] BIT NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_cg_active] ([is_active])
) ;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: custom_group_members (Mitgliederzuordnung für benutzerdefinierte Gruppen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[custom_group_members]', N'U') IS NULL
CREATE TABLE [custom_group_members] (
    [group_id] INT NOT NULL,
    [user_id] INT NOT NULL,
    [assigned_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    PRIMARY KEY ([group_id], [user_id]),
    INDEX [idx_cgm_user] ([user_id]),
    CONSTRAINT [fk_cgm_group] FOREIGN KEY ([group_id]) REFERENCES [custom_groups] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_cgm_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_center_groups (Gruppenzuweisungen als Bearbeiter für Service-Center)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_center_groups]', N'U') IS NULL
CREATE TABLE [service_center_groups] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [service_center_id] INT NOT NULL,
    [group_type] NVARCHAR(20) NOT NULL,
    [custom_group_id] INT NULL,
    [ldap_group_name] NVARCHAR(150) NULL,
    [ldap_group_dn] NVARCHAR(255) NULL,
    [assigned_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_scg_center_type] ([service_center_id], [group_type]),
    INDEX [idx_scg_ldap_name] ([ldap_group_name]),
    CONSTRAINT [fk_scg_center] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION,
    CONSTRAINT [fk_scg_custom_group] FOREIGN KEY ([custom_group_id]) REFERENCES [custom_groups] ([id]) ON DELETE CASCADE ON UPDATE NO ACTION
) ;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('service_center_groups') AND name = 'uniq_sc_custom_grp')
    CREATE UNIQUE INDEX [uniq_sc_custom_grp] ON [service_center_groups] ([service_center_id], [custom_group_id]) WHERE [custom_group_id] IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('service_center_groups') AND name = 'uniq_sc_ldap_grp')
    CREATE UNIQUE INDEX [uniq_sc_ldap_grp] ON [service_center_groups] ([service_center_id], [ldap_group_name]) WHERE [ldap_group_name] IS NOT NULL;

-- ----------------------------------------------------------------------------
-- 5. Standard-Gruppen anlegen (Initial-Seeding)
-- ----------------------------------------------------------------------------
SET IDENTITY_INSERT [custom_groups] ON;
IF NOT EXISTS (SELECT 1 FROM [custom_groups] WHERE [id] = 1)
    INSERT INTO [custom_groups] ([id], [slug], [name], [description], [is_active])
    VALUES (1, '1st-level-support', N'1st-Level Support', N'Allgemeine Störungsannahme und Erstanalyse', 1);
IF NOT EXISTS (SELECT 1 FROM [custom_groups] WHERE [id] = 2)
    INSERT INTO [custom_groups] ([id], [slug], [name], [description], [is_active])
    VALUES (2, 'workplace-infrastructure', N'Workplace & IT-Betrieb', N'Arbeitsplatzsysteme, Hardware und Plattforminfrastruktur', 1);
IF NOT EXISTS (SELECT 1 FROM [custom_groups] WHERE [id] = 3)
    INSERT INTO [custom_groups] ([id], [slug], [name], [description], [is_active])
    VALUES (3, 'hr-operations', N'HR Operations', N'Personalbetreuung, Arbeitsverträge und Gehaltswesen', 1);
SET IDENTITY_INSERT [custom_groups] OFF;

-- Mitglieder aus bestehenden Agents den Gruppen zuordnen
INSERT INTO [custom_group_members] ([group_id], [user_id])
SELECT 1, u.[id]
FROM [users] u
JOIN [roles] r ON r.[id] = u.[role_id]
WHERE r.[slug] IN ('agent', 'teamlead')
  AND NOT EXISTS (SELECT 1 FROM [custom_group_members] cgm WHERE cgm.[group_id] = 1 AND cgm.[user_id] = u.[id]);

-- Standard-Gruppen den Service-Centern zuweisen:
-- IT (1) erhält 1st-Level Support (Custom 1) und Workplace (Custom 2)
-- HR (3) erhält HR Operations (Custom 3)
IF NOT EXISTS (SELECT 1 FROM [service_center_groups] WHERE [service_center_id] = 1 AND [custom_group_id] = 1)
    INSERT INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name]) VALUES (1, 'custom', 1, NULL);
IF NOT EXISTS (SELECT 1 FROM [service_center_groups] WHERE [service_center_id] = 1 AND [custom_group_id] = 2)
    INSERT INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name]) VALUES (1, 'custom', 2, NULL);
IF NOT EXISTS (SELECT 1 FROM [service_center_groups] WHERE [service_center_id] = 1 AND [ldap_group_name] = 'SG_IT_Support')
    INSERT INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name]) VALUES (1, 'ldap', NULL, 'SG_IT_Support');
IF NOT EXISTS (SELECT 1 FROM [service_center_groups] WHERE [service_center_id] = 3 AND [custom_group_id] = 3)
    INSERT INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name]) VALUES (3, 'custom', 3, NULL);
IF NOT EXISTS (SELECT 1 FROM [service_center_groups] WHERE [service_center_id] = 3 AND [ldap_group_name] = 'SG_HR_Specialists')
    INSERT INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name]) VALUES (3, 'ldap', NULL, 'SG_HR_Specialists');
