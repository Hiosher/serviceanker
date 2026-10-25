-- ============================================================================
-- Migration: 032_create_irm_target_system_imports_and_reconciliation.sql (MySQL)
-- Feature: 014 - Identity & Rights Management (IRM)
-- Erweiterung: Soll-Ist Rezertifizierung & Zielsystem-Importe (Snapshots & Vorlagen)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: irm_target_import_templates (Anwendungsspezifische Import-Vorlagen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_target_import_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NULL COMMENT 'Optionale Zuordnung zu einer Anwendung/CI',
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `delimiter` VARCHAR(5) NOT NULL DEFAULT ';',
    `user_mapping_field` ENUM('email', 'username', 'employee_id') NOT NULL DEFAULT 'email',
    `user_column_name` VARCHAR(100) NOT NULL DEFAULT 'email',
    `entitlement_mapping_field` ENUM('identifier', 'name') NOT NULL DEFAULT 'identifier',
    `entitlement_column_name` VARCHAR(100) NOT NULL DEFAULT 'entitlement',
    `account_name_column` VARCHAR(100) NULL,
    `account_status_column` VARCHAR(100) NULL,
    `valid_until_column` VARCHAR(100) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_targ_templ_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: irm_target_system_snapshots (Stichtagsbezogene Ist-Stand-Snapshots)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_target_system_snapshots` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `import_template_id` INT UNSIGNED NULL,
    `name` VARCHAR(150) NOT NULL,
    `imported_by` INT UNSIGNED NOT NULL,
    `snapshot_date` DATE NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `total_records` INT UNSIGNED NOT NULL DEFAULT 0,
    `matched_users_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `unmatched_users_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_targ_snap_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_targ_snap_templ` FOREIGN KEY (`import_template_id`) REFERENCES `irm_target_import_templates`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_targ_snap_user` FOREIGN KEY (`imported_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: irm_target_system_snapshot_items (Rohdaten & aufgelöste Zuordnungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `irm_target_system_snapshot_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `snapshot_id` INT UNSIGNED NOT NULL,
    `raw_user_identifier` VARCHAR(191) NOT NULL,
    `raw_entitlement_identifier` VARCHAR(191) NOT NULL,
    `raw_account_name` VARCHAR(191) NULL,
    `raw_account_status` VARCHAR(50) NULL,
    `raw_valid_until` VARCHAR(50) NULL,
    `matched_user_id` INT UNSIGNED NULL,
    `matched_entitlement_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_snap_item_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `irm_target_system_snapshots`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_snap_item_user` FOREIGN KEY (`matched_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_snap_item_ent` FOREIGN KEY (`matched_entitlement_id`) REFERENCES `irm_entitlements`(`id`) ON DELETE SET NULL,
    INDEX `idx_snap_item_lookup` (`snapshot_id`, `matched_user_id`, `matched_entitlement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: irm_certification_campaigns (Kampagnentyp & Snapshot-Verknüpfung)
-- ----------------------------------------------------------------------------
SET @col_camp_type_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'irm_certification_campaigns' 
      AND column_name = 'campaign_type'
);
SET @sql_camp_type = IF(
    @col_camp_type_exists = 0,
    'ALTER TABLE `irm_certification_campaigns` 
        ADD COLUMN `campaign_type` ENUM(\'soll_soll\', \'soll_ist\') NOT NULL DEFAULT \'soll_soll\' AFTER `status`,
        ADD COLUMN `target_snapshot_id` INT UNSIGNED NULL AFTER `campaign_type`,
        ADD CONSTRAINT `fk_camp_snapshot` FOREIGN KEY (`target_snapshot_id`) REFERENCES `irm_target_system_snapshots`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_camp_type FROM @sql_camp_type;
EXECUTE stmt_camp_type;
DEALLOCATE PREPARE stmt_camp_type;

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: irm_certification_items (Delta-Status, Identifikatoren & Aktionen)
-- ----------------------------------------------------------------------------
-- user_entitlement_id NULLable machen
ALTER TABLE `irm_certification_items` MODIFY COLUMN `user_entitlement_id` INT UNSIGNED NULL;

SET @col_cert_delta_exists = (
    SELECT COUNT(*) 
    FROM information_schema.columns 
    WHERE table_schema = DATABASE() 
      AND table_name = 'irm_certification_items' 
      AND column_name = 'delta_status'
);
SET @sql_cert_delta = IF(
    @col_cert_delta_exists = 0,
    'ALTER TABLE `irm_certification_items` 
        ADD COLUMN `snapshot_item_id` INT UNSIGNED NULL AFTER `user_entitlement_id`,
        ADD COLUMN `delta_status` ENUM(\'conform\', \'unauthorized\', \'missing\', \'orphan\') NOT NULL DEFAULT \'conform\' AFTER `snapshot_item_id`,
        ADD COLUMN `target_user_identifier` VARCHAR(191) NULL AFTER `delta_status`,
        ADD COLUMN `target_entitlement_identifier` VARCHAR(191) NULL AFTER `target_user_identifier`,
        ADD COLUMN `target_account_name` VARCHAR(191) NULL AFTER `target_entitlement_identifier`,
        ADD COLUMN `user_id` INT UNSIGNED NULL AFTER `target_account_name`,
        ADD COLUMN `entitlement_id` INT UNSIGNED NULL AFTER `user_id`,
        ADD COLUMN `regularized_user_entitlement_id` INT UNSIGNED NULL AFTER `decided_by`,
        ADD CONSTRAINT `fk_cert_item_snap_item` FOREIGN KEY (`snapshot_item_id`) REFERENCES `irm_target_system_snapshot_items`(`id`) ON DELETE SET NULL,
        ADD CONSTRAINT `fk_cert_item_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
        ADD CONSTRAINT `fk_cert_item_ent_ci` FOREIGN KEY (`entitlement_id`) REFERENCES `irm_entitlements`(`id`) ON DELETE SET NULL,
        ADD CONSTRAINT `fk_cert_item_reg_ue` FOREIGN KEY (`regularized_user_entitlement_id`) REFERENCES `irm_user_entitlements`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_cert_delta FROM @sql_cert_delta;
EXECUTE stmt_cert_delta;
DEALLOCATE PREPARE stmt_cert_delta;

-- Decision ENUM erweitern um regularized
ALTER TABLE `irm_certification_items` 
    MODIFY COLUMN `decision` ENUM('pending', 'confirmed', 'revoked', 'regularized') NOT NULL DEFAULT 'pending';

-- ----------------------------------------------------------------------------
-- 6. Berechtigung: irm.target_systems.import
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('irm.target_systems.import', 'irm', 'Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead') AND p.`slug` = 'irm.target_systems.import';

SET FOREIGN_KEY_CHECKS = 1;
