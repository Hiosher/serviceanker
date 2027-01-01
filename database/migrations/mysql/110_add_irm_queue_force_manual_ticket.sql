-- ============================================================================
-- Migration: 110_add_irm_queue_force_manual_ticket.sql
-- Beschreibung: Erzwungener manueller Provisionierungs-Auftrag an den
--               Berechtigungsmanager bei zugelassener Fachverantwortlichen-
--               Selbstvergabe (`irm_provisioning_queue.force_manual_ticket`
--               und `manual_ticket_reason`) (F-133)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: irm_provisioning_queue.force_manual_ticket
-- ----------------------------------------------------------------------------
SET @col_queue_force_manual_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'force_manual_ticket'
);
SET @sql_queue_force_manual = IF(
    @col_queue_force_manual_exists = 0,
    'ALTER TABLE `irm_provisioning_queue` ADD COLUMN `force_manual_ticket` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Erzwingt manuellen Auftrag an den Berechtigungsmanager statt automatischem Konnektor (F-133)'' AFTER `requested_by_user_id`',
    'SELECT 1'
);
PREPARE stmt_queue_force_manual FROM @sql_queue_force_manual;
EXECUTE stmt_queue_force_manual;
DEALLOCATE PREPARE stmt_queue_force_manual;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: irm_provisioning_queue.manual_ticket_reason
-- ----------------------------------------------------------------------------
SET @col_queue_manual_reason_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'irm_provisioning_queue'
      AND column_name = 'manual_ticket_reason'
);
SET @sql_queue_manual_reason = IF(
    @col_queue_manual_reason_exists = 0,
    'ALTER TABLE `irm_provisioning_queue` ADD COLUMN `manual_ticket_reason` VARCHAR(100) NULL DEFAULT NULL COMMENT ''Grundcode fuer erzwungenen manuellen Auftrag (z. B. business_owner_self_grant, F-133)'' AFTER `force_manual_ticket`',
    'SELECT 1'
);
PREPARE stmt_queue_manual_reason FROM @sql_queue_manual_reason;
EXECUTE stmt_queue_manual_reason;
DEALLOCATE PREPARE stmt_queue_manual_reason;
