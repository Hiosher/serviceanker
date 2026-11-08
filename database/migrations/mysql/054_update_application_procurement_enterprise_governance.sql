-- ============================================================================
-- Migration: 054_update_application_procurement_enterprise_governance.sql
-- Feature: F-046 - Enterprise Governance für Anwendungsbeschaffung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. app_procurement_requests: Spalten für Abschlussversand & Netto-SLA
-- ----------------------------------------------------------------------------
SET @col_recipients_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'completion_recipients_json'
);
SET @sql_recipients = IF(
    @col_recipients_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `completion_recipients_json` TEXT NULL COMMENT \'JSON-Array von E-Mail-Adressen für den automatischen PDF-Dossierversand bei Freigabe\' AFTER `linked_change_ticket_id`',
    'SELECT 1'
);
PREPARE stmt_recipients FROM @sql_recipients;
EXECUTE stmt_recipients;
DEALLOCATE PREPARE stmt_recipients;

SET @col_sla_profile_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'sla_profile_id'
);
SET @sql_sla_profile = IF(
    @col_sla_profile_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_profile_id` INT UNSIGNED NULL COMMENT \'Optionales SLA-Profil für Durchlaufzeiten\' AFTER `completion_recipients_json`',
    'SELECT 1'
);
PREPARE stmt_sla_profile FROM @sql_sla_profile;
EXECUTE stmt_sla_profile;
DEALLOCATE PREPARE stmt_sla_profile;

SET @col_sla_paused_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'sla_paused_at'
);
SET @sql_sla_paused = IF(
    @col_sla_paused_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_paused_at` DATETIME(3) NULL COMMENT \'Startzeitpunkt der aktuellen SLA-Pause durch Klärungsbedarf\' AFTER `sla_profile_id`',
    'SELECT 1'
);
PREPARE stmt_sla_paused FROM @sql_sla_paused;
EXECUTE stmt_sla_paused;
DEALLOCATE PREPARE stmt_sla_paused;

SET @col_total_sla_pause_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'total_sla_pause_minutes'
);
SET @sql_total_sla_pause = IF(
    @col_total_sla_pause_exists = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `total_sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT \'Akkumulierte Netto-SLA-Pausenzeit in Minuten\' AFTER `sla_paused_at`',
    'SELECT 1'
);
PREPARE stmt_total_sla_pause FROM @sql_total_sla_pause;
EXECUTE stmt_total_sla_pause;
DEALLOCATE PREPARE stmt_total_sla_pause;

-- ----------------------------------------------------------------------------
-- 2. app_procurement_gate_instances: Quorum, SLA, Ad-hoc & Reopening Spalten
-- ----------------------------------------------------------------------------
SET @col_req_appr_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'required_approvals_count'
);
SET @sql_req_appr = IF(
    @col_req_appr_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `required_approvals_count` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT \'Quorum: Anzahl erforderlicher Freigabestimmen\' AFTER `status`',
    'SELECT 1'
);
PREPARE stmt_req_appr FROM @sql_req_appr;
EXECUTE stmt_req_appr;
DEALLOCATE PREPARE stmt_req_appr;

SET @col_appr_rec_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'approvals_received_count'
);
SET @sql_appr_rec = IF(
    @col_appr_rec_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `approvals_received_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT \'Anzahl bisher erteilter Freigabestimmen\' AFTER `required_approvals_count`',
    'SELECT 1'
);
PREPARE stmt_appr_rec FROM @sql_appr_rec;
EXECUTE stmt_appr_rec;
DEALLOCATE PREPARE stmt_appr_rec;

SET @col_gate_sla_min_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'sla_target_minutes'
);
SET @sql_gate_sla_min = IF(
    @col_gate_sla_min_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `sla_target_minutes` INT UNSIGNED NULL COMMENT \'Soll-Durchlaufzeit für dieses Gate in Minuten\' AFTER `approvals_received_count`',
    'SELECT 1'
);
PREPARE stmt_gate_sla_min FROM @sql_gate_sla_min;
EXECUTE stmt_gate_sla_min;
DEALLOCATE PREPARE stmt_gate_sla_min;

SET @col_gate_sla_due_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'sla_due_at'
);
SET @sql_gate_sla_due = IF(
    @col_gate_sla_due_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `sla_due_at` DATETIME(3) NULL AFTER `sla_target_minutes`',
    'SELECT 1'
);
PREPARE stmt_gate_sla_due FROM @sql_gate_sla_due;
EXECUTE stmt_gate_sla_due;
DEALLOCATE PREPARE stmt_gate_sla_due;

SET @col_is_adhoc_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'is_adhoc'
);
SET @sql_is_adhoc = IF(
    @col_is_adhoc_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `is_adhoc` TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'Zur Laufzeit dynamisch eingefügtes Gate\' AFTER `sla_due_at`',
    'SELECT 1'
);
PREPARE stmt_is_adhoc FROM @sql_is_adhoc;
EXECUTE stmt_is_adhoc;
DEALLOCATE PREPARE stmt_is_adhoc;

SET @col_reopened_count_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'reopened_count'
);
SET @sql_reopened_count = IF(
    @col_reopened_count_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT \'Wie oft wurde dieses Gate wiedereröffnet?\' AFTER `is_adhoc`',
    'SELECT 1'
);
PREPARE stmt_reopened_count FROM @sql_reopened_count;
EXECUTE stmt_reopened_count;
DEALLOCATE PREPARE stmt_reopened_count;

SET @col_reopened_at_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'reopened_at'
);
SET @sql_reopened_at = IF(
    @col_reopened_at_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_at` DATETIME(3) NULL AFTER `reopened_count`',
    'SELECT 1'
);
PREPARE stmt_reopened_at FROM @sql_reopened_at;
EXECUTE stmt_reopened_at;
DEALLOCATE PREPARE stmt_reopened_at;

SET @col_reopened_by_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'reopened_by_user_id'
);
SET @sql_reopened_by = IF(
    @col_reopened_by_exists = 0,
    'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_by_user_id` INT UNSIGNED NULL AFTER `reopened_at`',
    'SELECT 1'
);
PREPARE stmt_reopened_by FROM @sql_reopened_by;
EXECUTE stmt_reopened_by;
DEALLOCATE PREPARE stmt_reopened_by;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: app_procurement_gate_votes (Quorum / Einzelstimmen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_gate_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `on_behalf_of_user_id` INT UNSIGNED NULL,
    `vote_status` VARCHAR(32) NOT NULL,
    `conditions_text` MEDIUMTEXT NULL,
    `decision_comment` MEDIUMTEXT NULL,
    `form_data_json` LONGTEXT NULL,
    `ai_assisted` TINYINT(1) NOT NULL DEFAULT 0,
    `ai_source_attachment_ids_json` LONGTEXT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_vote_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_vote_deputy` FOREIGN KEY (`on_behalf_of_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_vote_gate` (`gate_instance_id`),
    INDEX `idx_proc_vote_req` (`procurement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: app_procurement_clarifications (Klärungsschleifen & Netto-SLA)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_clarifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `requested_by_user_id` INT UNSIGNED NOT NULL,
    `target_user_id` INT UNSIGNED NULL,
    `question` MEDIUMTEXT NOT NULL,
    `due_at` DATETIME(3) NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'open',
    `answer` MEDIUMTEXT NULL,
    `answered_by_user_id` INT UNSIGNED NULL,
    `answered_at` DATETIME(3) NULL,
    `sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_clar_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_req_user` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_clar_tgt_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_clar_ans_user` FOREIGN KEY (`answered_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_clar_status` (`procurement_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (procurement.gate.reopen, procurement.gate.adhoc, procurement.clarification.request)
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('procurement.gate.reopen',           'app_procurement', 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'),
    ('procurement.gate.adhoc',            'app_procurement', 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschallungsverfahren einfügen'),
    ('procurement.clarification.request', 'app_procurement', 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('agent', 'approver', 'revisor') AND p.`slug` = 'procurement.clarification.request';

SET FOREIGN_KEY_CHECKS = 1;
