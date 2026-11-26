-- ============================================================================
-- Migration: 066_add_email_notification_templates.sql
-- Feature: F-068 - Bearbeitbare System-E-Mail-Vorlagen in der E-Mail-Administration
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `email_notification_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `template_key` VARCHAR(64) NOT NULL,
    `service_center_id` INT UNSIGNED NULL DEFAULT NULL,
    `scope_key` VARCHAR(80) NOT NULL,
    `subject_template` VARCHAR(255) NOT NULL,
    `body_template` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    UNIQUE KEY `uq_email_tpl_scope_key` (`scope_key`),
    KEY `idx_email_tpl_key_sc` (`template_key`, `service_center_id`),
    CONSTRAINT `fk_email_tpl_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_email_tpl_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
