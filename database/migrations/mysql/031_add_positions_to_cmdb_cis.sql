-- ============================================================================
-- Migration: 031_add_positions_to_cmdb_cis.sql (MySQL)
-- CMDB Erweiterung: Stellen aus der Organisation als Verantwortliche
-- (Fachverantwortlicher, Technischer Verantwortlicher, Berechtigungsmanager)
-- ============================================================================

SET NAMES utf8mb4;

SET @col_ci_bopos_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'configuration_items' 
      AND column_name = 'business_owner_position_id'
);
SET @sql_col_ci_bopos = IF(
    @col_ci_bopos_exists = 0,
    'ALTER TABLE `configuration_items` 
        ADD COLUMN `business_owner_position_id` INT UNSIGNED NULL AFTER `owner_id`, 
        ADD COLUMN `technical_owner_position_id` INT UNSIGNED NULL AFTER `business_owner_position_id`, 
        ADD COLUMN `access_manager_position_id` INT UNSIGNED NULL AFTER `technical_owner_position_id`, 
        ADD CONSTRAINT `fk_ci_business_owner_pos` FOREIGN KEY (`business_owner_position_id`) REFERENCES `org_positions`(`id`) ON DELETE SET NULL, 
        ADD CONSTRAINT `fk_ci_technical_owner_pos` FOREIGN KEY (`technical_owner_position_id`) REFERENCES `org_positions`(`id`) ON DELETE SET NULL, 
        ADD CONSTRAINT `fk_ci_access_manager_pos` FOREIGN KEY (`access_manager_position_id`) REFERENCES `org_positions`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_col_ci_bopos FROM @sql_col_ci_bopos;
EXECUTE stmt_col_ci_bopos;
DEALLOCATE PREPARE stmt_col_ci_bopos;
