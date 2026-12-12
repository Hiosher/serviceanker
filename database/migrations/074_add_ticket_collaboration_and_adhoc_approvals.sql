-- ============================================================================
-- Migration: 074_add_ticket_collaboration_and_adhoc_approvals.sql (MySQL/MariaDB)
-- Feature: F-077 - Ticket-Kollaboration (Hinzuziehen & Zuarbeiten) und Ad-hoc-Genehmigungen
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Neue Tabelle: ticket_collaborations (Hinzuziehen & Zuarbeiten am Ticket)
CREATE TABLE IF NOT EXISTS `ticket_collaborations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL COMMENT 'Zugehöriges Ticket (FK tickets.id)',
    `target_type` VARCHAR(30) NOT NULL COMMENT 'user, custom_group, ldap_group, irm_position, service_center',
    `target_user_id` INT UNSIGNED NULL COMMENT 'Hinzugezogener Benutzer (FK users.id)',
    `target_custom_group_id` INT UNSIGNED NULL COMMENT 'Hinzugezogene ServiceAnker-Gruppe (FK custom_groups.id)',
    `target_ldap_group_name` VARCHAR(150) NULL COMMENT 'Hinzugezogene LDAP-Gruppe',
    `target_position_id` INT UNSIGNED NULL COMMENT 'Hinzugezogene IRM-Stelle (FK org_positions.id)',
    `target_service_center_id` INT UNSIGNED NULL COMMENT 'Hinzugezogenes Service-Center (FK service_centers.id)',
    `request_note` TEXT NOT NULL COMMENT 'Interne Fragestellung / Zuarbeits-Auftrag (nicht für Melder sichtbar)',
    `status` VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open, completed, removed',
    `requested_by_user_id` INT UNSIGNED NOT NULL COMMENT 'Anfordernder Bearbeiter (FK users.id)',
    `completed_by_user_id` INT UNSIGNED NULL COMMENT 'Abschließender Benutzer (FK users.id)',
    `completion_note` TEXT NULL COMMENT 'Interne Abschlussnotiz bei Erledigung',
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    `removed_by_user_id` INT UNSIGNED NULL COMMENT 'Entfernender Bearbeiter (FK users.id)',
    `removal_reason` TEXT NULL,
    `removed_at` TIMESTAMP NULL DEFAULT NULL,
    `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Bewusste Freigabe aus vertraulichem Service-Center bestätigt',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tcollab_ticket_status` (`ticket_id`, `status`),
    INDEX `idx_tcollab_target_user` (`target_user_id`, `status`),
    INDEX `idx_tcollab_target_group` (`target_custom_group_id`, `status`),
    INDEX `idx_tcollab_target_pos` (`target_position_id`, `status`),
    INDEX `idx_tcollab_target_sc` (`target_service_center_id`, `status`),
    CONSTRAINT `fk_tcollab_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_target_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_target_group` FOREIGN KEY (`target_custom_group_id`) REFERENCES `custom_groups` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_target_pos` FOREIGN KEY (`target_position_id`) REFERENCES `org_positions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_target_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_req_by` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_comp_by` FOREIGN KEY (`completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tcollab_rem_by` FOREIGN KEY (`removed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Erweiterung: ticket_approvals (Ad-hoc-Metadaten, Quorum, Stornierung, 4AP-Anforderer)
SET @col_ta_adhoc = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'is_adhoc');
SET @sql_ta_adhoc = IF(@col_ta_adhoc = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `is_adhoc` TINYINT(1) NOT NULL DEFAULT 0 AFTER `step_number`', 'SELECT 1');
PREPARE s1 FROM @sql_ta_adhoc; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @col_ta_title = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'title');
SET @sql_ta_title = IF(@col_ta_title = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `title` VARCHAR(200) NULL AFTER `is_adhoc`', 'SELECT 1');
PREPARE s2 FROM @sql_ta_title; EXECUTE s2; DEALLOCATE PREPARE s2;

SET @col_ta_reason = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'request_reason');
SET @sql_ta_reason = IF(@col_ta_reason = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `request_reason` TEXT NULL AFTER `title`', 'SELECT 1');
PREPARE s3 FROM @sql_ta_reason; EXECUTE s3; DEALLOCATE PREPARE s3;

SET @col_ta_reqby = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'requested_by_user_id');
SET @sql_ta_reqby = IF(@col_ta_reqby = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `requested_by_user_id` INT UNSIGNED NULL AFTER `request_reason`', 'SELECT 1');
PREPARE s4 FROM @sql_ta_reqby; EXECUTE s4; DEALLOCATE PREPARE s4;

SET @col_ta_quorum = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'required_approvals_count');
SET @sql_ta_quorum = IF(@col_ta_quorum = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `required_approvals_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `ldap_group_name`', 'SELECT 1');
PREPARE s5 FROM @sql_ta_quorum; EXECUTE s5; DEALLOCATE PREPARE s5;

SET @col_ta_cancby = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'cancelled_by_user_id');
SET @sql_ta_cancby = IF(@col_ta_cancby = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `cancelled_by_user_id` INT UNSIGNED NULL AFTER `decided_by_user_id`', 'SELECT 1');
PREPARE s6 FROM @sql_ta_cancby; EXECUTE s6; DEALLOCATE PREPARE s6;

SET @col_ta_cancreason = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'cancellation_reason');
SET @sql_ta_cancreason = IF(@col_ta_cancreason = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `cancellation_reason` TEXT NULL AFTER `cancelled_by_user_id`', 'SELECT 1');
PREPARE s7 FROM @sql_ta_cancreason; EXECUTE s7; DEALLOCATE PREPARE s7;

SET @col_ta_cancat = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'cancelled_at');
SET @sql_ta_cancat = IF(@col_ta_cancat = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancellation_reason`', 'SELECT 1');
PREPARE s8 FROM @sql_ta_cancat; EXECUTE s8; DEALLOCATE PREPARE s8;

SET @col_ta_conf = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'confidential_acknowledged');
SET @sql_ta_conf = IF(@col_ta_conf = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0 AFTER `cancelled_at`', 'SELECT 1');
PREPARE s9 FROM @sql_ta_conf; EXECUTE s9; DEALLOCATE PREPARE s9;

SET @idx_ta_reqby = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND index_name = 'idx_appr_requested_by');
SET @sql_idx_ta_reqby = IF(@idx_ta_reqby = 0, 'ALTER TABLE `ticket_approvals` ADD INDEX `idx_appr_requested_by` (`requested_by_user_id`)', 'SELECT 1');
PREPARE s10 FROM @sql_idx_ta_reqby; EXECUTE s10; DEALLOCATE PREPARE s10;

-- 3. Neue Tabelle: ticket_approval_votes (Einzelstimmenprotokoll für Mehr-Augen-Quorum)
CREATE TABLE IF NOT EXISTS `ticket_approval_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `approval_id` INT UNSIGNED NOT NULL COMMENT 'Zugehörige Genehmigungsanfrage (FK ticket_approvals.id)',
    `voter_user_id` INT UNSIGNED NOT NULL COMMENT 'Abstimmender Benutzer (FK users.id)',
    `decision` VARCHAR(20) NOT NULL COMMENT 'approved, rejected',
    `comment` TEXT NULL,
    `is_deputy_decision` TINYINT(1) NOT NULL DEFAULT 0,
    `deputy_type` VARCHAR(50) NULL,
    `decided_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_approval_vote_user` (`approval_id`, `voter_user_id`),
    INDEX `idx_tav_approval` (`approval_id`),
    INDEX `idx_tav_voter` (`voter_user_id`),
    CONSTRAINT `fk_tav_approval` FOREIGN KEY (`approval_id`) REFERENCES `ticket_approvals` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_tav_voter` FOREIGN KEY (`voter_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Neue RBAC-Berechtigungen & Standard-Rollenzuordnungen (agent, teamlead, admin)
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('ticket.collaborate', 'ticket', 'Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu Tickets hinzuziehen'),
    ('ticket.approval.request', 'ticket', 'Ad-hoc-Genehmigungen in der Ticket-Bearbeitung einholen und stornieren')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE p.`slug` IN ('ticket.collaborate', 'ticket.approval.request')
  AND r.`slug` IN ('admin', 'teamlead', 'agent');

SET FOREIGN_KEY_CHECKS = 1;
