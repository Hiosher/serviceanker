-- ============================================================================
-- Migration: 076_add_center_transfer_notification_mode.sql (MySQL/MariaDB)
-- Feature: F-080 - Konfigurierbare Weiterleitungs-Benachrichtigungen je Service-Center
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_tnm = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mail_center_profiles' AND column_name = 'transfer_notification_mode');
SET @sql_tnm = IF(@col_tnm = 0, 'ALTER TABLE `mail_center_profiles` ADD COLUMN `transfer_notification_mode` VARCHAR(30) NOT NULL DEFAULT ''agents'' COMMENT ''Weiterleitungs-Benachrichtigung: agents | distribution_email | disabled'' AFTER `auto_reply_body_template`', 'SELECT 1');
PREPARE s1 FROM @sql_tnm; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @col_tne = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mail_center_profiles' AND column_name = 'transfer_notification_email');
SET @sql_tne = IF(@col_tne = 0, 'ALTER TABLE `mail_center_profiles` ADD COLUMN `transfer_notification_email` VARCHAR(191) NULL DEFAULT NULL COMMENT ''Optionale Verteiler-E-Mail bei Modus distribution_email'' AFTER `transfer_notification_mode`', 'SELECT 1');
PREPARE s2 FROM @sql_tne; EXECUTE s2; DEALLOCATE PREPARE s2;

-- Einmalige Übernahme bestehender service_centers.contact_email-Adressen als Verteiler-Adresse
SET @sql_mig_upd = IF(@col_tnm = 0, 'UPDATE `mail_center_profiles` mcp INNER JOIN `service_centers` sc ON sc.`id` = mcp.`service_center_id` SET mcp.`transfer_notification_mode` = ''distribution_email'', mcp.`transfer_notification_email` = TRIM(sc.`contact_email`) WHERE sc.`contact_email` IS NOT NULL AND TRIM(sc.`contact_email`) <> ''''', 'SELECT 1');
PREPARE s3 FROM @sql_mig_upd; EXECUTE s3; DEALLOCATE PREPARE s3;

SET @sql_mig_ins = IF(@col_tnm = 0, 'INSERT INTO `mail_center_profiles` (`service_center_id`, `auto_reply_enabled`, `transfer_notification_mode`, `transfer_notification_email`) SELECT sc.`id`, 1, ''distribution_email'', TRIM(sc.`contact_email`) FROM `service_centers` sc LEFT JOIN `mail_center_profiles` mcp ON mcp.`service_center_id` = sc.`id` WHERE mcp.`id` IS NULL AND sc.`contact_email` IS NOT NULL AND TRIM(sc.`contact_email`) <> ''''', 'SELECT 1');
PREPARE s4 FROM @sql_mig_ins; EXECUTE s4; DEALLOCATE PREPARE s4;

SET FOREIGN_KEY_CHECKS = 1;
