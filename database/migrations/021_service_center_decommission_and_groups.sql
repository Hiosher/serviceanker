-- ============================================================================
-- Migration: 021_service_center_decommission_and_groups.sql
-- Beschreibung: Außerbetriebnahme von Service-Centern und Unterstützung von
--               LDAP-Gruppen sowie benutzerdefinierten Gruppen als Bearbeiter
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung Tabelle service_centers: Felder für Außerbetriebnahme
-- ----------------------------------------------------------------------------
SET @col_decom_at_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_centers'
      AND column_name = 'decommissioned_at'
);
SET @sql_col_decom_at = IF(
    @col_decom_at_exists = 0,
    'ALTER TABLE `service_centers`
        ADD COLUMN `decommissioned_at` TIMESTAMP NULL DEFAULT NULL COMMENT \'Zeitpunkt der Außerbetriebnahme\' AFTER `is_active`,
        ADD COLUMN `decommissioned_by_user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT \'Benutzer, der die Außerbetriebnahme veranlasst hat\' AFTER `decommissioned_at`,
        ADD COLUMN `decommission_reason` VARCHAR(255) NULL DEFAULT NULL COMMENT \'Fachliche Begründung der Außerbetriebnahme\' AFTER `decommissioned_by_user_id`,
        ADD INDEX `idx_sc_decommissioned` (`decommissioned_at`),
        ADD CONSTRAINT `fk_sc_decommissioned_by` FOREIGN KEY (`decommissioned_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_decom_at FROM @sql_col_decom_at;
EXECUTE stmt_decom_at;
DEALLOCATE PREPARE stmt_decom_at;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: custom_groups (Benutzerdefinierte Gruppen / Teams)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `custom_groups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Technischer Bezeichner, z.B. 1st-level-support, workplace-team',
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename der Gruppe, z.B. 1st-Level Support',
    `description` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cg_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: custom_group_members (Mitgliederzuordnung für benutzerdefinierte Gruppen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `custom_group_members` (
    `group_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`group_id`, `user_id`),
    INDEX `idx_cgm_user` (`user_id`),
    CONSTRAINT `fk_cgm_group` FOREIGN KEY (`group_id`) REFERENCES `custom_groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cgm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_center_groups (Gruppenzuweisungen als Bearbeiter für Service-Center)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_center_groups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NOT NULL,
    `group_type` VARCHAR(20) NOT NULL COMMENT 'custom, ldap',
    `custom_group_id` INT UNSIGNED NULL COMMENT 'FK custom_groups.id bei group_type=custom',
    `ldap_group_name` VARCHAR(150) NULL COMMENT 'Name der LDAP-Gruppe bei group_type=ldap',
    `ldap_group_dn` VARCHAR(255) NULL COMMENT 'Optionaler Distinguished Name der LDAP-Gruppe',
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_scg_center_type` (`service_center_id`, `group_type`),
    INDEX `idx_scg_ldap_name` (`ldap_group_name`),
    UNIQUE KEY `uniq_sc_custom_grp` (`service_center_id`, `custom_group_id`),
    UNIQUE KEY `uniq_sc_ldap_grp` (`service_center_id`, `ldap_group_name`),
    CONSTRAINT `fk_scg_center` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_scg_custom_group` FOREIGN KEY (`custom_group_id`) REFERENCES `custom_groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Standard-Gruppen anlegen (Initial-Seeding)
-- ----------------------------------------------------------------------------
INSERT INTO `custom_groups` (`id`, `slug`, `name`, `description`, `is_active`)
VALUES
    (1, '1st-level-support', '1st-Level Support', 'Allgemeine Störungsannahme und Erstanalyse', 1),
    (2, 'workplace-infrastructure', 'Workplace & IT-Betrieb', 'Arbeitsplatzsysteme, Hardware und Plattforminfrastruktur', 1),
    (3, 'hr-operations', 'HR Operations', 'Personalbetreuung, Arbeitsverträge und Gehaltswesen', 1)
ON DUPLICATE KEY UPDATE
    `slug` = VALUES(`slug`),
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `is_active` = VALUES(`is_active`);

-- Mitglieder aus bestehenden Agents den Gruppen zuordnen
INSERT IGNORE INTO `custom_group_members` (`group_id`, `user_id`)
SELECT 1, u.`id`
FROM `users` u
JOIN `roles` r ON r.`id` = u.`role_id`
WHERE r.`slug` IN ('agent', 'teamlead');

-- Standard-Gruppen den Service-Centern zuweisen:
-- IT (1) erhält 1st-Level Support (Custom 1) und Workplace (Custom 2)
-- HR (3) erhält HR Operations (Custom 3)
INSERT IGNORE INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `ldap_group_name`)
VALUES
    (1, 'custom', 1, NULL),
    (1, 'custom', 2, NULL),
    (1, 'ldap', NULL, 'SG_IT_Support'),
    (3, 'custom', 3, NULL),
    (3, 'ldap', NULL, 'SG_HR_Specialists');

SET FOREIGN_KEY_CHECKS = 1;
