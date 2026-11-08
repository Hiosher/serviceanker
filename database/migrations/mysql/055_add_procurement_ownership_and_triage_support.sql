-- ============================================================================
-- Migration: 055_add_procurement_ownership_and_triage_support.sql
-- Feature: F-046 - Rollen- und Stellen-Zuständigkeiten sowie Triage-Phase (MySQL)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_bo_type_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'business_owner_type'
);
SET @sql_bo_type = IF(
    @col_bo_type_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `business_owner_type` VARCHAR(32) NOT NULL DEFAULT \'role\' COMMENT \'position, role, user\' AFTER `business_owner_user_id`',
    'SELECT 1'
);
PREPARE stmt_bo_type FROM @sql_bo_type;
EXECUTE stmt_bo_type;
DEALLOCATE PREPARE stmt_bo_type;

SET @col_bo_val_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'business_owner_value'
);
SET @sql_bo_val = IF(
    @col_bo_val_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `business_owner_value` VARCHAR(150) NOT NULL DEFAULT \'\' COMMENT \'ID oder Slug der Stelle, Rolle oder des Benutzers\' AFTER `business_owner_type`',
    'SELECT 1'
);
PREPARE stmt_bo_val FROM @sql_bo_val;
EXECUTE stmt_bo_val;
DEALLOCATE PREPARE stmt_bo_val;

SET @col_to_type_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'technical_owner_type'
);
SET @sql_to_type = IF(
    @col_to_type_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `technical_owner_type` VARCHAR(32) NOT NULL DEFAULT \'role\' COMMENT \'position, role, user\' AFTER `technical_owner_user_id`',
    'SELECT 1'
);
PREPARE stmt_to_type FROM @sql_to_type;
EXECUTE stmt_to_type;
DEALLOCATE PREPARE stmt_to_type;

SET @col_to_val_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'technical_owner_value'
);
SET @sql_to_val = IF(
    @col_to_val_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `technical_owner_value` VARCHAR(150) NOT NULL DEFAULT \'\' COMMENT \'ID oder Slug der Stelle, Rolle oder des Benutzers\' AFTER `technical_owner_type`',
    'SELECT 1'
);
PREPARE stmt_to_val FROM @sql_to_val;
EXECUTE stmt_to_val;
DEALLOCATE PREPARE stmt_to_val;

SET FOREIGN_KEY_CHECKS = 1;
