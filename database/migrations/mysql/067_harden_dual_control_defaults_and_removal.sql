-- ============================================================================
-- Migration: 067_harden_dual_control_defaults_and_removal.sql
-- Feature: F-070 - Härtung des 4-Augen-Prinzips (Admin-Standardrechte & 4AP-Aufhebung)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Kritische Administrationsrechte standardmäßig mit 4AP vorbelegen
UPDATE `permissions`
SET `requires_dual_control` = 1
WHERE `slug` IN ('user.manage', 'role.manage', 'system.settings');

-- 2. role_id in permission_grant_requests für globale 4AP-Aufhebungsanträge nullable machen
ALTER TABLE `permission_grant_requests`
    MODIFY COLUMN `role_id` INT UNSIGNED NULL COMMENT 'Ziel-Rolle (NULL bei globaler 4AP-Konfigurationsänderung)';

SET FOREIGN_KEY_CHECKS = 1;
