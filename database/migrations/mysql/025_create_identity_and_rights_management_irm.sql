-- ============================================================================
-- Migration: 025_create_identity_and_rights_management_irm.sql
-- Feature: 014 - Identity & Rights Management (IRM / IGA)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: org_positions (Organisatorische Stellen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `org_positions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `department` VARCHAR(100) NULL,
    `supervisor_position_id` INT UNSIGNED NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_org_pos_supervisor` FOREIGN KEY (`supervisor_position_id`) 
        REFERENCES `org_positions`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: user_positions (Zuordnung Mitarbeiter <-> Stellen 1..n)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_positions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `position_id` INT UNSIGNED NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 1,
    `valid_from` DATE NOT NULL,
    `valid_until` DATE NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_user_pos_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_user_pos_pos` FOREIGN KEY (`position_id`) REFERENCES `org_positions`(`id`) ON DELETE RESTRICT,
    UNIQUE KEY `uq_user_pos_period` (`user_id`, `position_id`, `valid_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: configuration_items (Verantwortlichkeiten Fach & Berechtigungsmanager)
-- ----------------------------------------------------------------------------
SET @col_ci_bo_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'configuration_items' 
      AND column_name = 'business_owner_id'
);
SET @sql_col_ci_bo = IF(
    @col_ci_bo_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `business_owner_id` INT UNSIGNED NULL AFTER `owner_id`, ADD COLUMN `access_manager_id` INT UNSIGNED NULL AFTER `business_owner_id`, ADD CONSTRAINT `fk_ci_business_owner` FOREIGN KEY (`business_owner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL, ADD CONSTRAINT `fk_ci_access_manager` FOREIGN KEY (`access_manager_id`) REFERENCES `users`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_col_ci_bo FROM @sql_col_ci_bo;
EXECUTE stmt_col_ci_bo;
DEALLOCATE PREPARE stmt_col_ci_bo;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: irm_entitlements (Berechtigungen / Rollen an CIs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_entitlements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `identifier` VARCHAR(100) NOT NULL COMMENT 'z. B. AD-Gruppenname oder interner Rollen-Key',
    `description` TEXT NULL,
    `risk_level` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'low',
    `is_auto_provisionable` TINYINT(1) NOT NULL DEFAULT 0,
    `provisioning_type` ENUM('ldap_group', 'manual_ticket', 'webhook') NOT NULL DEFAULT 'manual_ticket',
    `provisioning_target` VARCHAR(255) NULL COMMENT 'z. B. CN=SG_Finance,OU=Groups,DC=corp,DC=local',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_entitlement_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE RESTRICT,
    UNIQUE KEY `uq_ci_entitlement` (`ci_id`, `identifier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: irm_position_entitlements (Sollkonzept: Stelle <-> Berechtigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_position_entitlements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `position_id` INT UNSIGNED NOT NULL,
    `entitlement_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pos_ent_pos` FOREIGN KEY (`position_id`) REFERENCES `org_positions`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pos_ent_ent` FOREIGN KEY (`entitlement_id`) REFERENCES `irm_entitlements`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_pos_ent` (`position_id`, `entitlement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabelle: irm_user_entitlements (Ist-Zuweisungen der Benutzer)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_user_entitlements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `entitlement_id` INT UNSIGNED NOT NULL,
    `assignment_type` ENUM('position_based', 'direct_exception') NOT NULL DEFAULT 'position_based',
    `source_position_id` INT UNSIGNED NULL COMMENT 'Referenz falls aus Stelle geerbt',
    `ticket_id` INT UNSIGNED NULL COMMENT 'Referenz auf den Genehmigungs-Request',
    `status` ENUM('active', 'pending_provisioning', 'pending_revocation', 'revoked', 'expired') NOT NULL DEFAULT 'pending_provisioning',
    `valid_from` DATE NOT NULL,
    `valid_until` DATE NULL,
    `last_certified_at` TIMESTAMP NULL DEFAULT NULL,
    `last_certified_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_user_ent_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_user_ent_ent` FOREIGN KEY (`entitlement_id`) REFERENCES `irm_entitlements`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_user_ent_pos` FOREIGN KEY (`source_position_id`) REFERENCES `org_positions`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_user_ent_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_user_ent_certifier` FOREIGN KEY (`last_certified_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_user_ent_lookup` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabelle: irm_provisioning_queue (Asynchrone Provisioning-Queue)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_provisioning_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_entitlement_id` INT UNSIGNED NOT NULL,
    `action` ENUM('grant', 'revoke') NOT NULL,
    `status` ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `error_message` TEXT NULL,
    `scheduled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_prov_queue_ent` FOREIGN KEY (`user_entitlement_id`) REFERENCES `irm_user_entitlements`(`id`) ON DELETE CASCADE,
    INDEX `idx_prov_queue_status` (`status`, `scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Tabellen: Rezertifizierungs-Kampagnen & Items (Access Reviews)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_certification_campaigns` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `reviewer_id` INT UNSIGNED NOT NULL,
    `deadline` DATE NOT NULL,
    `status` ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_camp_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_camp_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `irm_certification_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `campaign_id` INT UNSIGNED NOT NULL,
    `user_entitlement_id` INT UNSIGNED NOT NULL,
    `decision` ENUM('pending', 'confirmed', 'revoked') NOT NULL DEFAULT 'pending',
    `comment` TEXT NULL,
    `decided_at` TIMESTAMP NULL DEFAULT NULL,
    `decided_by` INT UNSIGNED NULL,
    CONSTRAINT `fk_cert_item_camp` FOREIGN KEY (`campaign_id`) REFERENCES `irm_certification_campaigns`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cert_item_ent` FOREIGN KEY (`user_entitlement_id`) REFERENCES `irm_user_entitlements`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cert_item_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Berechtigungen (Permissions) & Rollen-Zuweisung
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('irm.admin', 'irm', 'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht'),
('irm.positions.manage', 'irm', 'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen'),
('irm.entitlements.manage', 'irm', 'Berechtigungen an CIs und Soll-Matrix verwalten'),
('irm.ci.manage_entitlements', 'irm', 'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben'),
('irm.certification.review', 'irm', 'Periodische Rezertifizierungen (Access Reviews) durchführen'),
('irm.fulfillment.process', 'irm', 'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten'),
('irm.team.view_rights', 'irm', 'Ist-Berechtigungen unterstellter Mitarbeiter einsehen'),
('irm.requests.approve_supervisor', 'irm', 'Disziplinarische Freigabe von Berechtigungsanträgen'),
('irm.catalog.request', 'irm', 'Berechtigungen über den Service-Katalog anfordern'),
('irm.audit.view', 'irm', 'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen'),
('irm.reports.export', 'irm', 'IRM-Berichte und Soll-Ist-Abweichungen exportieren')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- Admin erhält alle IRM-Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`module` = 'irm';

-- Teamlead (Führungskraft)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'irm.team.view_rights',
    'irm.requests.approve_supervisor',
    'irm.ci.manage_entitlements',
    'irm.certification.review',
    'irm.catalog.request'
);

-- Approver (Genehmiger)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'approver' AND p.`slug` IN (
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.catalog.request'
);

-- Agent (Bearbeiter / Berechtigungsmanager)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'irm.fulfillment.process',
    'irm.catalog.request'
);

-- Revisor (Prüfer)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN (
    'irm.catalog.request',
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.audit.view',
    'irm.reports.export'
);

-- Requester (Melder)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'requester' AND p.`slug` = 'irm.catalog.request';

-- ----------------------------------------------------------------------------
-- 10. Standard Service-Katalog-Leistung für Berechtigungsantrag
-- ----------------------------------------------------------------------------
INSERT INTO `service_catalog_items` (
    `slug`, `template_type`, `name`, `category`, `description`, `default_title_prefix`,
    `form_schema`, `default_impact`, `default_urgency`, `default_priority`, `requires_approval`, `is_public`, `sort_order`, `is_active`
) VALUES (
    'irm-access-request',
    'service_request',
    'Berechtigung anfordern',
    'Zugriff & Identität',
    'Standardisierter Antrag auf Anwendungskonten, Rollen oder Gruppenberechtigungen mit automatisierter Soll-Prüfung.',
    'Berechtigungsantrag: ',
    '[
        {"name": "ci_id", "label": "Anwendung / System (CI)", "type": "cmdb_ci", "required": true},
        {"name": "entitlement_id", "label": "Gewünschte Berechtigung", "type": "number", "required": true},
        {"name": "target_user_id", "label": "Berechtigungsempfänger (Benutzer-ID)", "type": "number", "required": true},
        {"name": "validity_type", "label": "Gültigkeitsdauer", "type": "select", "required": true, "options": ["permanent", "temporary"]},
        {"name": "valid_until", "label": "Befristet bis (Stichtag)", "type": "date", "required": false},
        {"name": "justification", "label": "Begründung des Zugriffs", "type": "textarea", "required": true}
    ]',
    'low',
    'medium',
    'p3_medium',
    1,
    1,
    20,
    1
)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `category` = VALUES(`category`),
    `description` = VALUES(`description`),
    `form_schema` = VALUES(`form_schema`);

SET FOREIGN_KEY_CHECKS = 1;
