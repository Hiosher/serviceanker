-- ============================================================================
-- Migration: 068_decouple_change_management.sql (MySQL / MariaDB)
-- Feature: F-071 - Vollständige Herauslösung des Change Managements aus dem Ticketing
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Eigenständige Change-Vorlagen (change_templates)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `category` VARCHAR(100) NOT NULL DEFAULT 'Allgemein',
    `description` TEXT NULL,
    `form_schema` JSON NULL,
    `workflow_definition` JSON NULL,
    `requires_approval` TINYINT(1) NOT NULL DEFAULT 1,
    `default_change_category` VARCHAR(30) NOT NULL DEFAULT 'update',
    `default_target_type` VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
    `default_deployment_type_id` INT UNSIGNED NULL DEFAULT NULL,
    `default_risk_level` VARCHAR(30) NOT NULL DEFAULT 'medium',
    `default_impact` VARCHAR(20) NOT NULL DEFAULT 'medium',
    `default_urgency` VARCHAR(20) NOT NULL DEFAULT 'medium',
    `default_rollback_template` TEXT NULL,
    `default_test_plan_template` TEXT NULL,
    `is_public` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Auch für Endanwender (Requester) freigegeben',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ct_active_public` (`is_active`, `is_public`),
    CONSTRAINT `fk_ct_deployment_type` FOREIGN KEY (`default_deployment_type_id`) REFERENCES `change_deployment_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `change_templates` (
    `name`, `slug`, `category`, `description`, `form_schema`, `workflow_definition`,
    `requires_approval`, `default_change_category`, `default_target_type`,
    `default_risk_level`, `default_impact`, `default_urgency`,
    `default_rollback_template`, `default_test_plan_template`, `is_public`, `is_active`
) VALUES
    (
        'Routine-Serverwartung & Neustart',
        'change-routine-wartung',
        'Infrastruktur & Betrieb',
        'Vorautorisierter Standard-Change für geplante Routine-Wartungen und Systemneustarts im Wartungsfenster.',
        '[{"name":"maintenance_scope","label":"Wartungsumfang","type":"select","required":true,"options":["Geplanter Systemneustart","Zertifikatsrotation","Datenbank-Wartung","Speicherbereinigung"]}]',
        '[]',
        0, 'maintenance', 'cmdb_assets', 'low', 'low', 'low',
        'Dienste über Snapshot oder vorherige Konfiguration wiederherstellen und Zustand prüfen.',
        'Erreichbarkeit aller Dienste (Ping/HTTPS) sowie System-Logs nach Neustart prüfen.',
        0, 1
    ),
    (
        'Software-Rollout via Endpoint Management',
        'change-software-rollout',
        'Software & Clients',
        'Paketiertes Software-Release oder Anwendungs-Update über einen zentralen Ausbringungstyp.',
        '[{"name":"package_name","label":"Paketname & Version","type":"text","required":true},{"name":"pilot_tested","label":"Pilotgruppe erfolgreich getestet","type":"checkbox","required":true}]',
        '[{"step_key":"step_1","name":"Teamleiter-Freigabe","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        1, 'release', 'deployment_type', 'medium', 'medium', 'medium',
        'Zuweisung der Paketgruppe im Endpoint Management aufheben und Vorversion aktivieren.',
        'Stichprobenprüfung der Installation auf Referenz-Clients und Kontrolle des Deployment-Berichts.',
        1, 1
    ),
    (
        'Kritischer Sicherheits-Notfallpatch',
        'change-security-notfallpatch',
        'IT-Sicherheit',
        'Kurzfristiges Einspielen sicherheitskritischer Patches (Zero-Day / aktive Schwachstelle) mit Fast-Track-Option.',
        '[{"name":"cve_reference","label":"CVE-Referenz / Sicherheitsbulletin","type":"text","required":true}]',
        '[{"step_key":"step_1","name":"Eil-Freigabe Teamleitung","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        1, 'emergency_patch', 'cmdb_assets', 'critical', 'critical', 'critical',
        'VM-Snapshot vor Patch-Einspielung wiederherstellen bzw. Patch-Paket deinstallieren.',
        'Verifikation des Patch-Stands sowie Funktionstest der kritischen Kerndienste.',
        0, 1
    )
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `default_change_category` = VALUES(`default_change_category`),
    `default_target_type` = VALUES(`default_target_type`),
    `default_risk_level` = VALUES(`default_risk_level`),
    `default_rollback_template` = VALUES(`default_rollback_template`),
    `default_test_plan_template` = VALUES(`default_test_plan_template`);

-- ----------------------------------------------------------------------------
-- 2. Eigenständige Haupttabelle changes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `changes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_number` VARCHAR(40) NOT NULL UNIQUE,
    `template_id` INT UNSIGNED NULL DEFAULT NULL,
    `service_center_id` INT UNSIGNED NULL DEFAULT NULL,
    `requester_id` INT UNSIGNED NOT NULL,
    `assigned_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `change_category` VARCHAR(30) NOT NULL DEFAULT 'update',
    `target_type` VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
    `deployment_type_id` INT UNSIGNED NULL DEFAULT NULL,
    `risk_level` VARCHAR(30) NOT NULL DEFAULT 'medium',
    `impact` VARCHAR(20) NOT NULL DEFAULT 'medium',
    `urgency` VARCHAR(20) NOT NULL DEFAULT 'medium',
    `priority` VARCHAR(20) NOT NULL DEFAULT 'p3_medium',
    `change_phase` VARCHAR(30) NOT NULL DEFAULT 'submitted' COMMENT 'draft, submitted, cab_review, scheduled, implementing, pir_review, completed, rejected, cancelled',
    `is_emergency_fast_track` TINYINT(1) NOT NULL DEFAULT 0,
    `emergency_justification` TEXT NULL DEFAULT NULL,
    `planned_start_at` DATETIME NOT NULL,
    `planned_end_at` DATETIME NOT NULL,
    `actual_start_at` DATETIME NULL DEFAULT NULL,
    `actual_end_at` DATETIME NULL DEFAULT NULL,
    `requires_downtime` TINYINT(1) NOT NULL DEFAULT 0,
    `estimated_downtime_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `implementation_plan` TEXT NOT NULL,
    `rollback_plan` TEXT NOT NULL,
    `test_plan` TEXT NULL DEFAULT NULL,
    `communication_plan` TEXT NULL DEFAULT NULL,
    `custom_fields` JSON NULL DEFAULT NULL,
    `publish_maintenance_window` TINYINT(1) NOT NULL DEFAULT 0,
    `monitored_service_id` INT UNSIGNED NULL DEFAULT NULL,
    `broadcast_id` INT UNSIGNED NULL DEFAULT NULL,
    `related_problem_id` INT UNSIGNED NULL DEFAULT NULL,
    `related_known_error_id` INT UNSIGNED NULL DEFAULT NULL,
    `pir_summary` TEXT NULL DEFAULT NULL,
    `outcome` VARCHAR(30) NULL DEFAULT NULL,
    `pir_completed_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `pir_completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_chg_phase` (`change_phase`),
    INDEX `idx_chg_category` (`change_category`),
    INDEX `idx_chg_risk` (`risk_level`),
    INDEX `idx_chg_window` (`planned_start_at`, `planned_end_at`),
    INDEX `idx_chg_requester` (`requester_id`),
    INDEX `idx_chg_assignee` (`assigned_user_id`),
    INDEX `idx_chg_service_center` (`service_center_id`),
    INDEX `idx_chg_deployment` (`deployment_type_id`),
    CONSTRAINT `fk_chg_template` FOREIGN KEY (`template_id`) REFERENCES `change_templates` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_service_center` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_assignee` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_deployment_type` FOREIGN KEY (`deployment_type_id`) REFERENCES `change_deployment_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_monitored_service` FOREIGN KEY (`monitored_service_id`) REFERENCES `monitored_services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `service_incidents_broadcasts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_problem` FOREIGN KEY (`related_problem_id`) REFERENCES `problems` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_known_error` FOREIGN KEY (`related_known_error_id`) REFERENCES `known_errors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_chg_pir_user` FOREIGN KEY (`pir_completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Verknüpfungs- & Kollaborationstabellen für Changes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_asset_links` (
    `change_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`change_id`, `ci_id`),
    INDEX `idx_cal_ci` (`ci_id`),
    CONSTRAINT `fk_cal_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cal_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `change_ticket_links` (
    `change_id` INT UNSIGNED NOT NULL,
    `ticket_id` INT UNSIGNED NOT NULL,
    `linked_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`change_id`, `ticket_id`),
    INDEX `idx_ctl_ticket` (`ticket_id`),
    CONSTRAINT `fk_ctl_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ctl_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ctl_user` FOREIGN KEY (`linked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `change_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `body` TEXT NOT NULL,
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cc_change_created` (`change_id`, `created_at`),
    CONSTRAINT `fk_cc_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cc_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `change_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `uploaded_by_user_id` INT UNSIGNED NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `stored_filename` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(120) NOT NULL,
    `file_size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `sha256_hash` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ca_change` (`change_id`),
    CONSTRAINT `fk_ca_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ca_uploader` FOREIGN KEY (`uploaded_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `change_subtasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `assigned_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 100,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cs_change` (`change_id`, `sort_order`),
    CONSTRAINT `fk_cs_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cs_assignee` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_cs_completer` FOREIGN KEY (`completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. CAB-Genehmigungen & DAG-Workflow-Schritte für Changes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_approvals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `step_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `step_name` VARCHAR(150) NOT NULL,
    `approver_role` VARCHAR(60) NULL DEFAULT NULL,
    `approver_id` INT UNSIGNED NULL DEFAULT NULL,
    `approver_source` VARCHAR(40) NULL DEFAULT NULL,
    `approver_source_ref` VARCHAR(150) NULL DEFAULT NULL,
    `deputy_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
    `decision_comment` TEXT NULL DEFAULT NULL,
    `decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `decided_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cap_change_status` (`change_id`, `status`),
    INDEX `idx_cap_approver` (`approver_id`, `status`),
    CONSTRAINT `fk_cap_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cap_approver` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_cap_deputy` FOREIGN KEY (`deputy_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_cap_decider` FOREIGN KEY (`decided_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `change_workflow_steps` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `step_key` VARCHAR(60) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `step_type` VARCHAR(30) NOT NULL DEFAULT 'approval',
    `depends_on` JSON NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'waiting',
    `is_visible_to_requester` TINYINT(1) NOT NULL DEFAULT 1,
    `config` JSON NULL,
    `linked_entity_type` VARCHAR(40) NULL DEFAULT NULL,
    `linked_entity_id` INT UNSIGNED NULL DEFAULT NULL,
    `started_at` DATETIME NULL DEFAULT NULL,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_cws_change_key` (`change_id`, `step_key`),
    INDEX `idx_cws_change_status` (`change_id`, `status`),
    CONSTRAINT `fk_cws_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Bidirektionale E-Mail-Kommunikation für Changes (change_emails)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_emails` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `comment_id` INT UNSIGNED NULL DEFAULT NULL,
    `direction` VARCHAR(20) NOT NULL DEFAULT 'outbound',
    `recipient_type` VARCHAR(30) NOT NULL DEFAULT 'third_party',
    `from_email` VARCHAR(255) NOT NULL,
    `to_email` VARCHAR(255) NOT NULL,
    `cc_emails` TEXT NULL DEFAULT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body_text` MEDIUMTEXT NOT NULL,
    `message_id` VARCHAR(255) NULL DEFAULT NULL,
    `in_reply_to` VARCHAR(255) NULL DEFAULT NULL,
    `references_header` TEXT NULL DEFAULT NULL,
    `sent_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `mail_account_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ce_change_created` (`change_id`, `created_at`),
    INDEX `idx_ce_message_id` (`message_id`),
    CONSTRAINT `fk_ce_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ce_comment` FOREIGN KEY (`comment_id`) REFERENCES `change_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ce_sender` FOREIGN KEY (`sent_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ce_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Modulübergreifende Referenzen auf changes.id umstellen (Clean Cut)
-- ----------------------------------------------------------------------------
-- 6a. problems: change_ticket_id -> change_id
SET @fk_prob_exists = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE table_schema = DATABASE() AND table_name = 'problems' AND constraint_name = 'fk_problem_change'
);
SET @sql_drop_fk_prob = IF(@fk_prob_exists > 0, 'ALTER TABLE `problems` DROP FOREIGN KEY `fk_problem_change`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_fk_prob; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_prob_old = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'problems' AND column_name = 'change_ticket_id'
);
SET @sql_drop_col_prob = IF(@col_prob_old > 0, 'ALTER TABLE `problems` DROP COLUMN `change_ticket_id`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_col_prob; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_prob_new = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'problems' AND column_name = 'change_id'
);
SET @sql_add_col_prob = IF(
    @col_prob_new = 0,
    'ALTER TABLE `problems` ADD COLUMN `change_id` INT UNSIGNED NULL DEFAULT NULL AFTER `kedb_article_id`, ADD CONSTRAINT `fk_problem_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_col_prob; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6b. app_procurement_requests: linked_change_ticket_id -> linked_change_id
SET @fk_proc_exists = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND constraint_name = 'fk_proc_req_change'
);
SET @sql_drop_fk_proc = IF(@fk_proc_exists > 0, 'ALTER TABLE `app_procurement_requests` DROP FOREIGN KEY `fk_proc_req_change`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_fk_proc; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_proc_old = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'linked_change_ticket_id'
);
SET @sql_drop_col_proc = IF(@col_proc_old > 0, 'ALTER TABLE `app_procurement_requests` DROP COLUMN `linked_change_ticket_id`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_col_proc; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_proc_new = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'linked_change_id'
);
SET @sql_add_col_proc = IF(
    @col_proc_new = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `linked_change_id` INT UNSIGNED NULL DEFAULT NULL, ADD CONSTRAINT `fk_proc_req_change` FOREIGN KEY (`linked_change_id`) REFERENCES `changes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_col_proc; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6c. ci_drifts: FK auf changes(id) umhängen
UPDATE `ci_drifts` SET `change_id` = NULL WHERE `change_id` IS NOT NULL;
SET @fk_drift_exists = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE table_schema = DATABASE() AND table_name = 'ci_drifts' AND constraint_name = 'fk_drift_change'
);
SET @sql_drop_fk_drift = IF(@fk_drift_exists > 0, 'ALTER TABLE `ci_drifts` DROP FOREIGN KEY `fk_drift_change`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_fk_drift; EXECUTE stmt; DEALLOCATE PREPARE stmt;
ALTER TABLE `ci_drifts` ADD CONSTRAINT `fk_drift_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- 6d. ci_change_attributes: FK auf changes(id) umhängen (Clean Cut)
DELETE FROM `ci_change_attributes`;
SET @fk_cca_exists = (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE table_schema = DATABASE() AND table_name = 'ci_change_attributes' AND constraint_name = 'fk_cca_change'
);
SET @sql_drop_fk_cca = IF(@fk_cca_exists > 0, 'ALTER TABLE `ci_change_attributes` DROP FOREIGN KEY `fk_cca_change`', 'SELECT 1');
PREPARE stmt FROM @sql_drop_fk_cca; EXECUTE stmt; DEALLOCATE PREPARE stmt;
ALTER TABLE `ci_change_attributes` ADD CONSTRAINT `fk_cca_change` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

-- 6e. Altlasten bereinigen: change_request_details & Change-Vorlagen in service_catalog_items
DROP TABLE IF EXISTS `change_request_details`;
DELETE FROM `service_catalog_items` WHERE `template_type` = 'change';

-- ----------------------------------------------------------------------------
-- 7. RBAC-Berechtigungen für eigenständiges Change Management
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('change.edit', 'change', 'Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails'),
    ('change.approve', 'change', 'Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead')
  AND p.`slug` IN ('change.edit', 'change.approve');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent'
  AND p.`slug` = 'change.edit';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'approver'
  AND p.`slug` = 'change.approve';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'requester'
  AND p.`slug` = 'change.create';

SET FOREIGN_KEY_CHECKS = 1;
