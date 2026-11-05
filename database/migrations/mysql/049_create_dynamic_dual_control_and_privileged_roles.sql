-- ============================================================================
-- Migration: 049_create_dynamic_dual_control_and_privileged_roles.sql (MySQL)
-- Feature: F-042 - Dynamische 4-Augen-Prinzip-Verwaltung (4AP) für Berechtigungen und privilegierte Rollen
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Spalte requires_dual_control in Tabelle permissions ergänzen (falls noch nicht vorhanden)
SET @col_exists = (
    SELECT COUNT(*) 
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'permissions' 
      AND COLUMN_NAME = 'requires_dual_control'
);

SET @ddl_perm = IF(@col_exists = 0,
    'ALTER TABLE `permissions` ADD COLUMN `requires_dual_control` TINYINT(1) NOT NULL DEFAULT 0 AFTER `description`',
    'SELECT 1'
);
PREPARE stmt_perm FROM @ddl_perm;
EXECUTE stmt_perm;
DEALLOCATE PREPARE stmt_perm;

-- Bestehenden Standard für audit.view_ip initialisieren
UPDATE `permissions` SET `requires_dual_control` = 1 WHERE `slug` = 'audit.view_ip';

-- 2. Tabelle permission_grant_requests für privilegierte Rollenzuweisungen erweitern
SET @gt_exists = (
    SELECT COUNT(*) 
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'permission_grant_requests' 
      AND COLUMN_NAME = 'grant_type'
);

SET @ddl_pgr_gt = IF(@gt_exists = 0,
    'ALTER TABLE `permission_grant_requests` ADD COLUMN `grant_type` VARCHAR(30) NOT NULL DEFAULT \'permission\' COMMENT \'permission, role_assignment\' AFTER `id`',
    'SELECT 1'
);
PREPARE stmt_pgr_gt FROM @ddl_pgr_gt;
EXECUTE stmt_pgr_gt;
DEALLOCATE PREPARE stmt_pgr_gt;

SET @tu_exists = (
    SELECT COUNT(*) 
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'permission_grant_requests' 
      AND COLUMN_NAME = 'target_user_id'
);

SET @ddl_pgr_tu = IF(@tu_exists = 0,
    'ALTER TABLE `permission_grant_requests` ADD COLUMN `target_user_id` INT UNSIGNED NULL COMMENT \'Betroffener Benutzer bei Rollenzuweisung\' AFTER `role_id`',
    'SELECT 1'
);
PREPARE stmt_pgr_tu FROM @ddl_pgr_tu;
EXECUTE stmt_pgr_tu;
DEALLOCATE PREPARE stmt_pgr_tu;

-- permission_slug nullable machen für Rollenzuweisungen
ALTER TABLE `permission_grant_requests` MODIFY COLUMN `permission_slug` VARCHAR(100) NULL COMMENT 'z.B. audit.view_ip (NULL bei reiner Rollenzuweisung)';

-- Fremdschlüssel und Indizes anlegen (idempotent)
SET @fk_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'permission_grant_requests'
      AND CONSTRAINT_NAME = 'fk_pgr_target_user'
);

SET @ddl_fk = IF(@fk_exists = 0,
    'ALTER TABLE `permission_grant_requests` ADD CONSTRAINT `fk_pgr_target_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_fk FROM @ddl_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

SET @idx_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'permission_grant_requests'
      AND INDEX_NAME = 'idx_pgr_type_status'
);

SET @ddl_idx = IF(@idx_exists = 0,
    'ALTER TABLE `permission_grant_requests` ADD INDEX `idx_pgr_type_status` (`grant_type`, `status`)',
    'SELECT 1'
);
PREPARE stmt_idx FROM @ddl_idx;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;

SET FOREIGN_KEY_CHECKS = 1;

