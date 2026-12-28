-- ============================================================================
-- Migration: 100_harden_machine_api_scopes.sql
-- Feature: F-119 - Härtung externer Angriffsvektoren (M-03: Granulare
--                  Maschinen-API-Scopes für CMDB- & Monitoring-Tokens)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. cmdb_api_keys: Granulare Endpunkt-, Standort- & CI-Nummernpräfix-Scopes
SET @col_cak_endpoints = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_endpoints'
);
SET @sql_cak_endpoints = IF(
    @col_cak_endpoints = 0,
    'ALTER TABLE `cmdb_api_keys` ADD COLUMN `allowed_endpoints` JSON NULL DEFAULT NULL COMMENT ''Optionale Einschränkung auf API-Endpunkte, z. B. ["discovery","sbom"] (F-119)'' AFTER `allowed_ci_types`',
    'SELECT 1'
);
PREPARE stmt_cak_endpoints FROM @sql_cak_endpoints;
EXECUTE stmt_cak_endpoints;
DEALLOCATE PREPARE stmt_cak_endpoints;

SET @col_cak_locations = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_locations'
);
SET @sql_cak_locations = IF(
    @col_cak_locations = 0,
    'ALTER TABLE `cmdb_api_keys` ADD COLUMN `allowed_locations` JSON NULL DEFAULT NULL COMMENT ''Optionale Einschränkung auf Standorte (case-insensitive, F-119)'' AFTER `allowed_endpoints`',
    'SELECT 1'
);
PREPARE stmt_cak_locations FROM @sql_cak_locations;
EXECUTE stmt_cak_locations;
DEALLOCATE PREPARE stmt_cak_locations;

SET @col_cak_prefixes = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_ci_number_prefixes'
);
SET @sql_cak_prefixes = IF(
    @col_cak_prefixes = 0,
    'ALTER TABLE `cmdb_api_keys` ADD COLUMN `allowed_ci_number_prefixes` JSON NULL DEFAULT NULL COMMENT ''Optionale Einschränkung auf CI-Nummernpräfixe (F-119)'' AFTER `allowed_locations`',
    'SELECT 1'
);
PREPARE stmt_cak_prefixes FROM @sql_cak_prefixes;
EXECUTE stmt_cak_prefixes;
DEALLOCATE PREPARE stmt_cak_prefixes;

-- 2. monitoring_api_tokens: Konfigurierbares CMDB-Auto-Link & CI-Scopes
SET @col_mat_autolink = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'monitoring_api_tokens' AND column_name = 'allow_cmdb_auto_link'
);
SET @sql_mat_autolink = IF(
    @col_mat_autolink = 0,
    'ALTER TABLE `monitoring_api_tokens` ADD COLUMN `allow_cmdb_auto_link` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = Automatisches CI-Matching per Host/IP erlaubt, 0 = deaktiviert (F-119)'' AFTER `default_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_mat_autolink FROM @sql_mat_autolink;
EXECUTE stmt_mat_autolink;
DEALLOCATE PREPARE stmt_mat_autolink;

SET @col_mat_types = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_ci_types'
);
SET @sql_mat_types = IF(
    @col_mat_types = 0,
    'ALTER TABLE `monitoring_api_tokens` ADD COLUMN `allowed_ci_types` JSON NULL DEFAULT NULL COMMENT ''Optionale CI-Typ-Einschränkung für CMDB-Auto-Link (F-119)'' AFTER `allow_cmdb_auto_link`',
    'SELECT 1'
);
PREPARE stmt_mat_types FROM @sql_mat_types;
EXECUTE stmt_mat_types;
DEALLOCATE PREPARE stmt_mat_types;

SET @col_mat_locations = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_locations'
);
SET @sql_mat_locations = IF(
    @col_mat_locations = 0,
    'ALTER TABLE `monitoring_api_tokens` ADD COLUMN `allowed_locations` JSON NULL DEFAULT NULL COMMENT ''Optionale Standort-Einschränkung für CMDB-Auto-Link (F-119)'' AFTER `allowed_ci_types`',
    'SELECT 1'
);
PREPARE stmt_mat_locations FROM @sql_mat_locations;
EXECUTE stmt_mat_locations;
DEALLOCATE PREPARE stmt_mat_locations;

SET @col_mat_prefixes = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_ci_number_prefixes'
);
SET @sql_mat_prefixes = IF(
    @col_mat_prefixes = 0,
    'ALTER TABLE `monitoring_api_tokens` ADD COLUMN `allowed_ci_number_prefixes` JSON NULL DEFAULT NULL COMMENT ''Optionale CI-Nummernpräfix-Einschränkung für CMDB-Auto-Link (F-119)'' AFTER `allowed_locations`',
    'SELECT 1'
);
PREPARE stmt_mat_prefixes FROM @sql_mat_prefixes;
EXECUTE stmt_mat_prefixes;
DEALLOCATE PREPARE stmt_mat_prefixes;

SET FOREIGN_KEY_CHECKS = 1;
