-- ============================================================================
-- Migration: 093_extend_contracts_documents_and_policies.sql
-- Feature: F-110 - Vertragsmanagement-Erweiterung: Optionale Kosten,
--                  Vertragsdokumente & Contract Health & Policies
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Optionale Kosten-Erfassung pro Vertrag (contracts.has_costs)
-- ----------------------------------------------------------------------------
SET @col_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'contracts' AND column_name = 'has_costs'
);
SET @sql = IF(
    @col_cnt = 0,
    'ALTER TABLE `contracts` ADD COLUMN `has_costs` TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = Vertrag enthält Kosten, 0 = kostenfrei/ohne direkte Kosten (F-110)'' AFTER `cost_center`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Einmaliger Bestandsdaten-Backfill: Verträge ohne Betrag initial als kostenfrei markieren
SET @backfill_sql = IF(
    @col_cnt = 0,
    'UPDATE `contracts` SET `has_costs` = 0 WHERE `cost_amount` IS NULL',
    'SELECT 1'
);
PREPARE stmt_bf FROM @backfill_sql; EXECUTE stmt_bf; DEALLOCATE PREPARE stmt_bf;

-- ----------------------------------------------------------------------------
-- 2. Kategorisierte Vertragsdokumente (contract_attachments)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contract_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_id` INT UNSIGNED NOT NULL,
    `uploaded_by_user_id` INT UNSIGNED NOT NULL,
    `document_category` VARCHAR(50) NOT NULL DEFAULT 'other' COMMENT 'main_contract, addendum, sla, avv_gdpr, toms_security, termination_confirmation, offer_pricing, other',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `stored_filename` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(120) NOT NULL,
    `file_size_bytes` INT UNSIGNED NOT NULL,
    `sha256_hash` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ca_contract_created` (`contract_id`, `created_at`),
    INDEX `idx_ca_contract_category` (`contract_id`, `document_category`),
    CONSTRAINT `fk_ca_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ca_user` FOREIGN KEY (`uploaded_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Contract Health & Policy Rules (contract_policy_rules)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contract_policy_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(64) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `severity` VARCHAR(20) NOT NULL DEFAULT 'warning' COMMENT 'info, warning, critical',
    `filter_contract_type` VARCHAR(64) NULL DEFAULT NULL,
    `rule_type` VARCHAR(64) NOT NULL COMMENT 'expired_while_active, cancellation_deadline_approaching, inactive_responsible_user, missing_document, decommissioned_asset_linked, missing_cost_amount, stale_contract_review, license_non_compliant, unlinked_contract',
    `parameters` TEXT NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `is_system` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cpr_active` (`is_active`),
    INDEX `idx_cpr_rule_type` (`rule_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Contract Health & Policy Violations (contract_policy_violations)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contract_policy_violations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_id` INT UNSIGNED NOT NULL,
    `contract_id` INT UNSIGNED NOT NULL,
    `violation_message` VARCHAR(500) NOT NULL,
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    INDEX `idx_cpv_contract_resolved` (`contract_id`, `resolved_at`),
    INDEX `idx_cpv_resolved` (`resolved_at`),
    CONSTRAINT `fk_ctrpv_rule` FOREIGN KEY (`rule_id`) REFERENCES `contract_policy_rules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ctrpv_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_ctrpv_rule_contract` (`rule_id`, `contract_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Standard-Policy-Regeln initial einfügen (9 aktive Systemregeln)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `contract_policy_rules` (
    `code`, `name`, `description`, `severity`, `filter_contract_type`, `rule_type`, `parameters`, `is_active`, `is_system`
) VALUES
(
    'CTR_EXPIRED_ACTIVE',
    'Abgelaufener Vertrag noch aktiv',
    'Prüft, ob ein aktiver Vertrag ein Enddatum in der Vergangenheit besitzt.',
    'critical',
    NULL,
    'expired_while_active',
    NULL,
    1,
    1
),
(
    'CTR_DEADLINE_CRITICAL',
    'Kritische oder verpasste Kündigungsfrist (<= 30 Tage)',
    'Prüft, ob der Kündigungsstichtag eines aktiven Vertrags überschritten ist oder in maximal 30 Tagen erreicht wird.',
    'warning',
    NULL,
    'cancellation_deadline_approaching',
    '{"max_days":30}',
    1,
    1
),
(
    'CTR_INACTIVE_OWNER',
    'Verantwortlicher Benutzer inaktiv',
    'Prüft, ob der zugeordnete Vertragsverantwortliche noch ein aktives Benutzerkonto besitzt.',
    'critical',
    NULL,
    'inactive_responsible_user',
    NULL,
    1,
    1
),
(
    'CTR_MISSING_MAIN_DOC',
    'Fehlendes Hauptvertrags-Dokument',
    'Prüft, ob für aktive Verträge mindestens ein Dokument der Kategorie Hauptvertrag hinterlegt ist.',
    'warning',
    NULL,
    'missing_document',
    '{"document_category":"main_contract"}',
    1,
    1
),
(
    'CTR_MISSING_AVV_SAAS',
    'Fehlende AVV / Datenschutzvereinbarung (SaaS)',
    'Prüft, ob für aktive SaaS-Abonnements ein Dokument der Kategorie AVV / Datenschutz hinterlegt ist.',
    'warning',
    'saas',
    'missing_document',
    '{"document_category":"avv_gdpr"}',
    1,
    1
),
(
    'CTR_DECOMMISSIONED_CI',
    'Ausgemustertes CMDB-Asset verknüpft',
    'Prüft, ob ein aktiver Vertrag noch mit einem ausgemusterten oder stillgelegten Configuration Item verknüpft ist.',
    'warning',
    NULL,
    'decommissioned_asset_linked',
    NULL,
    1,
    1
),
(
    'CTR_MISSING_COST_AMOUNT',
    'Fehlender Kostenbetrag bei kostenpflichtigem Vertrag',
    'Prüft, ob bei aktiven Verträgen mit aktivierter Kosten-Erfassung ein Kostenbetrag hinterlegt ist.',
    'info',
    NULL,
    'missing_cost_amount',
    NULL,
    1,
    1
),
(
    'CTR_STALE_REVIEW',
    'Vertrag lange ungeprüft (> 365 Tage)',
    'Prüft, ob ein aktiver Vertrag seit mehr als 365 Tagen nicht mehr aktualisiert oder geprüft wurde.',
    'info',
    NULL,
    'stale_contract_review',
    '{"max_days":365}',
    1,
    1
),
(
    'CTR_LICENSE_NON_COMPLIANT',
    'Verknüpfter Lizenzpool nicht konform',
    'Prüft, ob ein aktiver Vertrag mit einem überbuchten oder abgelaufenen Software-Lizenzpool verknüpft ist.',
    'critical',
    NULL,
    'license_non_compliant',
    NULL,
    1,
    1
);

-- ----------------------------------------------------------------------------
-- 6. Neue RBAC-Berechtigung: contract.policy_manage
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('contract.policy_manage', 'contract_and_license_management', 'Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'asset_manager')
  AND p.`slug` = 'contract.policy_manage';

SET FOREIGN_KEY_CHECKS = 1;
