-- ============================================================================
-- Migration: 035_create_module_management_and_dual_control.sql (MySQL)
-- Feature: F-019 - Modulare Architektur & Modulverwaltung (Dual Control)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für Vier-Augen-Freigabeanträge von Modulstatus-Änderungen
CREATE TABLE IF NOT EXISTS `module_activation_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `module_key` VARCHAR(50) NOT NULL COMMENT 'z.B. ticketing, change_management, cmdb, irm',
    `requested_state` TINYINT(1) NOT NULL COMMENT '1 = aktivieren, 0 = deaktivieren',
    `reason` TEXT NOT NULL COMMENT 'Begründung für die Statusänderung',
    `requested_by_user_id` INT UNSIGNED NOT NULL COMMENT 'Antragsteller (Erstes Auge)',
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected',
    `reviewed_by_user_id` INT UNSIGNED NULL COMMENT 'Zweitprüfer (Zweites Auge)',
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitpunkt der Entscheidung',
    `review_comment` TEXT NULL COMMENT 'Prüfvermerk des Zweitprüfers',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mar_status` (`status`),
    INDEX `idx_mar_module` (`module_key`),
    INDEX `idx_mar_requester` (`requested_by_user_id`),
    CONSTRAINT `fk_mar_requester` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_mar_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Initiale Standardwerte in system_settings sicherstellen (alle Module standardmäßig aktiv)
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES 
    ('module.ticketing.enabled', '1', 'Incident- und Service-Request-Management'),
    ('module.change_management.enabled', '1', 'Enterprise Change Management'),
    ('module.cmdb.enabled', '1', 'Configuration Management Database & Inventar'),
    ('module.irm.enabled', '1', 'Identity & Rights Management'),
    ('module.knowledge_base.enabled', '1', 'Wissensdatenbank und FAQ'),
    ('module.reporting_csat.enabled', '1', 'Kennzahlen, Berichte und CSAT-Umfragen'),
    ('module.status_page.enabled', '1', 'Systemstatus und Dienstverfügbarkeit')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 3. Berechtigung: system.modules.manage
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES ('system.modules.manage', 'admin', 'Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` = 'system.modules.manage';

SET FOREIGN_KEY_CHECKS = 1;
