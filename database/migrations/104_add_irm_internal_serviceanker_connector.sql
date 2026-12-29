-- ============================================================================
-- Migration: 104_add_irm_internal_serviceanker_connector.sql
-- Beschreibung: Integrierter In-Process ServiceAnker-Provisionierungs-Konnektor
--               im IRM (`connector_type`, `is_system`, Enum-Erweiterung auf
--               `irm_entitlements.provisioning_type` sowie vorbereiteter
--               System-Konnektor-Datensatz, initial inaktiv) (F-124)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: irm_provisioning_connectors.connector_type
-- ----------------------------------------------------------------------------
SET @col_conn_type_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_connectors'
      AND column_name = 'connector_type'
);
SET @sql_conn_type = IF(
    @col_conn_type_exists = 0,
    'ALTER TABLE `irm_provisioning_connectors` ADD COLUMN `connector_type` VARCHAR(40) NOT NULL DEFAULT ''webhook'' COMMENT ''webhook | internal_serviceanker (F-124)'' AFTER `name`',
    'SELECT 1'
);
PREPARE stmt_conn_type FROM @sql_conn_type;
EXECUTE stmt_conn_type;
DEALLOCATE PREPARE stmt_conn_type;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: irm_provisioning_connectors.is_system
-- ----------------------------------------------------------------------------
SET @col_conn_sys_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_connectors'
      AND column_name = 'is_system'
);
SET @sql_conn_sys = IF(
    @col_conn_sys_exists = 0,
    'ALTER TABLE `irm_provisioning_connectors` ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Geschuetzter System-Konnektor (nicht loeschbar, F-124)'' AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_conn_sys FROM @sql_conn_sys;
EXECUTE stmt_conn_sys;
DEALLOCATE PREPARE stmt_conn_sys;

-- ----------------------------------------------------------------------------
-- 3. Index: idx_irm_prov_conn_type_system
-- ----------------------------------------------------------------------------
SET @idx_conn_type_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_connectors'
      AND index_name = 'idx_irm_prov_conn_type_system'
);
SET @sql_idx_conn_type = IF(
    @idx_conn_type_exists = 0,
    'ALTER TABLE `irm_provisioning_connectors` ADD INDEX `idx_irm_prov_conn_type_system` (`connector_type`, `is_system`)',
    'SELECT 1'
);
PREPARE stmt_idx_conn_type FROM @sql_idx_conn_type;
EXECUTE stmt_idx_conn_type;
DEALLOCATE PREPARE stmt_idx_conn_type;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: irm_entitlements.provisioning_type um internal_serviceanker
-- ----------------------------------------------------------------------------
SET @ent_prov_has_internal = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_entitlements'
      AND column_name = 'provisioning_type'
      AND column_type LIKE '%internal_serviceanker%'
);
SET @sql_ent_prov_type = IF(
    @ent_prov_has_internal = 0,
    'ALTER TABLE `irm_entitlements` MODIFY COLUMN `provisioning_type` ENUM(''ldap_group'', ''manual_ticket'', ''webhook'', ''internal_serviceanker'') NOT NULL DEFAULT ''manual_ticket''',
    'SELECT 1'
);
PREPARE stmt_ent_prov_type FROM @sql_ent_prov_type;
EXECUTE stmt_ent_prov_type;
DEALLOCATE PREPARE stmt_ent_prov_type;

-- ----------------------------------------------------------------------------
-- 5. Vorbereiteter System-Konnektor (idempotent, initial inaktiv ohne CI)
-- ----------------------------------------------------------------------------
INSERT INTO `irm_provisioning_connectors`
    (`name`, `connector_type`, `ci_id`, `target_url`, `http_method`, `auth_type`, `auth_header_name`, `auth_secret_encrypted`, `timeout_seconds`, `is_active`, `is_system`, `created_at`, `updated_at`)
SELECT
    'ServiceAnker (Integriert)',
    'internal_serviceanker',
    NULL,
    'internal://serviceanker',
    'INTERNAL',
    'none',
    NULL,
    NULL,
    10,
    0,
    1,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1
    FROM `irm_provisioning_connectors`
    WHERE `connector_type` = 'internal_serviceanker'
);
