-- ============================================================================
-- Migration: 046_create_user_notification_preferences.sql (MySQL)
-- Feature: F-038 - Modulare Benachrichtigungs-Präferenzen (Modular Notification Preferences)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für benutzerspezifische Benachrichtigungs-Präferenzen
CREATE TABLE IF NOT EXISTS `user_notification_preferences` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `event_key` VARCHAR(64) NOT NULL COMMENT 'z. B. ticket.assigned, approval.requested, sla.warning',
    `email_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = E-Mail aktiv, 0 = E-Mail stummgeschaltet',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_user_event` (`user_id`, `event_key`),
    INDEX `idx_unp_user` (`user_id`),
    CONSTRAINT `fk_unp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. RBAC-Berechtigung für Benachrichtigungs-Verwaltung registrieren
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('user.notifications.manage', 'admin', 'Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 3. Berechtigung allen ITIL-Standardrollen zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE p.`slug` = 'user.notifications.manage'
  AND r.`slug` IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor');

SET FOREIGN_KEY_CHECKS = 1;
