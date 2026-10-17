-- ============================================================================
-- Migration: 007_create_service_centers.sql
-- Beschreibung: Multi-Service-Center (IT, Orga, HR etc.), Agent-Zuordnung
--               und Ticket-Verschiebung für Enterprise Service Management (F-002)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_centers (Organisationseinheiten: IT, Orga, HR, etc.)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_centers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel, z.B. it, orga, hr, facility',
    `code_prefix` VARCHAR(10) NOT NULL DEFAULT 'IT' COMMENT 'Optionales Kürzel für Anzeigen/Filter',
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename, z.B. IT-Service, Organisation, Personal (HR)',
    `description` VARCHAR(255) NULL,
    `contact_email` VARCHAR(191) NULL COMMENT 'Gruppen-E-Mail für Eingangs-Ingest & Benachrichtigungen',
    `default_sla_profile_id` INT UNSIGNED NULL COMMENT 'Optionales abweichendes Standard-SLA-Profil des Centers',
    `is_confidential` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Strenge Sichtbarkeitssperre für fremde Agents (z.B. HR)',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sc_active` (`is_active`),
    CONSTRAINT `fk_sc_sla` FOREIGN KEY (`default_sla_profile_id`) REFERENCES `sla_profiles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_center_users (n:m Zuweisung von Agents/Teamleads)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_center_users` (
    `service_center_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Primäres Heimat-Service-Center des Agents',
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`service_center_id`, `user_id`),
    INDEX `idx_scu_user` (`user_id`),
    CONSTRAINT `fk_scu_center` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_scu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Initial-Seeding: Standard-Service-Center (IT, Orga, HR)
-- ----------------------------------------------------------------------------
INSERT INTO `service_centers` (`id`, `slug`, `code_prefix`, `name`, `description`, `contact_email`, `is_confidential`, `is_active`)
VALUES
    (1, 'it', 'IT', 'IT-Service', 'IT Support, Infrastruktur und Plattformbetrieb', 'it-service@serviceanker.local', 0, 1),
    (2, 'orga', 'ORGA', 'Organisation', 'Interne Organisation, Liegenschaften und Beschaffung', 'orga@serviceanker.local', 0, 1),
    (3, 'hr', 'HR', 'Personal (HR)', 'Personalwesen, Arbeitsverträge und vertrauliche Mitarbeiteranfragen', 'hr@serviceanker.local', 1, 1)
ON DUPLICATE KEY UPDATE
    `slug` = VALUES(`slug`),
    `code_prefix` = VALUES(`code_prefix`),
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `contact_email` = VALUES(`contact_email`),
    `is_confidential` = VALUES(`is_confidential`),
    `is_active` = VALUES(`is_active`);

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: service_catalog_items (Vorgegebenes Ziel-Service-Center pro Vorlage)
-- ----------------------------------------------------------------------------
SET @col_sci_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'default_service_center_id'
);
SET @sql_col_sci_sc = IF(
    @col_sci_sc_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `default_service_center_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`, ADD INDEX `idx_catalog_sc` (`default_service_center_id`), ADD CONSTRAINT `fk_catalog_sc` FOREIGN KEY (`default_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_sci_sc FROM @sql_col_sci_sc;
EXECUTE stmt_sci_sc;
DEALLOCATE PREPARE stmt_sci_sc;

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: routing_rules (Routing an ein Ziel-Service-Center)
-- ----------------------------------------------------------------------------
SET @col_rr_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'routing_rules'
      AND column_name = 'target_service_center_id'
);
SET @sql_col_rr_sc = IF(
    @col_rr_sc_exists = 0,
    'ALTER TABLE `routing_rules` ADD COLUMN `target_service_center_id` INT UNSIGNED NULL AFTER `match_catalog_slug`, ADD CONSTRAINT `fk_routing_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_rr_sc FROM @sql_col_rr_sc;
EXECUTE stmt_rr_sc;
DEALLOCATE PREPARE stmt_rr_sc;

-- ----------------------------------------------------------------------------
-- 6. Erweiterung: tickets (Zugeordnetes Service-Center pro Ticket)
-- ----------------------------------------------------------------------------
SET @col_t_sc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'tickets'
      AND column_name = 'service_center_id'
);
SET @sql_col_t_sc = IF(
    @col_t_sc_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `service_center_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `catalog_item_id`, ADD INDEX `idx_tickets_sc_status` (`service_center_id`, `status`), ADD CONSTRAINT `fk_tickets_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_t_sc FROM @sql_col_t_sc;
EXECUTE stmt_t_sc;
DEALLOCATE PREPARE stmt_t_sc;

-- ----------------------------------------------------------------------------
-- 7. Bestehende Agents & Teamleads dem IT-Service-Center (ID 1) zuordnen
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`)
SELECT 1, u.`id`, 1
FROM `users` u
JOIN `roles` r ON r.`id` = u.`role_id`
WHERE r.`slug` IN ('agent', 'teamlead', 'admin');

-- ----------------------------------------------------------------------------
-- 8. RBAC-Berechtigungen für Service-Center definieren & zuweisen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('service_center.manage',   'admin',  'Service-Center anlegen, bearbeiten und Agenten zuweisen'),
    ('ticket.transfer_center',  'ticket', 'Tickets an ein anderes Service-Center verschieben/übertragen'),
    ('service_center.view_all', 'audit',  'Systemweiter Lesezugriff auf alle Service-Center')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- service_center.manage an Admin zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` = 'service_center.manage';

-- ticket.transfer_center an Admin, Teamlead, Agent zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'agent') AND p.`slug` = 'ticket.transfer_center';

-- service_center.view_all an Admin und Revisor zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'revisor') AND p.`slug` = 'service_center.view_all';

SET FOREIGN_KEY_CHECKS = 1;
