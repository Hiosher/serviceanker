-- ============================================================================
-- Migration: 061_add_procurement_notifications_and_blueprint_recipients.sql
-- Feature: F-048 - Anwendungsbeschaffung E-Mail-Benachrichtigungsworkflow (MySQL)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_bp_notif_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'notification_recipients_json'
);
SET @sql_bp_notif = IF(
    @col_bp_notif_exists = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `notification_recipients_json` LONGTEXT NULL COMMENT \'JSON-Array zusätzlicher E-Mail-Empfänger / Verteiler (z. B. Einkauf, Controlling)\' AFTER `governance_form_schema_json`',
    'SELECT 1'
);
PREPARE stmt_bp_notif FROM @sql_bp_notif;
EXECUTE stmt_bp_notif;
DEALLOCATE PREPARE stmt_bp_notif;

SET FOREIGN_KEY_CHECKS = 1;
