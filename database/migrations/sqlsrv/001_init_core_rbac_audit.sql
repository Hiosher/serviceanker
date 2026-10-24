-- ============================================================================
-- Migration: 001_init_core_rbac_audit.sql
-- Beschreibung: Initialisiert das Fundament für ServiceAnker (Meilenstein 1)
-- Enthält: Rollen, Berechtigungen (RBAC), Benutzer (inkl. DSGVO-Flags) & Audit-Log
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: roles (Die 6 festen ITIL-Systemrollen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[roles]', N'U') IS NULL
CREATE TABLE [roles] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(50) NOT NULL UNIQUE ,
    [name] NVARCHAR(100) NOT NULL ,
    [description] NVARCHAR(255) NULL ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP
) ;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: permissions (Feingranulare Berechtigungen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[permissions]', N'U') IS NULL
CREATE TABLE [permissions] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(100) NOT NULL UNIQUE ,
    [module] NVARCHAR(50) NOT NULL ,
    [description] NVARCHAR(255) NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_permissions_module] ([module])
) ;

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: role_permissions (Zuweisung Rolle <-> Berechtigung)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[role_permissions]', N'U') IS NULL
CREATE TABLE [role_permissions] (
    [role_id] INT NOT NULL,
    [permission_id] INT NOT NULL,
    PRIMARY KEY ([role_id], [permission_id]),
    CONSTRAINT [fk_rp_role] FOREIGN KEY ([role_id]) REFERENCES [roles] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_rp_permission] FOREIGN KEY ([permission_id]) REFERENCES [permissions] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: users (Benutzerkonten inkl. Brute-Force-Schutz & DSGVO-Flags)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[users]', N'U') IS NULL
CREATE TABLE [users] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [role_id] INT NOT NULL,
    [username] NVARCHAR(100) NOT NULL UNIQUE,
    [email] NVARCHAR(191) NOT NULL UNIQUE,
    [password_hash] NVARCHAR(255) NOT NULL ,
    [first_name] NVARCHAR(100) NOT NULL,
    [last_name] NVARCHAR(100) NOT NULL,
    [department] NVARCHAR(100) NULL ,
    [phone] NVARCHAR(50) NULL,
    [is_active] TINYINT(1) NOT NULL DEFAULT 1 ,
    [is_anonymized] TINYINT(1) NOT NULL DEFAULT 0 ,
    [anonymized_at] DATETIME2 NULL DEFAULT NULL,
    [failed_login_attempts] TINYINT UNSIGNED NOT NULL DEFAULT 0,
    [locked_until] DATETIME2 NULL DEFAULT NULL ,
    [last_login_at] DATETIME2 NULL DEFAULT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_users_role] ([role_id]),
    INDEX [idx_users_active_anon] ([is_active], [is_anonymized]),
    CONSTRAINT [fk_users_role] FOREIGN KEY ([role_id]) REFERENCES [roles] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: audit_logs (Revisionssicherer Append-Only Audit-Trail)
-- WICHTIG: Kein ON DELETE CASCADE auf actor_user_id, damit Logs niemals
--          automatisch verschwinden. Millisekunden-Präzision DATETIME2(3).
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[audit_logs]', N'U') IS NULL
CREATE TABLE [audit_logs] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [actor_user_id] INT NULL ,
    [entity_type] NVARCHAR(50) NOT NULL ,
    [entity_id] INT NOT NULL ,
    [action] NVARCHAR(50) NOT NULL ,
    [old_values] NVARCHAR(MAX) NULL ,
    [new_values] NVARCHAR(MAX) NULL ,
    [ip_address] NVARCHAR(45) NULL ,
    [user_agent] NVARCHAR(255) NULL,
    [created_at] DATETIME2(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    INDEX [idx_audit_entity] ([entity_type], [entity_id]),
    INDEX [idx_audit_actor] ([actor_user_id]),
    INDEX [idx_audit_action] ([action]),
    INDEX [idx_audit_created] ([created_at]),
    CONSTRAINT [fk_audit_actor] FOREIGN KEY ([actor_user_id]) REFERENCES [users] ([id]) ON DELETE RESTRICT ON UPDATE CASCADE
) ;

