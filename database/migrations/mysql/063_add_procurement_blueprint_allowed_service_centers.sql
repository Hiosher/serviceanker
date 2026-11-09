-- ============================================================================
-- Migration: 063_add_procurement_blueprint_allowed_service_centers.sql
-- Feature: F-050 - Blueprint Service-Center-Einschränkung & Pflichtfeld-Kopplung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_bp_allowed_sc_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'allowed_service_center_ids_json'
);
SET @sql_bp_allowed_sc = IF(
    @col_bp_allowed_sc_exists = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `allowed_service_center_ids_json` LONGTEXT NULL COMMENT \'JSON-Array zulässiger Service-Center-IDs für diesen Blueprint\' AFTER `default_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_bp_allowed_sc FROM @sql_bp_allowed_sc;
EXECUTE stmt_bp_allowed_sc;
DEALLOCATE PREPARE stmt_bp_allowed_sc;

SET FOREIGN_KEY_CHECKS = 1;
