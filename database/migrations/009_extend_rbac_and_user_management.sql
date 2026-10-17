-- ============================================================================
-- Migration: 009_extend_rbac_and_user_management.sql
-- Beschreibung: Erweiterung der Rollen-Tabelle um Custom-Role-Flags & Basistyp
--               sowie Erweiterung der Benutzer-Tabelle um auth_source und Deaktivierung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: roles (Schutz von Systemrollen & ITIL-Basistyp)
-- ----------------------------------------------------------------------------
ALTER TABLE `roles`
    ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Feste ITIL-Systemrolle (nicht löschbar), 0 = Benutzerdefinierte Custom-Rolle' AFTER `description`,
    ADD COLUMN `base_role` VARCHAR(50) NOT NULL DEFAULT 'requester'
        COMMENT 'ITIL-Basistyp (UserRole Enum): steuert systemische Verhaltensweisen wie isStaff(), isReadOnly()' AFTER `is_system`,
    ADD INDEX `idx_roles_system` (`is_system`);

-- Bestehende 6 Standardrollen als geschützte Systemrollen markieren
UPDATE `roles` SET `is_system` = 1, `base_role` = `slug` WHERE `slug` IN ('requester', 'agent', 'teamlead', 'approver', 'revisor', 'admin');

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: users (Vorbereitung auth_source für F-003 & Deaktivierungs-Metadaten)
-- ----------------------------------------------------------------------------
-- Spalte auth_source (falls noch nicht vorhanden)
SET @col_auth_009_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'auth_source'
);
SET @sql_col_auth_009 = IF(
    @col_auth_009_exists = 0,
    'ALTER TABLE `users` ADD COLUMN `auth_source` VARCHAR(20) NOT NULL DEFAULT \'local\' COMMENT \'local = Lokales Passwort, ldap = Active Directory / OpenLDAP\' AFTER `role_id`',
    'SELECT 1'
);
PREPARE stmt_col_auth_009 FROM @sql_col_auth_009;
EXECUTE stmt_col_auth_009;
DEALLOCATE PREPARE stmt_col_auth_009;

-- Deaktivierungs-Spalten & Foreign Key (falls noch nicht vorhanden)
SET @col_deact_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'users' 
      AND column_name = 'deactivated_at'
);
SET @sql_col_deact = IF(
    @col_deact_exists = 0,
    'ALTER TABLE `users` ADD COLUMN `deactivated_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_active`, ADD COLUMN `deactivated_by_user_id` INT UNSIGNED NULL AFTER `deactivated_at`, ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'1 = Benutzer muss beim nächsten Login sein Passwort ändern\' AFTER `locked_until`, ADD CONSTRAINT `fk_users_deactivated_by` FOREIGN KEY (`deactivated_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT',
    'SELECT 1'
);
PREPARE stmt_col_deact FROM @sql_col_deact;
EXECUTE stmt_col_deact;
DEALLOCATE PREPARE stmt_col_deact;

-- ----------------------------------------------------------------------------
-- 3. Neue Berechtigung: role.manage
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES ('role.manage', 'admin', 'Rollen und Berechtigungs-Matrix verwalten')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- role.manage der Admin-Rolle zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` = 'role.manage';

SET FOREIGN_KEY_CHECKS = 1;
