-- ============================================================================
-- Migration: 088_irm_provisioning_connectors_and_queue_tickets.sql (MySQL / MariaDB)
-- Beschreibung: Anwendungs-Provisionierungs-Konnektoren (Webhooks) für IRM,
--               Konnektor-Verknüpfung an Berechtigungen sowie Ticket-Verlinkung
--               für manuelle & eskalierte Provisionierungsaufträge (F-100)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: irm_provisioning_connectors (Anwendungs-Webhooks / Zielsystem-APIs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_provisioning_connectors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `ci_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Optionale Bindung an eine Anwendung / ein CI (NULL = globaler Konnektor)',
    `target_url` VARCHAR(500) NOT NULL,
    `http_method` VARCHAR(10) NOT NULL DEFAULT 'POST',
    `auth_type` VARCHAR(30) NOT NULL DEFAULT 'none' COMMENT 'none | bearer | api_key_header | hmac_sha256',
    `auth_header_name` VARCHAR(100) NULL DEFAULT NULL,
    `auth_secret_encrypted` TEXT NULL,
    `timeout_seconds` INT UNSIGNED NOT NULL DEFAULT 10,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_tested_at` TIMESTAMP NULL DEFAULT NULL,
    `last_test_status` VARCHAR(24) NULL DEFAULT NULL,
    `last_test_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_irm_prov_conn_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE SET NULL,
    INDEX `idx_irm_prov_conn_ci_active` (`ci_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: irm_entitlements.provisioning_connector_id
-- ----------------------------------------------------------------------------
SET @col_ent_conn_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_entitlements'
      AND column_name = 'provisioning_connector_id'
);
SET @sql_ent_conn = IF(
    @col_ent_conn_exists = 0,
    'ALTER TABLE `irm_entitlements` ADD COLUMN `provisioning_connector_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Optional expliziter Provisionierungs-Konnektor (F-100)'' AFTER `provisioning_target`, ADD INDEX `idx_irm_ent_prov_conn` (`provisioning_connector_id`), ADD CONSTRAINT `fk_irm_ent_prov_conn` FOREIGN KEY (`provisioning_connector_id`) REFERENCES `irm_provisioning_connectors`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_ent_conn FROM @sql_ent_conn;
EXECUTE stmt_ent_conn;
DEALLOCATE PREPARE stmt_ent_conn;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: irm_provisioning_queue.manual_ticket_id
-- ----------------------------------------------------------------------------
SET @col_queue_ticket_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'manual_ticket_id'
);
SET @sql_queue_ticket = IF(
    @col_queue_ticket_exists = 0,
    'ALTER TABLE `irm_provisioning_queue` ADD COLUMN `manual_ticket_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Verknüpftes manuelles IRM-Fulfillment-Ticket (F-100)'' AFTER `error_message`, ADD INDEX `idx_prov_queue_manual_ticket` (`manual_ticket_id`), ADD CONSTRAINT `fk_prov_queue_manual_ticket` FOREIGN KEY (`manual_ticket_id`) REFERENCES `tickets`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_queue_ticket FROM @sql_queue_ticket;
EXECUTE stmt_queue_ticket;
DEALLOCATE PREPARE stmt_queue_ticket;
