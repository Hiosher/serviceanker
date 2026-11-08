-- ============================================================================
-- Migration: 056_add_target_ci_type_to_procurement.sql
-- Feature: F-046 - CMDB-Gerätetyp Zuordnung für Blueprints und Anträge
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_bp_ci_type_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'default_ci_type'
);
SET @sql_bp_ci_type = IF(
    @col_bp_ci_type_exists = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `default_ci_type` VARCHAR(50) NOT NULL DEFAULT \'software\' COMMENT \'Standard CMDB-Gerätetyp (software, cloud_service, server, database, workstation, network)\' AFTER `default_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_bp_ci_type FROM @sql_bp_ci_type;
EXECUTE stmt_bp_ci_type;
DEALLOCATE PREPARE stmt_bp_ci_type;

SET @col_req_ci_type_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'target_ci_type'
);
SET @sql_req_ci_type = IF(
    @col_req_ci_type_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `target_ci_type` VARCHAR(50) NOT NULL DEFAULT \'software\' COMMENT \'Ziel-Gerätetyp in der CMDB für 1-Klick Go-Live Transition\' AFTER `deployment_model`',
    'SELECT 1'
);
PREPARE stmt_req_ci_type FROM @sql_req_ci_type;
EXECUTE stmt_req_ci_type;
DEALLOCATE PREPARE stmt_req_ci_type;

-- Bestehende SaaS-Blueprints und -Anträge auf cloud_service aktualisieren
UPDATE `app_procurement_blueprints`
SET `default_ci_type` = 'cloud_service'
WHERE `slug` LIKE '%saas%' OR `slug` LIKE '%cloud%';

UPDATE `app_procurement_requests`
SET `target_ci_type` = 'cloud_service'
WHERE `deployment_model` = 'saas';

SET FOREIGN_KEY_CHECKS = 1;
