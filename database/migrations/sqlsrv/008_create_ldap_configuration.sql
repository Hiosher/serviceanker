-- ============================================================================
-- Migration: 008_create_ldap_configuration.sql
-- Beschreibung: Tabellen für LDAP(S)-Konfiguration, Gruppen-Mappings und Sync-Status
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ldap_configs (Zentrale LDAP/AD-Verbindungskonfiguration)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ldap_configs]', N'U') IS NULL
CREATE TABLE [ldap_configs] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [is_enabled] BIT NOT NULL DEFAULT 0,
    [server_name] NVARCHAR(100) NOT NULL DEFAULT 'Primary Domain Controller',
    [host] NVARCHAR(191) NOT NULL,
    [port] INT NOT NULL DEFAULT 636,
    [encryption] NVARCHAR(20) NOT NULL DEFAULT 'ldaps',
    [verify_cert] BIT NOT NULL DEFAULT 1,
    [ca_cert_path] NVARCHAR(255) NULL,
    [bind_dn] NVARCHAR(255) NULL,
    [bind_password_encrypted] NVARCHAR(MAX) NULL,
    [base_dn] NVARCHAR(255) NOT NULL,
    [user_search_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(sAMAccountName={username}))',
    [user_sync_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))',
    [group_base_dn] NVARCHAR(255) NULL,
    [group_search_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=group)(cn=*))',
    [group_member_attribute] NVARCHAR(50) NOT NULL DEFAULT 'member',
    [attribute_mapping] NVARCHAR(MAX) NOT NULL,
    [default_role_id] INT NOT NULL,
    [jit_provisioning] BIT NOT NULL DEFAULT 1,
    [sync_on_login] BIT NOT NULL DEFAULT 1,
    [deactivate_missing_users] BIT NOT NULL DEFAULT 1,
    [last_sync_at] DATETIME2 NULL DEFAULT NULL,
    [last_sync_status] NVARCHAR(30) NULL,
    [last_sync_message] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_ldap_default_role] FOREIGN KEY ([default_role_id]) REFERENCES [roles] ([id]) ON DELETE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ldap_group_mappings (Zuordnung LDAP-Gruppe <-> ServiceAnker-Rolle & Service-Center)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ldap_group_mappings]', N'U') IS NULL
CREATE TABLE [ldap_group_mappings] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ldap_config_id] INT NOT NULL,
    [group_dn] NVARCHAR(255) NOT NULL,
    [group_name] NVARCHAR(100) NOT NULL,
    [target_role_id] INT NOT NULL,
    [target_service_center_id] INT NULL,
    [priority] INT NOT NULL DEFAULT 10,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_ldap_mapping_group] ([group_dn]),
    CONSTRAINT [fk_lgm_config] FOREIGN KEY ([ldap_config_id]) REFERENCES [ldap_configs] ([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_lgm_role] FOREIGN KEY ([target_role_id]) REFERENCES [roles] ([id]) ON DELETE NO ACTION
) ;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: users (Kennzeichnung von LDAP-Benutzern & eindeutige GUID)
-- ----------------------------------------------------------------------------
IF COL_LENGTH('users', 'auth_source') IS NULL
    ALTER TABLE [users] ADD [auth_source] NVARCHAR(20) NOT NULL DEFAULT 'local';

IF COL_LENGTH('users', 'ldap_guid') IS NULL
    ALTER TABLE [users] ADD [ldap_guid] NVARCHAR(100) NULL;

IF COL_LENGTH('users', 'ldap_dn') IS NULL
    ALTER TABLE [users] ADD [ldap_dn] NVARCHAR(255) NULL;

IF COL_LENGTH('users', 'ldap_synced_at') IS NULL
    ALTER TABLE [users] ADD [ldap_synced_at] DATETIME2 NULL DEFAULT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('users') AND name = 'uniq_users_ldap_guid')
    CREATE UNIQUE INDEX [uniq_users_ldap_guid] ON [users] ([ldap_guid]) WHERE [ldap_guid] IS NOT NULL;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID('users') AND name = 'idx_users_auth_source')
    CREATE INDEX [idx_users_auth_source] ON [users] ([auth_source]);

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für LDAP-Administration (RBAC)
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ldap.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'LDAP-Konfiguration und Gruppen-Mappings verwalten' WHERE [slug] = 'ldap.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('ldap.manage', 'admin', N'LDAP-Konfiguration und Gruppen-Mappings verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ldap.sync')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'LDAP-Synchronisation manuell starten' WHERE [slug] = 'ldap.sync';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('ldap.sync', 'admin', N'LDAP-Synchronisation manuell starten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ldap.view')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen' WHERE [slug] = 'ldap.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('ldap.view', 'admin', N'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen');

-- Admin erhält alle 3 Berechtigungen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('ldap.manage', 'ldap.sync', 'ldap.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Revisor erhält ldap.view (Read-Only)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] = 'ldap.view'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
