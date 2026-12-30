-- ============================================================================
-- Migration: 105_irm_internal_connector_dual_control_bridge.sql
-- Beschreibung: Bidirektionale 4-Augen-Prinzip-Brücke für den integrierten
--               ServiceAnker-IRM-Konnektor (`irm_provisioning_queue.status`
--               um `awaiting_approval`, `permission_grant_request_id` sowie
--               `requested_by_user_id` als Erstauge) (F-125)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: irm_provisioning_queue.status um awaiting_approval
-- ----------------------------------------------------------------------------
SET @queue_status_has_awaiting = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'status'
      AND column_type LIKE '%awaiting_approval%'
);
SET @sql_queue_status = IF(
    @queue_status_has_awaiting = 0,
    'ALTER TABLE `irm_provisioning_queue` MODIFY COLUMN `status` ENUM(''pending'', ''processing'', ''awaiting_approval'', ''completed'', ''failed'') NOT NULL DEFAULT ''pending''',
    'SELECT 1'
);
PREPARE stmt_queue_status FROM @sql_queue_status;
EXECUTE stmt_queue_status;
DEALLOCATE PREPARE stmt_queue_status;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: irm_provisioning_queue.permission_grant_request_id
-- ----------------------------------------------------------------------------
SET @col_queue_pgr_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'permission_grant_request_id'
);
SET @sql_queue_pgr = IF(
    @col_queue_pgr_exists = 0,
    'ALTER TABLE `irm_provisioning_queue` ADD COLUMN `permission_grant_request_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Verknuepfter 4AP-Freigabeantrag (F-125)'' AFTER `manual_ticket_id`, ADD INDEX `idx_prov_queue_pgr` (`permission_grant_request_id`), ADD CONSTRAINT `fk_prov_queue_pgr` FOREIGN KEY (`permission_grant_request_id`) REFERENCES `permission_grant_requests`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_queue_pgr FROM @sql_queue_pgr;
EXECUTE stmt_queue_pgr;
DEALLOCATE PREPARE stmt_queue_pgr;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: irm_provisioning_queue.requested_by_user_id
-- ----------------------------------------------------------------------------
SET @col_queue_req_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'requested_by_user_id'
);
SET @sql_queue_req = IF(
    @col_queue_req_exists = 0,
    'ALTER TABLE `irm_provisioning_queue` ADD COLUMN `requested_by_user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Ausloesender Benutzer / Erstes Auge (F-125)'' AFTER `permission_grant_request_id`, ADD INDEX `idx_prov_queue_requester` (`requested_by_user_id`), ADD CONSTRAINT `fk_prov_queue_requester` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_queue_req FROM @sql_queue_req;
EXECUTE stmt_queue_req;
DEALLOCATE PREPARE stmt_queue_req;
