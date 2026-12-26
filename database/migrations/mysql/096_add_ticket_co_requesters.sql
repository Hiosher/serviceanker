-- ============================================================================
-- Migration: 096_add_ticket_co_requesters.sql
-- Feature: F-114 - Mehrere Melder (Mitmelder / Co-Requester) & „Im Auftrag melden“
--                  bei Incidents und Service Requests
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Ersteller-Nachweis auf tickets (tickets.created_by_user_id)
-- ----------------------------------------------------------------------------
SET @col_created_by_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'created_by_user_id'
);
SET @sql_created_by = IF(
    @col_created_by_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `created_by_user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Tatsächlicher Ersteller bei Im-Auftrag-Meldung (F-114)'' AFTER `requester_id`',
    'SELECT 1'
);
PREPARE stmt_created_by FROM @sql_created_by; EXECUTE stmt_created_by; DEALLOCATE PREPARE stmt_created_by;

SET @idx_created_by_cnt = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND index_name = 'idx_tickets_created_by'
);
SET @sql_idx_created_by = IF(
    @idx_created_by_cnt = 0,
    'ALTER TABLE `tickets` ADD INDEX `idx_tickets_created_by` (`created_by_user_id`)',
    'SELECT 1'
);
PREPARE stmt_idx_created_by FROM @sql_idx_created_by; EXECUTE stmt_idx_created_by; DEALLOCATE PREPARE stmt_idx_created_by;

SET @fk_created_by_cnt = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE() AND table_name = 'tickets' AND constraint_name = 'fk_tickets_created_by'
);
SET @sql_fk_created_by = IF(
    @fk_created_by_cnt = 0,
    'ALTER TABLE `tickets` ADD CONSTRAINT `fk_tickets_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk_created_by FROM @sql_fk_created_by; EXECUTE stmt_fk_created_by; DEALLOCATE PREPARE stmt_fk_created_by;

-- ----------------------------------------------------------------------------
-- 2. Neue Tabelle: ticket_co_requesters (0..20 aktive Mitmelder pro Ticket)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_co_requesters` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `added_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Bewusste Freigabe durch Staff in vertraulichem Service-Center bestätigt (F-114)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_co_requester` (`ticket_id`, `user_id`),
    INDEX `idx_tcr_user` (`user_id`),
    INDEX `idx_tcr_ticket` (`ticket_id`),
    CONSTRAINT `fk_tcr_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tcr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tcr_added_by` FOREIGN KEY (`added_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Service-Center-Steuerung: service_centers.allow_requester_co_requesters
-- ----------------------------------------------------------------------------
SET @col_sc_co_req_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'service_centers' AND column_name = 'allow_requester_co_requesters'
);
SET @sql_sc_co_req = IF(
    @col_sc_co_req_cnt = 0,
    'ALTER TABLE `service_centers` ADD COLUMN `allow_requester_co_requesters` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = Endanwender dürfen Mitmelder/Im-Auftrag für dieses Service-Center nutzen (F-114)'' AFTER `is_confidential`',
    'SELECT 1'
);
PREPARE stmt_sc_co_req FROM @sql_sc_co_req; EXECUTE stmt_sc_co_req; DEALLOCATE PREPARE stmt_sc_co_req;

-- Initialer Standard für bestehende vertrauliche Service-Center (nur bei Erstanlage der Spalte)
SET @sql_sc_conf_init = IF(
    @col_sc_co_req_cnt = 0,
    'UPDATE `service_centers` SET `allow_requester_co_requesters` = 0 WHERE `is_confidential` = 1',
    'SELECT 1'
);
PREPARE stmt_sc_conf_init FROM @sql_sc_conf_init; EXECUTE stmt_sc_conf_init; DEALLOCATE PREPARE stmt_sc_conf_init;

-- ----------------------------------------------------------------------------
-- 4. Vorlagen-Steuerung: service_catalog_items.allow_co_requesters & allow_on_behalf_of
-- ----------------------------------------------------------------------------
SET @col_tpl_co_req_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND column_name = 'allow_co_requesters'
);
SET @sql_tpl_co_req = IF(
    @col_tpl_co_req_cnt = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `allow_co_requesters` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = Weitere Melder (Mitmelder) durch Endanwender bei dieser Vorlage erlaubt (F-114)'' AFTER `is_sla_enabled`',
    'SELECT 1'
);
PREPARE stmt_tpl_co_req FROM @sql_tpl_co_req; EXECUTE stmt_tpl_co_req; DEALLOCATE PREPARE stmt_tpl_co_req;

SET @col_tpl_ob_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND column_name = 'allow_on_behalf_of'
);
SET @sql_tpl_ob = IF(
    @col_tpl_ob_cnt = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `allow_on_behalf_of` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = Im-Auftrag-Meldung durch Endanwender bei dieser Vorlage erlaubt (F-114)'' AFTER `allow_co_requesters`',
    'SELECT 1'
);
PREPARE stmt_tpl_ob FROM @sql_tpl_ob; EXECUTE stmt_tpl_ob; DEALLOCATE PREPARE stmt_tpl_ob;

SET FOREIGN_KEY_CHECKS = 1;
