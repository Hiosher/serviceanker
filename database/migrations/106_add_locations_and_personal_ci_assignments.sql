-- ============================================================================
-- Migration: 106_add_locations_and_personal_ci_assignments.sql
-- Feature: F-126 - Hierarchische Standorte (Standort -> Gebäude -> Etage -> Raum),
--                  Benutzer-Standort & persönliche CI-Zuordnung mit Ausgabehistorie
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Neue Tabelle: locations (Hierarchischer Standortbaum)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `locations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED NULL DEFAULT NULL,
    `type` VARCHAR(20) NOT NULL COMMENT 'LocationType: site | building | floor | room',
    `name` VARCHAR(150) NOT NULL,
    `code` VARCHAR(50) NULL DEFAULT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 100,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_locations_parent` (`parent_id`),
    INDEX `idx_locations_type_active` (`type`, `is_active`),
    INDEX `idx_locations_sort` (`parent_id`, `sort_order`, `name`),
    CONSTRAINT `fk_locations_parent`
        FOREIGN KEY (`parent_id`) REFERENCES `locations` (`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: configuration_items um location_id und assigned_user_id
-- ----------------------------------------------------------------------------
SET @col_ci_location_id_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'location_id'
);
SET @sql_ci_location_id = IF(
    @col_ci_location_id_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `location_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Verknüpfter strukturierter Standort (F-126)'' AFTER `location`, ADD INDEX `idx_ci_location_id` (`location_id`), ADD CONSTRAINT `fk_ci_location_id` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_ci_location_id FROM @sql_ci_location_id;
EXECUTE stmt_ci_location_id;
DEALLOCATE PREPARE stmt_ci_location_id;

SET @col_ci_assigned_user_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'configuration_items'
      AND column_name = 'assigned_user_id'
);
SET @sql_ci_assigned_user = IF(
    @col_ci_assigned_user_exists = 0,
    'ALTER TABLE `configuration_items` ADD COLUMN `assigned_user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Persönlich zugewiesener Benutzer (F-126)'' AFTER `owner_id`, ADD INDEX `idx_ci_assigned_user_id` (`assigned_user_id`), ADD CONSTRAINT `fk_ci_assigned_user_id` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_ci_assigned_user FROM @sql_ci_assigned_user;
EXECUTE stmt_ci_assigned_user;
DEALLOCATE PREPARE stmt_ci_assigned_user;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: users um location_id (Arbeitsplatz- / Stamm-Standort)
-- ----------------------------------------------------------------------------
SET @col_user_location_id_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'users'
      AND column_name = 'location_id'
);
SET @sql_user_location_id = IF(
    @col_user_location_id_exists = 0,
    'ALTER TABLE `users` ADD COLUMN `location_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Verknüpfter Arbeitsplatz- / Stamm-Standort (F-126)'' AFTER `department`, ADD INDEX `idx_users_location_id` (`location_id`), ADD CONSTRAINT `fk_users_location_id` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_user_location_id FROM @sql_user_location_id;
EXECUTE stmt_user_location_id;
DEALLOCATE PREPARE stmt_user_location_id;

-- ----------------------------------------------------------------------------
-- 4. Neue Tabelle: ci_user_assignments (Ausgabehistorie am CI)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ci_user_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `user_display_name_snapshot` VARCHAR(200) NOT NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `unassigned_at` TIMESTAMP NULL DEFAULT NULL,
    `assigned_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `unassigned_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `assign_note` VARCHAR(500) NULL DEFAULT NULL,
    `return_note` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ci_assign_ci_active` (`ci_id`, `unassigned_at`),
    INDEX `idx_ci_assign_user_active` (`user_id`, `unassigned_at`),
    INDEX `idx_ci_assign_assigned_at` (`ci_id`, `assigned_at`),
    CONSTRAINT `fk_ci_assign_ci`
        FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_ci_assign_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL,
    CONSTRAINT `fk_ci_assign_assigned_by`
        FOREIGN KEY (`assigned_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL,
    CONSTRAINT `fk_ci_assign_unassigned_by`
        FOREIGN KEY (`unassigned_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: cmdb_type_templates um supports_personal_assignment
-- ----------------------------------------------------------------------------
SET @col_tpl_personal_assign_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'cmdb_type_templates'
      AND column_name = 'supports_personal_assignment'
);
SET @sql_tpl_personal_assign = IF(
    @col_tpl_personal_assign_exists = 0,
    'ALTER TABLE `cmdb_type_templates` ADD COLUMN `supports_personal_assignment` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Persönliche Geräte-Zuordnung im Formular hervorheben (F-126)'' AFTER `is_system`',
    'SELECT 1'
);
PREPARE stmt_tpl_personal_assign FROM @sql_tpl_personal_assign;
EXECUTE stmt_tpl_personal_assign;
DEALLOCATE PREPARE stmt_tpl_personal_assign;

UPDATE `cmdb_type_templates`
SET `supports_personal_assignment` = 1
WHERE `ci_type` = 'workstation';

-- ----------------------------------------------------------------------------
-- 6. Neue RBAC-Berechtigungen location.view & location.manage (idempotent)
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`)
SELECT 'location.view', 'location', 'Standorte, Gebäude, Etagen und Räume einsehen', 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `slug` = 'location.view'
);

INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`)
SELECT 'location.manage', 'location', 'Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen', 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `slug` = 'location.manage'
);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`slug` = 'location.view'
WHERE r.`slug` IN ('admin', 'teamlead', 'agent', 'asset_manager', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.`role_id` = r.`id` AND rp.`permission_id` = p.`id`
  );

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`slug` = 'location.manage'
WHERE r.`slug` IN ('admin', 'asset_manager')
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.`role_id` = r.`id` AND rp.`permission_id` = p.`id`
  );

SET FOREIGN_KEY_CHECKS = 1;
