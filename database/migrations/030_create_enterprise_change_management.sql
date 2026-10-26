-- ============================================================================
-- Migration: 030_create_enterprise_change_management.sql
-- Feature: 018 - Vollwertiges Change Management (Change Enablement):
--          Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Verwaltbare Ausbringungstypen (Deployment Types)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_deployment_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(60) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel, z.B. intune-software, gpo',
    `name` VARCHAR(120) NOT NULL COMMENT 'Anzeigename, z.B. Softwareverteilung (Intune / SCCM)',
    `description` TEXT NULL COMMENT 'Kurze Erläuterung des Ausbringungstyps',
    `icon` VARCHAR(50) NOT NULL DEFAULT 'layers' COMMENT 'SVG-Icon-Name für IconHelper',
    `default_risk_level` VARCHAR(30) NOT NULL DEFAULT 'medium' COMMENT 'low, medium, high, critical',
    `requires_cab_by_default` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = erfordert standardmäßig CAB-/Genehmigungsworkflow',
    `sort_order` INT NOT NULL DEFAULT 100,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cdt_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initiale Standard-Ausbringungstypen (Seeds)
INSERT INTO `change_deployment_types` (`slug`, `name`, `description`, `icon`, `default_risk_level`, `requires_cab_by_default`, `sort_order`, `is_active`)
VALUES
    ('intune-software', 'Softwareverteilung (Intune / SCCM)', 'Paketierte Client-Software, Updates oder Skripte über Endpoint Management ausrollen.', 'package', 'medium', 0, 10, 1),
    ('gpo', 'Gruppenrichtlinie (Active Directory GPO)', 'Änderung oder Neuanlage von Active Directory Gruppenrichtlinien.', 'sliders', 'medium', 1, 20, 1),
    ('cloud-m365', 'Cloud / Microsoft 365 Tenant', 'Tenant-weite Konfigurationsänderungen, Conditional Access oder Cloud-Dienste.', 'cloud', 'medium', 1, 30, 1),
    ('cicd-pipeline', 'CI/CD-Pipeline & Container-Deployment', 'Automatisiertes Anwendungs-Release über Git-Pipeline oder Kubernetes.', 'git-branch', 'low', 0, 40, 1),
    ('network-rollout', 'Netzwerk- & Infrastruktur-Rollout', 'Standortübergreifende VLAN-, Routing-, WLAN- oder Firewall-Richtlinien.', 'network', 'high', 1, 50, 1),
    ('manual-onsite', 'Manuelles Vor-Ort-Rollout', 'Manuelle Durchführung an Arbeitsplätzen oder Infrastruktur vor Ort.', 'tool', 'low', 0, 60, 1)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `icon` = VALUES(`icon`),
    `default_risk_level` = VALUES(`default_risk_level`),
    `requires_cab_by_default` = VALUES(`requires_cab_by_default`),
    `sort_order` = VALUES(`sort_order`);

-- ----------------------------------------------------------------------------
-- 2. Erweiterung von service_catalog_items für Change-Vorlagen
-- ----------------------------------------------------------------------------
-- Vorab-Schutz: Sicherstellen, dass workflow_definition vorhanden ist
SET @col_sci_wf_pre_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'workflow_definition'
);
SET @sql_col_sci_wf_pre = IF(
    @col_sci_wf_pre_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `workflow_definition` JSON NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_col_sci_wf_pre FROM @sql_col_sci_wf_pre;
EXECUTE stmt_col_sci_wf_pre;
DEALLOCATE PREPARE stmt_col_sci_wf_pre;

SET @col_sci_cc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'default_change_category'
);
SET @sql_col_sci_cc = IF(
    @col_sci_cc_exists = 0,
    'ALTER TABLE `service_catalog_items`
        ADD COLUMN `default_change_category` VARCHAR(30) NULL DEFAULT NULL COMMENT ''release, update, maintenance, emergency_patch'' AFTER `workflow_definition`,
        ADD COLUMN `default_target_type` VARCHAR(30) NULL DEFAULT NULL COMMENT ''cmdb_assets, deployment_type'' AFTER `default_change_category`,
        ADD COLUMN `default_deployment_type_id` INT UNSIGNED NULL DEFAULT NULL AFTER `default_target_type`,
        ADD COLUMN `default_risk_level` VARCHAR(30) NULL DEFAULT NULL COMMENT ''low, medium, high, critical'' AFTER `default_deployment_type_id`,
        ADD COLUMN `default_rollback_template` TEXT NULL DEFAULT NULL AFTER `default_risk_level`,
        ADD COLUMN `default_test_plan_template` TEXT NULL DEFAULT NULL AFTER `default_rollback_template`',
    'SELECT 1'
);
PREPARE stmt_col_sci_cc FROM @sql_col_sci_cc;
EXECUTE stmt_col_sci_cc;
DEALLOCATE PREPARE stmt_col_sci_cc;

-- ----------------------------------------------------------------------------
-- 3. Fachliche Detailtabelle für Changes (1:1 zu tickets.id)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_request_details` (
    `ticket_id` INT UNSIGNED NOT NULL PRIMARY KEY COMMENT '1:1 Referenz auf tickets.id',
    `change_category` VARCHAR(30) NOT NULL DEFAULT 'update' COMMENT 'release, update, maintenance, emergency_patch',
    `target_type` VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets' COMMENT 'cmdb_assets (1..n CIs) ODER deployment_type',
    `deployment_type_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Gesetzt wenn target_type = deployment_type',
    `risk_level` VARCHAR(30) NOT NULL DEFAULT 'medium' COMMENT 'low, medium, high, critical',
    `change_phase` VARCHAR(30) NOT NULL DEFAULT 'submitted' COMMENT 'submitted, cab_review, scheduled, implementing, pir_review, completed, rejected, cancelled',
    `is_emergency_fast_track` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Sofort-Durchführung mit verkürzter/nachträglicher Genehmigung',
    `emergency_justification` TEXT NULL DEFAULT NULL COMMENT 'Pflichtbegründung bei Notfallpatch-Fast-Track',
    `planned_start_at` DATETIME NOT NULL COMMENT 'Geplanter Durchführungsbeginn (UTC)',
    `planned_end_at` DATETIME NOT NULL COMMENT 'Geplantes Durchführungsende (UTC)',
    `actual_start_at` DATETIME NULL DEFAULT NULL COMMENT 'Tatsächlicher Beginn (UTC)',
    `actual_end_at` DATETIME NULL DEFAULT NULL COMMENT 'Tatsächliches Ende (UTC)',
    `requires_downtime` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Mit Ausfallzeit verbunden',
    `estimated_downtime_minutes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Geschätzte Ausfalldauer in Minuten',
    `implementation_plan` TEXT NOT NULL COMMENT 'Durchführungsplan / Schritte',
    `rollback_plan` TEXT NOT NULL COMMENT 'Rückfallplan (Backout-Plan) bei Fehlschlag',
    `test_plan` TEXT NULL DEFAULT NULL COMMENT 'Test- und Validierungsplan nach Durchführung',
    `communication_plan` TEXT NULL DEFAULT NULL COMMENT 'Kommunikationsplan für betroffene Nutzer',
    `publish_maintenance_window` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Bei Freigabe als Wartungsfenster auf Status-Page veröffentlichen',
    `monitored_service_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Optionaler Status-Page-Dienst (F-009)',
    `broadcast_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Verknüpfte Wartungsmeldung in service_incidents_broadcasts',
    `related_problem_ticket_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Verknüpftes Problem-Ticket',
    `related_known_error_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Verknüpfter Known Error (KEDB)',
    `pir_summary` TEXT NULL DEFAULT NULL COMMENT 'Post-Implementation Review (Abschlussbericht)',
    `outcome` VARCHAR(30) NULL DEFAULT NULL COMMENT 'successful, successful_with_issues, failed_rolled_back, cancelled',
    `pir_completed_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `pir_completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_crd_category` (`change_category`),
    INDEX `idx_crd_phase` (`change_phase`),
    INDEX `idx_crd_window` (`planned_start_at`, `planned_end_at`),
    INDEX `idx_crd_deployment` (`deployment_type_id`),
    CONSTRAINT `fk_crd_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_deployment_type` FOREIGN KEY (`deployment_type_id`) REFERENCES `change_deployment_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_monitored_service` FOREIGN KEY (`monitored_service_id`) REFERENCES `monitored_services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `service_incidents_broadcasts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_problem_ticket` FOREIGN KEY (`related_problem_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_known_error` FOREIGN KEY (`related_known_error_id`) REFERENCES `known_errors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_pir_user` FOREIGN KEY (`pir_completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Standard-Change-Vorlagen in service_catalog_items
-- ----------------------------------------------------------------------------
INSERT INTO `service_catalog_items` (
    `name`, `slug`, `category`, `template_type`, `description`, `form_schema`,
    `requires_approval`, `default_impact`, `default_urgency`, `is_active`,
    `workflow_definition`, `default_change_category`, `default_target_type`,
    `default_risk_level`, `default_rollback_template`, `default_test_plan_template`
)
VALUES
    (
        'Routine-Serverwartung & Neustart',
        'change-routine-wartung',
        'Infrastruktur & Betrieb',
        'change',
        'Vorautorisierter Standard-Change für geplante Routine-Wartungen und Systemneustarts im Wartungsfenster.',
        '[{"name":"maintenance_scope","label":"Wartungsumfang","type":"select","required":true,"options":["Geplanter Systemneustart","Zertifikatsrotation","Datenbank-Wartung","Speicherbereinigung"]}]',
        0, 'low', 'low', 1,
        '[]',
        'maintenance', 'cmdb_assets', 'low',
        'Dienste über Snapshot oder vorherige Konfiguration wiederherstellen und Zustand prüfen.',
        'Erreichbarkeit aller Dienste (Ping/HTTPS) sowie System-Logs nach Neustart prüfen.'
    ),
    (
        'Software-Rollout via Endpoint Management',
        'change-software-rollout',
        'Software & Clients',
        'change',
        'Paketiertes Software-Release oder Anwendungs-Update über einen zentralen Ausbringungstyp.',
        '[{"name":"package_name","label":"Paketname & Version","type":"text","required":true},{"name":"pilot_tested","label":"Pilotgruppe erfolgreich getestet","type":"checkbox","required":true}]',
        1, 'medium', 'medium', 1,
        '[{"step_key":"step_1","name":"Teamleiter-Freigabe","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        'release', 'deployment_type', 'medium',
        'Zuweisung der Paketgruppe im Endpoint Management aufheben und Vorversion aktivieren.',
        'Stichprobenprüfung der Installation auf Referenz-Clients und Kontrolle des Deployment-Berichts.'
    ),
    (
        'Kritischer Sicherheits-Notfallpatch',
        'change-security-notfallpatch',
        'IT-Sicherheit',
        'change',
        'Kurzfristiges Einspielen sicherheitskritischer Patches (Zero-Day / aktive Schwachstelle) mit Fast-Track-Option.',
        '[{"name":"cve_reference","label":"CVE-Referenz / Sicherheitsbulletin","type":"text","required":true}]',
        1, 'critical', 'critical', 1,
        '[{"step_key":"step_1","name":"Eil-Freigabe Teamleitung","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        'emergency_patch', 'cmdb_assets', 'critical',
        'VM-Snapshot vor Patch-Einspielung wiederherstellen bzw. Patch-Paket deinstallieren.',
        'Verifikation des Patch-Stands sowie Funktionstest der kritischen Kerndienste.'
    )
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `template_type` = VALUES(`template_type`),
    `default_change_category` = VALUES(`default_change_category`),
    `default_target_type` = VALUES(`default_target_type`),
    `default_risk_level` = VALUES(`default_risk_level`),
    `default_rollback_template` = VALUES(`default_rollback_template`),
    `default_test_plan_template` = VALUES(`default_test_plan_template`);

-- ----------------------------------------------------------------------------
-- 5. Neue RBAC-Berechtigungen für Change Management
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('change.view', 'change', 'Zugriff auf Change-Übersicht, Change-Kalender und Change-Details'),
    ('change.create', 'change', 'Erstellen und Einreichen von Change Requests (RfC)'),
    ('change.implement', 'change', 'Durchführung, Phasenwechsel und Post-Implementation Review (PIR) von Changes'),
    ('change.manage', 'change', 'Verwaltung von Ausbringungstypen, Change-Vorlagen und Notfall-Eskalationen'),
    ('change.approve_emergency', 'change', 'Eil- und Nachtrags-Freigabe für Notfallpatches (Emergency Patches)')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- Rollenzuweisung: admin & teamlead erhalten alle Change-Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead')
  AND p.`slug` IN ('change.view', 'change.create', 'change.implement', 'change.manage', 'change.approve_emergency');

-- Rollenzuweisung: agent erhält view, create, implement
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent'
  AND p.`slug` IN ('change.view', 'change.create', 'change.implement');

-- Rollenzuweisung: approver erhält view, approve_emergency
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'approver'
  AND p.`slug` IN ('change.view', 'change.approve_emergency');

-- Rollenzuweisung: revisor erhält view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor'
  AND p.`slug` IN ('change.view');

SET FOREIGN_KEY_CHECKS = 1;
