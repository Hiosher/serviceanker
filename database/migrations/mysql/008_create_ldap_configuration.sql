-- ============================================================================
-- Migration: 008_create_ldap_configuration.sql
-- Beschreibung: Tabellen für LDAP(S)-Konfiguration, Gruppen-Mappings und Sync-Status
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ldap_configs (Zentrale LDAP/AD-Verbindungskonfiguration)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ldap_configs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = LDAP-Authentifizierung aktiv, 0 = Inaktiv',
    `server_name` VARCHAR(100) NOT NULL DEFAULT 'Primary Domain Controller',
    `host` VARCHAR(191) NOT NULL COMMENT 'Hostname oder IP, z.B. ldaps.corp.example.com',
    `port` INT UNSIGNED NOT NULL DEFAULT 636 COMMENT 'Standard: 389 (Plain/StartTLS), 636 (LDAPS)',
    `encryption` VARCHAR(20) NOT NULL DEFAULT 'ldaps' COMMENT 'Backed Enum LdapEncryption: none, starttls, ldaps',
    `verify_cert` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = SSL/TLS-Zertifikatskette validieren, 0 = Self-Signed erlauben',
    `ca_cert_path` VARCHAR(255) NULL COMMENT 'Pfad zu einer benutzerdefinierten Unternehmens-Root-CA (falls vorhanden)',
    `bind_dn` VARCHAR(255) NULL COMMENT 'Distinguished Name des Service-Accounts, z.B. CN=svc_serviceanker,OU=Services,DC=corp,DC=lan',
    `bind_password_encrypted` TEXT NULL COMMENT 'AES-256-GCM verschlüsseltes Kennwort des Service-Accounts',
    `base_dn` VARCHAR(255) NOT NULL COMMENT 'Basis-Suchpfad für Benutzer, z.B. OU=Users,DC=corp,DC=lan',
    `user_search_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(sAMAccountName={username}))' 
        COMMENT 'Suchfilter für Authentifizierung. Platzhalter: {username}',
    `user_sync_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))'
        COMMENT 'Filter für Hintergrund-Sync (ignoriert standardmäßig deaktivierte AD-Konten)',
    `group_base_dn` VARCHAR(255) NULL COMMENT 'Basis-Suchpfad für Gruppen, z.B. OU=Groups,DC=corp,DC=lan',
    `group_search_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=group)(cn=*))'
        COMMENT 'Suchfilter zum Auffinden synchronisierbarer Verzeichnisgruppen',
    `group_member_attribute` VARCHAR(50) NOT NULL DEFAULT 'member'
        COMMENT 'Attribut für Gruppenmitglieder: member (AD) oder memberUid (OpenLDAP/RFC2307)',
    `attribute_mapping` JSON NOT NULL COMMENT 'JSON-Zuordnung: username, email, first_name, last_name, department, phone, guid',
    `default_role_id` INT UNSIGNED NOT NULL COMMENT 'Standardrolle für neu importierte Benutzer ohne spezifisches Gruppen-Mapping',
    `jit_provisioning` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Benutzerkonto bei erfolgreichem Erstlogin automatisch anlegen',
    `sync_on_login` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Attribute & Gruppen bei jedem Benutzer-Login synchronisieren',
    `deactivate_missing_users` TINYINT(1) NOT NULL DEFAULT 1 
        COMMENT '1 = Lokale Benutzer deaktivieren (is_active=0), wenn sie im LDAP entfallen sind (kein Hard-Delete!)',
    `last_sync_at` TIMESTAMP NULL DEFAULT NULL,
    `last_sync_status` VARCHAR(30) NULL COMMENT 'success, warning, failed',
    `last_sync_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ldap_default_role` FOREIGN KEY (`default_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ldap_group_mappings (Zuordnung LDAP-Gruppe <-> ServiceAnker-Rolle & Service-Center)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ldap_group_mappings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ldap_config_id` INT UNSIGNED NOT NULL,
    `group_dn` VARCHAR(255) NOT NULL COMMENT 'Vollständiger DN oder Gruppenname im Verzeichnis',
    `group_name` VARCHAR(100) NOT NULL COMMENT 'Lesbare Gruppenbezeichnung, z.B. SG_ITSM_Agents',
    `target_role_id` INT UNSIGNED NOT NULL COMMENT 'Zuzuweisende ITIL-Rolle',
    `target_service_center_id` INT UNSIGNED NULL COMMENT 'Optional: Zuweisung zu Service-Center (F-002 ESM)',
    `priority` INT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Priorität bei Mehrfachmitgliedschaft (höhere Zahl gewinnt)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ldap_mapping_group` (`group_dn`),
    CONSTRAINT `fk_lgm_config` FOREIGN KEY (`ldap_config_id`) REFERENCES `ldap_configs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lgm_role` FOREIGN KEY (`target_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    'ALTER TABLE `users` ADD COLUMN `auth_source` VARCHAR(20) NOT NULL DEFAULT \'local\' COMMENT \'Backed Enum AuthSource: local, ldap\' AFTER `role_id`',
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
    'ALTER TABLE `users` ADD COLUMN `ldap_guid` VARCHAR(100) NULL COMMENT \'Eindeutige binäre/hexadezimale ObjectGUID bzw. entryUUID\' AFTER `auth_source`',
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
    'ALTER TABLE `users` ADD COLUMN `ldap_dn` VARCHAR(255) NULL COMMENT \'Aktueller Distinguished Name im Verzeichnisdienst\' AFTER `ldap_guid`',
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
    'ALTER TABLE `users` ADD COLUMN `ldap_synced_at` TIMESTAMP NULL DEFAULT NULL COMMENT \'Zeitstempel der letzten erfolgreichen Synchronisation\' AFTER `ldap_dn`',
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
SET @sql_guid_index = IF(@guid_index_exists = 0, 'ALTER TABLE `users` ADD UNIQUE INDEX `uniq_users_ldap_guid` (`ldap_guid`)', 'SELECT 1');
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
SET @sql_auth_index = IF(@auth_index_exists = 0, 'ALTER TABLE `users` ADD INDEX `idx_users_auth_source` (`auth_source`)', 'SELECT 1');
PREPARE stmt_auth FROM @sql_auth_index;
EXECUTE stmt_auth;
DEALLOCATE PREPARE stmt_auth;

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für LDAP-Administration (RBAC)
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES 
    ('ldap.manage', 'admin', 'LDAP-Konfiguration und Gruppen-Mappings verwalten'),
    ('ldap.sync',   'admin', 'LDAP-Synchronisation manuell starten'),
    ('ldap.view',   'admin', 'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- Admin erhält alle 3 Berechtigungen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('ldap.manage', 'ldap.sync', 'ldap.view');

-- Revisor erhält ldap.view (Read-Only)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` = 'ldap.view';

SET FOREIGN_KEY_CHECKS = 1;
