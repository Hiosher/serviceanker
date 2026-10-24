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
    [is_enabled] TINYINT(1) NOT NULL DEFAULT 0 ,
    [server_name] NVARCHAR(100) NOT NULL DEFAULT 'Primary Domain Controller',
    [host] NVARCHAR(191) NOT NULL ,
    [port] INT NOT NULL DEFAULT 636 ,
    [encryption] NVARCHAR(20) NOT NULL DEFAULT 'ldaps' ,
    [verify_cert] TINYINT(1) NOT NULL DEFAULT 1 ,
    [ca_cert_path] NVARCHAR(255) NULL ,
    [bind_dn] NVARCHAR(255) NULL ,
    [bind_password_encrypted] NVARCHAR(MAX) NULL ,
    [base_dn] NVARCHAR(255) NOT NULL ,
    [user_search_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(sAMAccountName={username}))' 
        ,
    [user_sync_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))'
        ,
    [group_base_dn] NVARCHAR(255) NULL ,
    [group_search_filter] NVARCHAR(255) NOT NULL DEFAULT '(&(objectClass=group)(cn=*))'
        ,
    [group_member_attribute] NVARCHAR(50) NOT NULL DEFAULT 'member'
        ,
    [attribute_mapping] NVARCHAR(MAX) NOT NULL ,
    [default_role_id] INT NOT NULL ,
    [jit_provisioning] TINYINT(1) NOT NULL DEFAULT 1 ,
    [sync_on_login] TINYINT(1) NOT NULL DEFAULT 1 ,
    [deactivate_missing_users] TINYINT(1) NOT NULL DEFAULT 1 
        ,
    [last_sync_at] DATETIME2 NULL DEFAULT NULL,
    [last_sync_status] NVARCHAR(30) NULL ,
    [last_sync_message] NVARCHAR(MAX) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT [fk_ldap_default_role] FOREIGN KEY ([default_role_id]) REFERENCES [roles] ([id]) ON DELETE RESTRICT
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ldap_group_mappings (Zuordnung LDAP-Gruppe <-> ServiceAnker-Rolle & Service-Center)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ldap_group_mappings]', N'U') IS NULL
CREATE TABLE [ldap_group_mappings] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [ldap_config_id] INT NOT NULL,
    [group_dn] NVARCHAR(255) NOT NULL ,
    [group_name] NVARCHAR(100) NOT NULL ,
    [target_role_id] INT NOT NULL ,
    [target_service_center_id] INT NULL ,
    [priority] INT NOT NULL DEFAULT 10 ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_ldap_mapping_group] ([group_dn]),
    CONSTRAINT [fk_lgm_config] FOREIGN KEY ([ldap_config_id]) REFERENCES [ldap_configs] ([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_lgm_role] FOREIGN KEY ([target_role_id]) REFERENCES [roles] ([id]) ON DELETE RESTRICT
) ;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: users (Kennzeichnung von LDAP-Benutzern & eindeutige GUID)
-- ----------------------------------------------------------------------------
-- Spalte auth_source (sofern noch nicht vorhanden)
SET @col_auth_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'auth_source'
);
SET @sql_col_auth = IF(
    @col_auth_exists = 0,
    'ALTER TABLE [users] ADD COLUMN [auth_source] NVARCHAR(20) NOT NULL DEFAULT \'local\' COMMENT \'Backed Enum AuthSource: local, ldap\' AFTER [role_id]',
    'SELECT 1'
);
PREPARE stmt_col_auth FROM @sql_col_auth;
EXECUTE stmt_col_auth;
DEALLOCATE PREPARE stmt_col_auth;

-- Spalte ldap_guid (sofern noch nicht vorhanden)
SET @col_guid_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'ldap_guid'
);
SET @sql_col_guid = IF(
    @col_guid_exists = 0,
    'ALTER TABLE [users] ADD COLUMN [ldap_guid] NVARCHAR(100) NULL COMMENT \'Eindeutige binäre/hexadezimale ObjectGUID bzw. entryUUID\' AFTER [auth_source]',
    'SELECT 1'
);
PREPARE stmt_col_guid FROM @sql_col_guid;
EXECUTE stmt_col_guid;
DEALLOCATE PREPARE stmt_col_guid;

-- Spalte ldap_dn (sofern noch nicht vorhanden)
SET @col_dn_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'ldap_dn'
);
SET @sql_col_dn = IF(
    @col_dn_exists = 0,
    'ALTER TABLE [users] ADD COLUMN [ldap_dn] NVARCHAR(255) NULL COMMENT \'Aktueller Distinguished Name im Verzeichnisdienst\' AFTER [ldap_guid]',
    'SELECT 1'
);
PREPARE stmt_col_dn FROM @sql_col_dn;
EXECUTE stmt_col_dn;
DEALLOCATE PREPARE stmt_col_dn;

-- Spalte ldap_synced_at (sofern noch nicht vorhanden)
SET @col_synced_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'ldap_synced_at'
);
SET @sql_col_synced = IF(
    @col_synced_exists = 0,
    'ALTER TABLE [users] ADD COLUMN [ldap_synced_at] DATETIME2 NULL DEFAULT NULL COMMENT \'Zeitstempel der letzten erfolgreichen Synchronisation\' AFTER [ldap_dn]',
    'SELECT 1'
);
PREPARE stmt_col_synced FROM @sql_col_synced;
EXECUTE stmt_col_synced;
DEALLOCATE PREPARE stmt_col_synced;

-- Eindeutiger Index auf ldap_guid (sofern noch nicht vorhanden)
SET @guid_index_exists = (
    SELECT COUNT(*) 
    FROM information_schema.statistics 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND index_name = 'uniq_users_ldap_guid'
);
SET @sql_guid_index = IF(@guid_index_exists = 0, 'ALTER TABLE [users] ADD UNIQUE INDEX [uniq_users_ldap_guid] ([ldap_guid])', 'SELECT 1');
PREPARE stmt_guid FROM @sql_guid_index;
EXECUTE stmt_guid;
DEALLOCATE PREPARE stmt_guid;

-- Index auf auth_source (sofern noch nicht vorhanden)
SET @auth_index_exists = (
    SELECT COUNT(*) 
    FROM information_schema.statistics 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND index_name = 'idx_users_auth_source'
);
SET @sql_auth_index = IF(@auth_index_exists = 0, 'ALTER TABLE [users] ADD INDEX [idx_users_auth_source] ([auth_source])', 'SELECT 1');
PREPARE stmt_auth FROM @sql_auth_index;
EXECUTE stmt_auth;
DEALLOCATE PREPARE stmt_auth;

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für LDAP-Administration (RBAC)
-- ----------------------------------------------------------------------------
INSERT INTO [permissions] ([slug], [module], [description])
VALUES 
    ('ldap.manage', 'admin', 'LDAP-Konfiguration und Gruppen-Mappings verwalten'),
    ('ldap.sync',   'admin', 'LDAP-Synchronisation manuell starten'),
    ('ldap.view',   'admin', 'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen')
ON DUPLICATE KEY UPDATE [module] = VALUES([module]), [description] = VALUES([description]);

-- Admin erhält alle 3 Berechtigungen
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('ldap.manage', 'ldap.sync', 'ldap.view');

-- Revisor erhält ldap.view (Read-Only)
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] = 'ldap.view';

