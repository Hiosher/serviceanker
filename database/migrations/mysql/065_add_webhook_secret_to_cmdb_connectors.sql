-- ============================================================================
-- Migration: 065_add_webhook_secret_to_cmdb_connectors.sql
-- Feature: F-045 - HMAC-/Bearer-Absicherung für externe CMDB-Webhooks
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_cmdb_wh_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cmdb_external_connectors' AND column_name = 'webhook_secret_encrypted'
);
SET @sql_cmdb_wh = IF(
    @col_cmdb_wh_exists = 0,
    'ALTER TABLE `cmdb_external_connectors` ADD COLUMN `webhook_secret_encrypted` VARCHAR(512) NULL COMMENT \'Verschlüsseltes Webhook-Secret (AES-256-GCM)\' AFTER `api_key_encrypted`',
    'SELECT 1'
);
PREPARE stmt_cmdb_wh FROM @sql_cmdb_wh;
EXECUTE stmt_cmdb_wh;
DEALLOCATE PREPARE stmt_cmdb_wh;

SET FOREIGN_KEY_CHECKS = 1;
