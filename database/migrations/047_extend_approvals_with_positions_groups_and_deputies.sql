-- ============================================================================
-- Migration: 047_extend_approvals_with_positions_groups_and_deputies.sql
-- Feature: F-039 - Erweiterte Genehmiger-Quellen & Stellvertreter-Regelung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Spalten in ticket_approvals ergänzen (approver_source, deputy_user_id, decided_by_user_id, position_id, custom_group_id, ldap_group_name)
SET @col_appr_source_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'approver_source'
);
SET @sql_appr_source = IF(
    @col_appr_source_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `approver_source` VARCHAR(30) NOT NULL DEFAULT \'role\' COMMENT \'role, ci_owner, user, irm_position, custom_group, ldap_group\' AFTER `role_slug`',
    'SELECT 1'
);
PREPARE stmt_appr_source FROM @sql_appr_source;
EXECUTE stmt_appr_source;
DEALLOCATE PREPARE stmt_appr_source;

SET @col_appr_deputy_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'deputy_user_id'
);
SET @sql_appr_deputy = IF(
    @col_appr_deputy_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `deputy_user_id` INT UNSIGNED NULL COMMENT \'Expliziter Stellvertreter für diesen Genehmigungsschritt\' AFTER `approver_id`',
    'SELECT 1'
);
PREPARE stmt_appr_deputy FROM @sql_appr_deputy;
EXECUTE stmt_appr_deputy;
DEALLOCATE PREPARE stmt_appr_deputy;

SET @col_appr_decided_by_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'decided_by_user_id'
);
SET @sql_appr_decided_by = IF(
    @col_appr_decided_by_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `decided_by_user_id` INT UNSIGNED NULL COMMENT \'Tatsächlicher Entscheider (Benutzer-ID)\' AFTER `deputy_user_id`',
    'SELECT 1'
);
PREPARE stmt_appr_decided_by FROM @sql_appr_decided_by;
EXECUTE stmt_appr_decided_by;
DEALLOCATE PREPARE stmt_appr_decided_by;

SET @col_appr_pos_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'position_id'
);
SET @sql_appr_pos = IF(
    @col_appr_pos_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `position_id` INT UNSIGNED NULL COMMENT \'Ziel-Stelle im IRM (org_positions.id)\' AFTER `approver_source`',
    'SELECT 1'
);
PREPARE stmt_appr_pos FROM @sql_appr_pos;
EXECUTE stmt_appr_pos;
DEALLOCATE PREPARE stmt_appr_pos;

SET @col_appr_grp_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'custom_group_id'
);
SET @sql_appr_grp = IF(
    @col_appr_grp_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `custom_group_id` INT UNSIGNED NULL COMMENT \'Ziel-Berechtigungsgruppe (custom_groups.id)\' AFTER `position_id`',
    'SELECT 1'
);
PREPARE stmt_appr_grp FROM @sql_appr_grp;
EXECUTE stmt_appr_grp;
DEALLOCATE PREPARE stmt_appr_grp;

SET @col_appr_ldap_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'ldap_group_name'
);
SET @sql_appr_ldap = IF(
    @col_appr_ldap_exists = 0,
    'ALTER TABLE `ticket_approvals` ADD COLUMN `ldap_group_name` VARCHAR(150) NULL COMMENT \'Ziel-LDAP-Gruppenname\' AFTER `custom_group_id`',
    'SELECT 1'
);
PREPARE stmt_appr_ldap FROM @sql_appr_ldap;
EXECUTE stmt_appr_ldap;
DEALLOCATE PREPARE stmt_appr_ldap;

-- Indizes auf ticket_approvals
SET @idx_appr_dep_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND index_name = 'idx_appr_deputy'
);
SET @sql_idx_dep = IF(@idx_appr_dep_exists = 0, 'ALTER TABLE `ticket_approvals` ADD INDEX `idx_appr_deputy` (`deputy_user_id`)', 'SELECT 1');
PREPARE stmt_idx_dep FROM @sql_idx_dep;
EXECUTE stmt_idx_dep;
DEALLOCATE PREPARE stmt_idx_dep;

SET @idx_appr_pos_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND index_name = 'idx_appr_position'
);
SET @sql_idx_pos = IF(@idx_appr_pos_exists = 0, 'ALTER TABLE `ticket_approvals` ADD INDEX `idx_appr_position` (`position_id`)', 'SELECT 1');
PREPARE stmt_idx_pos FROM @sql_idx_pos;
EXECUTE stmt_idx_pos;
DEALLOCATE PREPARE stmt_idx_pos;

SET @idx_appr_cg_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND index_name = 'idx_appr_custom_group'
);
SET @sql_idx_cg = IF(@idx_appr_cg_exists = 0, 'ALTER TABLE `ticket_approvals` ADD INDEX `idx_appr_custom_group` (`custom_group_id`)', 'SELECT 1');
PREPARE stmt_idx_cg FROM @sql_idx_cg;
EXECUTE stmt_idx_cg;
DEALLOCATE PREPARE stmt_idx_cg;

-- 2. Tabelle für Benutzer-Stellvertreter (user_deputies)
CREATE TABLE IF NOT EXISTS `user_deputies` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL COMMENT 'Der vertretene Benutzer (FK users.id)',
    `deputy_user_id` INT UNSIGNED NOT NULL COMMENT 'Der Stellvertreter (FK users.id)',
    `valid_from` DATE NULL COMMENT 'Gültigkeitsbeginn der Vertretung (optional)',
    `valid_until` DATE NULL COMMENT 'Gültigkeitsende der Vertretung (optional)',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = aktiv, 0 = inaktiv',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_user_deputy` (`user_id`, `deputy_user_id`),
    INDEX `idx_deputy_user` (`deputy_user_id`),
    INDEX `idx_user_deputy_active` (`user_id`, `is_active`),
    CONSTRAINT `fk_ud_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ud_deputy` FOREIGN KEY (`deputy_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. RBAC-Berechtigung für Stellvertreter-Verwaltung
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('user.deputies.manage', 'ticketing', 'Eigene Stellvertreter für Freigaben und Genehmigungsworkflows verwalten')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- Berechtigung allen relevanten Rollen zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE p.`slug` = 'user.deputies.manage'
  AND r.`slug` IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor');

SET FOREIGN_KEY_CHECKS = 1;

