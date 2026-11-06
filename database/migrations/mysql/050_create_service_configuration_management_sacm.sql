-- ============================================================================
-- Migration: 050_create_service_configuration_management_sacm.sql (MySQL)
-- Feature: F-043 - Service Configuration Management (SACM) – Baselines, Drift-Erkennung, Interaktive Topologie & Change-Kopplung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Configuration Baselines (Freigegebene Soll-Stände)
CREATE TABLE IF NOT EXISTS `ci_baselines` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `baseline_number` VARCHAR(32) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `service_ci_id` INT UNSIGNED NULL COMMENT 'Optionaler Bezugs-Service',
    `status` VARCHAR(30) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved, active, superseded',
    `approved_by` INT UNSIGNED NULL,
    `approved_at` TIMESTAMP NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_base_service_ci` FOREIGN KEY (`service_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_base_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_base_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_base_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Baseline Items (Eingefrorener CI-Schnappschuss)
CREATE TABLE IF NOT EXISTS `ci_baseline_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `baseline_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `snapshot_data` LONGTEXT NOT NULL COMMENT 'JSON: Alle CI-Felder, Attribute und Relationen zum Einfrierzeitpunkt',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_baseitem_baseline` FOREIGN KEY (`baseline_id`) REFERENCES `ci_baselines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_baseitem_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_base_ci` (`baseline_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Configuration Drift Tracking (Erkannte Abweichungen)
CREATE TABLE IF NOT EXISTS `ci_drifts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `baseline_id` INT UNSIGNED NULL,
    `change_id` INT UNSIGNED NULL COMMENT 'Zugeordneter RFC, falls autorisiert',
    `drift_type` VARCHAR(40) NOT NULL COMMENT 'unauthorized_change, baseline_divergence, missing_ci',
    `field_name` VARCHAR(100) NOT NULL COMMENT 'Betroffenes Feld bzw. Attribut',
    `expected_value` TEXT NULL COMMENT 'Wert gemäß Baseline oder Soll',
    `actual_value` TEXT NULL COMMENT 'Vom Scanner / Anwender gemeldeter Ist-Wert',
    `status` VARCHAR(30) NOT NULL DEFAULT 'detected' COMMENT 'detected, acknowledged, accepted_as_baseline, reverted',
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_by` INT UNSIGNED NULL,
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    `resolution_notes` TEXT NULL,
    CONSTRAINT `fk_drift_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_drift_baseline` FOREIGN KEY (`baseline_id`) REFERENCES `ci_baselines` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_drift_change` FOREIGN KEY (`change_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_drift_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_drift_status` (`status`),
    INDEX `idx_drift_ci_field` (`ci_id`, `field_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Geplante CI-Attributänderungen im Change Management
CREATE TABLE IF NOT EXISTS `ci_change_attributes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `attribute_key` VARCHAR(100) NOT NULL,
    `planned_value` TEXT NOT NULL,
    `previous_value` TEXT NULL,
    `applied_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cca_change` FOREIGN KEY (`change_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cca_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    INDEX `idx_cca_change_ci` (`change_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Configuration Health & Policy Rules
CREATE TABLE IF NOT EXISTS `ci_policy_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `severity` VARCHAR(20) NOT NULL DEFAULT 'warning' COMMENT 'info, warning, critical',
    `filter_ci_type` VARCHAR(50) NULL,
    `rule_type` VARCHAR(50) NOT NULL COMMENT 'missing_owner, missing_relationship, unlinked_contract, lifecycle_stale',
    `parameters` JSON NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_policy_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ci_policy_violations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `violation_message` VARCHAR(255) NOT NULL,
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT `fk_cpv_rule` FOREIGN KEY (`rule_id`) REFERENCES `ci_policy_rules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cpv_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_rule_ci` (`rule_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Policy-Regeln initial einfügen
INSERT INTO `ci_policy_rules` (`code`, `name`, `description`, `severity`, `filter_ci_type`, `rule_type`, `parameters`) VALUES
('RULE_OWNER', 'Fehlender Verantwortlicher (Owner)', 'Prüft, ob für das CI ein fachlicher oder technischer Verantwortlicher hinterlegt ist.', 'warning', NULL, 'missing_owner', NULL),
('RULE_RELATION', 'Verwaistes CI (Keine Beziehungen)', 'Prüft, ob das CI mit übergeordneten Services oder Unterkomponenten verknüpft ist.', 'info', NULL, 'missing_relationship', NULL),
('RULE_CONTRACT', 'Fehlender Wartungsvertrag (Hardware)', 'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.', 'warning', 'hardware', 'unlinked_contract', NULL),
('RULE_STALE', 'Veralteter Datenbestand (> 180 Tage)', 'Prüft, ob das CI seit mehr als 180 Tagen weder aktualisiert noch per Discovery synchronisiert wurde.', 'info', NULL, 'lifecycle_stale', '{"max_days": 180}')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

-- 6. Neue RBAC-Berechtigungen für SACM registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('cmdb.baseline_manage', 'cmdb', 'Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen'),
('cmdb.drift_manage', 'cmdb', 'Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren'),
('cmdb.drift_view', 'cmdb', 'Erkannte Configuration Drifts und Abweichungen einsehen'),
('cmdb.policy_manage', 'cmdb', 'Configuration Health & Policy-Regeln verwalten und manuell ausführen'),
('cmdb.topology_view', 'cmdb', 'Interaktive Topologie- und Blast-Radius-Karten einsehen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 7. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'cmdb.baseline_manage', 'cmdb.drift_manage', 'cmdb.drift_view', 'cmdb.policy_manage', 'cmdb.topology_view'
);

-- Teamlead: Baselines verwalten, Drifts einsehen, Topologie ansehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.topology_view'
);

-- Agent: Drifts einsehen, Topologie ansehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'cmdb.drift_view', 'cmdb.topology_view'
);

-- Approver: Baselines freigeben & Topologie einsehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'approver' AND p.`slug` IN (
    'cmdb.baseline_manage', 'cmdb.topology_view'
);

-- Revisor: Drifts einsehen, Topologie ansehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'cmdb.drift_view', 'cmdb.topology_view'
);

SET FOREIGN_KEY_CHECKS = 1;

