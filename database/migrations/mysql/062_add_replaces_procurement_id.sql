-- ============================================================================
-- Migration: 062_add_replaces_procurement_id.sql
-- Feature: F-049 - Anwendungsbeschaffung Neuantrag aus abgelehntem Vorgang (MySQL)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_req_replaces_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'replaces_procurement_id'
);
SET @sql_req_replaces = IF(
    @col_req_replaces_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `replaces_procurement_id` INT UNSIGNED NULL DEFAULT NULL COMMENT \'Referenz auf abgelehnten Vorgänger-Beschaffungsantrag (Lineage)\' AFTER `requester_user_id`, ADD CONSTRAINT `fk_proc_replaces_procurement_id` FOREIGN KEY (`replaces_procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_req_replaces FROM @sql_req_replaces;
EXECUTE stmt_req_replaces;
DEALLOCATE PREPARE stmt_req_replaces;

SET FOREIGN_KEY_CHECKS = 1;
