-- ============================================================================
-- Migration: 059_add_procurement_functional_admin_and_roles.sql
-- Feature: F-046 - Dreistufige Anwendungs-Rollen (Anwendungsverantwortung,
--                 fachliche Administration, technische Administration)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. functional_admin_user_id
SET @col_fa_uid_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'functional_admin_user_id'
);
SET @sql_fa_uid = IF(
    @col_fa_uid_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_user_id` INT UNSIGNED NULL COMMENT \'Geplante fachliche Administration (User-ID)\' AFTER `business_owner_value`',
    'SELECT 1'
);
PREPARE stmt_fa_uid FROM @sql_fa_uid;
EXECUTE stmt_fa_uid;
DEALLOCATE PREPARE stmt_fa_uid;

-- 2. functional_admin_type
SET @col_fa_type_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'functional_admin_type'
);
SET @sql_fa_type = IF(
    @col_fa_type_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_type` VARCHAR(32) NOT NULL DEFAULT \'role\' COMMENT \'position, role, user\' AFTER `functional_admin_user_id`',
    'SELECT 1'
);
PREPARE stmt_fa_type FROM @sql_fa_type;
EXECUTE stmt_fa_type;
DEALLOCATE PREPARE stmt_fa_type;

-- 3. functional_admin_value
SET @col_fa_val_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'functional_admin_value'
);
SET @sql_fa_val = IF(
    @col_fa_val_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_value` VARCHAR(150) NOT NULL DEFAULT \'\' COMMENT \'ID oder Slug der Stelle, Rolle oder des Benutzers\' AFTER `functional_admin_type`',
    'SELECT 1'
);
PREPARE stmt_fa_val FROM @sql_fa_val;
EXECUTE stmt_fa_val;
DEALLOCATE PREPARE stmt_fa_val;

SET FOREIGN_KEY_CHECKS = 1;
