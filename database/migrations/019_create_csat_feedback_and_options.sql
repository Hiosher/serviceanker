-- ============================================================================
-- Migration: 019_create_csat_feedback_and_options.sql
-- Feature: [F-008] Customer Satisfaction (CSAT) & Service-Feedback-Loop
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle system_settings vorbereiten & Standardeinstellungen einpflegen
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
    `setting_value` TEXT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Spalte description in system_settings sicherstellen
SET @col_ss_desc_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'system_settings'
      AND column_name = 'description'
);
SET @sql_col_ss_desc = IF(
    @col_ss_desc_exists = 0,
    'ALTER TABLE `system_settings` ADD COLUMN `description` VARCHAR(255) NULL AFTER `setting_value`',
    'SELECT 1'
);
PREPARE stmt_col_ss_desc FROM @sql_col_ss_desc;
EXECUTE stmt_col_ss_desc;
DEALLOCATE PREPARE stmt_col_ss_desc;

-- Standardeinstellungen für CSAT (Standard: deaktiviert)
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES
    ('csat.enabled', '0', 'Globaler Hauptschalter für CSAT-Feedback-Umfragen (0 = deaktiviert, 1 = aktiviert)'),
    ('csat.token_validity_days', '7', 'Gültigkeitsdauer des Einmal-Feedback-Links in Tagen'),
    ('csat.cooldown_days', '14', 'Cooldown-Tage je Melder gegen Umfrage-Müdigkeit (0 = immer senden)'),
    ('csat.default_sample_rate', '100', 'Prozentuale Stichprobenquote berechtigter Tickets (1-100)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- 2. Erweiterung Service-Center (Standard: deaktiviert)
-- ----------------------------------------------------------------------------
SET @col_sc_csat_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_centers'
      AND column_name = 'is_csat_enabled'
);
SET @sql_col_sc_csat = IF(
    @col_sc_csat_exists = 0,
    'ALTER TABLE `service_centers` ADD COLUMN `is_csat_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'CSAT-Feedback für dieses Service-Center aktiv (Standard: 0 = deaktiviert)\' AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_col_sc_csat FROM @sql_col_sc_csat;
EXECUTE stmt_col_sc_csat;
DEALLOCATE PREPARE stmt_col_sc_csat;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung Service-Katalog / Vorlagen (Standard: deaktiviert)
-- ----------------------------------------------------------------------------
SET @col_sci_csat_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'is_csat_enabled'
);
SET @sql_col_sci_csat = IF(
    @col_sci_csat_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `is_csat_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'CSAT-Feedback für diese Katalog-Leistung aktiv (Standard: 0 = deaktiviert)\' AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_col_sci_csat FROM @sql_col_sci_csat;
EXECUTE stmt_col_sci_csat;
DEALLOCATE PREPARE stmt_col_sci_csat;

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für CSAT anlegen und Standardrollen zuweisen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('csat.manage', 'admin', 'CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten'),
    ('csat.view',   'audit', 'CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- csat.manage für Admin-Rolle
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` = 'csat.manage';

-- csat.view für Admin, Teamlead und Revisor
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'revisor') AND p.`slug` = 'csat.view';

-- ----------------------------------------------------------------------------
-- 5. Tabelle für Feedback-Datensätze
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_feedback` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL UNIQUE,
    `service_center_id` INT UNSIGNED NOT NULL,
    `catalog_item_id` INT UNSIGNED NULL COMMENT 'Zugeordnete Leistung zum Erhebungszeitpunkt',
    `agent_id` INT UNSIGNED NULL,
    `rating` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT '1 bis 5 Sterne (NULL vor Abgabe)',
    `comment` TEXT NULL COMMENT 'Optionales Freitext-Feedback',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 des Einmal-Tokens',
    `token_expires_at` TIMESTAMP NOT NULL,
    `submitted_at` TIMESTAMP NULL DEFAULT NULL,
    `ip_address_pseudonymized` VARCHAR(45) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_feedback_sc_rating` (`service_center_id`, `rating`),
    INDEX `idx_feedback_catalog_rating` (`catalog_item_id`, `rating`),
    INDEX `idx_feedback_agent` (`agent_id`),
    INDEX `idx_feedback_submitted_at` (`submitted_at`),
    CONSTRAINT `fk_tf_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_catalog` FOREIGN KEY (`catalog_item_id`) REFERENCES `service_catalog_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tf_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
