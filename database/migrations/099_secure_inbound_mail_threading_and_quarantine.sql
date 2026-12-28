-- ============================================================================
-- Migration: 099_secure_inbound_mail_threading_and_quarantine.sql
-- Feature: F-118 - Sicheres E-Mail-Thread-Matching, Mail-Auth-Prüfung &
--                  einheitliche Ingest-Quarantäne (H-01)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. mail_accounts: Konfigurierbare Authentication-Results-Prüfung & Authserv-ID
SET @col_ma_auth_mode = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_accounts' AND column_name = 'auth_check_mode'
);
SET @sql_ma_auth_mode = IF(
    @col_ma_auth_mode = 0,
    'ALTER TABLE `mail_accounts` ADD COLUMN `auth_check_mode` VARCHAR(20) NOT NULL DEFAULT ''off'' COMMENT ''Mail-Auth-Modus: off | soft | strict (F-118)'' AFTER `import_attachments`',
    'SELECT 1'
);
PREPARE stmt_ma_auth_mode FROM @sql_ma_auth_mode;
EXECUTE stmt_ma_auth_mode;
DEALLOCATE PREPARE stmt_ma_auth_mode;

SET @col_ma_authserv = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_accounts' AND column_name = 'trusted_authserv_id'
);
SET @sql_ma_authserv = IF(
    @col_ma_authserv = 0,
    'ALTER TABLE `mail_accounts` ADD COLUMN `trusted_authserv_id` VARCHAR(191) NULL DEFAULT NULL COMMENT ''Vertrauenswürdige Authentication-Results Authserv-ID (F-118)'' AFTER `auth_check_mode`',
    'SELECT 1'
);
PREPARE stmt_ma_authserv FROM @sql_ma_authserv;
EXECUTE stmt_ma_authserv;
DEALLOCATE PREPARE stmt_ma_authserv;

-- 2. mail_ingest_logs: Quarantäne-Status, Modul-Zuordnung & Payload-Retention
SET @col_mil_q_status = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_status'
);
SET @sql_mil_q_status = IF(
    @col_mil_q_status = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_status` VARCHAR(20) NULL DEFAULT NULL COMMENT ''pending | released | discarded | expired (F-118)'' AFTER `reprocessed_by_user_id`',
    'SELECT 1'
);
PREPARE stmt_mil_q_status FROM @sql_mil_q_status;
EXECUTE stmt_mil_q_status;
DEALLOCATE PREPARE stmt_mil_q_status;

SET @col_mil_q_reason = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_reason'
);
SET @sql_mil_q_reason = IF(
    @col_mil_q_reason = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_reason` VARCHAR(80) NULL DEFAULT NULL COMMENT ''Grund für Quarantäne-Einstellung (F-118)'' AFTER `quarantine_status`',
    'SELECT 1'
);
PREPARE stmt_mil_q_reason FROM @sql_mil_q_reason;
EXECUTE stmt_mil_q_reason;
DEALLOCATE PREPARE stmt_mil_q_reason;

SET @col_mil_ent_type = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_entity_type'
);
SET @sql_mil_ent_type = IF(
    @col_mil_ent_type = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `matched_entity_type` VARCHAR(30) NULL DEFAULT NULL COMMENT ''ticket | change | app_procurement (F-118)'' AFTER `quarantine_reason`',
    'SELECT 1'
);
PREPARE stmt_mil_ent_type FROM @sql_mil_ent_type;
EXECUTE stmt_mil_ent_type;
DEALLOCATE PREPARE stmt_mil_ent_type;

SET @col_mil_ent_id = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_entity_id'
);
SET @sql_mil_ent_id = IF(
    @col_mil_ent_id = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `matched_entity_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''ID des erkannten Zielvorgangs (F-118)'' AFTER `matched_entity_type`',
    'SELECT 1'
);
PREPARE stmt_mil_ent_id FROM @sql_mil_ent_id;
EXECUTE stmt_mil_ent_id;
DEALLOCATE PREPARE stmt_mil_ent_id;

SET @col_mil_matched_via = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'matched_via'
);
SET @sql_mil_matched_via = IF(
    @col_mil_matched_via = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `matched_via` VARCHAR(30) NULL DEFAULT NULL COMMENT ''in_reply_to | references | subject_tag | new_ticket (F-118)'' AFTER `matched_entity_id`',
    'SELECT 1'
);
PREPARE stmt_mil_matched_via FROM @sql_mil_matched_via;
EXECUTE stmt_mil_matched_via;
DEALLOCATE PREPARE stmt_mil_matched_via;

SET @col_mil_auth_st = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'auth_verification_status'
);
SET @sql_mil_auth_st = IF(
    @col_mil_auth_st = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `auth_verification_status` VARCHAR(30) NULL DEFAULT NULL COMMENT ''not_checked | pass | fail | missing | untrusted_serv (F-118)'' AFTER `matched_via`',
    'SELECT 1'
);
PREPARE stmt_mil_auth_st FROM @sql_mil_auth_st;
EXECUTE stmt_mil_auth_st;
DEALLOCATE PREPARE stmt_mil_auth_st;

SET @col_mil_body = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_body_text'
);
SET @sql_mil_body = IF(
    @col_mil_body = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_body_text` MEDIUMTEXT NULL DEFAULT NULL COMMENT ''Zwischengespeicherter Text-Body für Quarantäne-Freigabe (F-118)'' AFTER `auth_verification_status`',
    'SELECT 1'
);
PREPARE stmt_mil_body FROM @sql_mil_body;
EXECUTE stmt_mil_body;
DEALLOCATE PREPARE stmt_mil_body;

SET @col_mil_fname = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_from_name'
);
SET @sql_mil_fname = IF(
    @col_mil_fname = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_from_name` VARCHAR(255) NULL DEFAULT NULL AFTER `quarantine_body_text`',
    'SELECT 1'
);
PREPARE stmt_mil_fname FROM @sql_mil_fname;
EXECUTE stmt_mil_fname;
DEALLOCATE PREPARE stmt_mil_fname;

SET @col_mil_cc = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_cc_emails'
);
SET @sql_mil_cc = IF(
    @col_mil_cc = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_cc_emails` TEXT NULL DEFAULT NULL AFTER `quarantine_from_name`',
    'SELECT 1'
);
PREPARE stmt_mil_cc FROM @sql_mil_cc;
EXECUTE stmt_mil_cc;
DEALLOCATE PREPARE stmt_mil_cc;

SET @col_mil_exp = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_expires_at'
);
SET @sql_mil_exp = IF(
    @col_mil_exp = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_expires_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''Ablaufzeitpunkt für automatische Bereinigung in UTC (F-118)'' AFTER `quarantine_cc_emails`',
    'SELECT 1'
);
PREPARE stmt_mil_exp FROM @sql_mil_exp;
EXECUTE stmt_mil_exp;
DEALLOCATE PREPARE stmt_mil_exp;

SET @col_mil_purged = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND column_name = 'quarantine_purged_at'
);
SET @sql_mil_purged = IF(
    @col_mil_purged = 0,
    'ALTER TABLE `mail_ingest_logs` ADD COLUMN `quarantine_purged_at` TIMESTAMP NULL DEFAULT NULL AFTER `quarantine_expires_at`',
    'SELECT 1'
);
PREPARE stmt_mil_purged FROM @sql_mil_purged;
EXECUTE stmt_mil_purged;
DEALLOCATE PREPARE stmt_mil_purged;

SET @idx_mil_q = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'mail_ingest_logs' AND index_name = 'idx_mil_quarantine'
);
SET @sql_idx_mil_q = IF(
    @idx_mil_q = 0,
    'ALTER TABLE `mail_ingest_logs` ADD INDEX `idx_mil_quarantine` (`quarantine_status`, `quarantine_expires_at`)',
    'SELECT 1'
);
PREPARE stmt_idx_mil_q FROM @sql_idx_mil_q;
EXECUTE stmt_idx_mil_q;
DEALLOCATE PREPARE stmt_idx_mil_q;

-- 3. Neue Tabelle: mail_quarantine_attachments (Dateianhänge in Quarantäne außerhalb public/)
CREATE TABLE IF NOT EXISTS `mail_quarantine_attachments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ingest_log_id` BIGINT UNSIGNED NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `storage_filename` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `file_size_bytes` BIGINT UNSIGNED NOT NULL,
    `sha256_hash` VARCHAR(64) NOT NULL,
    `is_purged` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_mqa_ingest_log` (`ingest_log_id`, `is_purged`),
    CONSTRAINT `fk_mqa_ingest_log` FOREIGN KEY (`ingest_log_id`) REFERENCES `mail_ingest_logs` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. change_emails / app_procurement_emails / app_procurement_attachments: is_internal (F-118)
SET @col_ce_int = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'change_emails' AND column_name = 'is_internal'
);
SET @sql_ce_int = IF(
    @col_ce_int = 0,
    'ALTER TABLE `change_emails` ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Interne Dritt-Notiz (vor Meldern verborgen, F-118)'' AFTER `mail_account_id`, ADD INDEX `idx_ce_internal` (`change_id`, `is_internal`)',
    'SELECT 1'
);
PREPARE stmt_ce_int FROM @sql_ce_int;
EXECUTE stmt_ce_int;
DEALLOCATE PREPARE stmt_ce_int;

SET @col_pe_int = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_emails' AND column_name = 'is_internal'
);
SET @sql_pe_int = IF(
    @col_pe_int = 0,
    'ALTER TABLE `app_procurement_emails` ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Interne Dritt-Notiz (vor Antragstellern verborgen, F-118)'' AFTER `mail_account_id`, ADD INDEX `idx_pe_internal` (`procurement_id`, `is_internal`)',
    'SELECT 1'
);
PREPARE stmt_pe_int FROM @sql_pe_int;
EXECUTE stmt_pe_int;
DEALLOCATE PREPARE stmt_pe_int;

SET @col_pa_int = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_attachments' AND column_name = 'is_internal'
);
SET @sql_pa_int = IF(
    @col_pa_int = 0,
    'ALTER TABLE `app_procurement_attachments` ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Interner Dritt-Anhang ohne KI-Extraktion (F-118)'' AFTER `procurement_email_id`, ADD INDEX `idx_proc_att_internal` (`procurement_id`, `is_internal`)',
    'SELECT 1'
);
PREPARE stmt_pa_int FROM @sql_pa_int;
EXECUTE stmt_pa_int;
DEALLOCATE PREPARE stmt_pa_int;

-- 5. Standard-Aufbewahrungsfrist für Ingest-Quarantäne (30 Tage)
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES (
    'mail_quarantine_retention_days',
    '30',
    'Aufbewahrungsfrist in Tagen für zwischengespeicherte Quarantäne-E-Mails und -Anhänge (F-118)'
);

SET FOREIGN_KEY_CHECKS = 1;
