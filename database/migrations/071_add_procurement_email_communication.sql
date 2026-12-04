-- ============================================================================
-- Migration 071: Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (F-072)
-- Ziel-DBMS: MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci, UTC)
-- ============================================================================

-- 1. Optionale Hersteller-Kontaktdaten an app_procurement_requests
SET @col_vcn = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'vendor_contact_name'
);
SET @sql_vcn = IF(
    @col_vcn = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `vendor_contact_name` VARCHAR(255) NULL DEFAULT NULL COMMENT ''Optionaler Ansprechpartner beim Hersteller/Lieferanten'' AFTER `vendor_name`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_vcn; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_vce = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_requests' AND column_name = 'vendor_contact_email'
);
SET @sql_vce = IF(
    @col_vce = 0,
    'ALTER TABLE `app_procurement_requests` ADD COLUMN `vendor_contact_email` VARCHAR(255) NULL DEFAULT NULL COMMENT ''Optionale E-Mail-Adresse des Hersteller-Kontakts'' AFTER `vendor_contact_name`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_vce; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. E-Mail-Korrespondenz-Tabelle für Beschaffungsakten (APP#)
CREATE TABLE IF NOT EXISTS `app_procurement_emails` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NULL DEFAULT NULL,
    `direction` VARCHAR(20) NOT NULL DEFAULT 'outbound' COMMENT 'outbound, inbound',
    `recipient_type` VARCHAR(30) NOT NULL DEFAULT 'third_party' COMMENT 'requester, third_party',
    `action_type` VARCHAR(20) NOT NULL DEFAULT 'compose' COMMENT 'compose, reply, forward, inbound',
    `from_email` VARCHAR(255) NOT NULL,
    `from_name` VARCHAR(255) NULL DEFAULT NULL,
    `to_email` VARCHAR(255) NOT NULL,
    `to_name` VARCHAR(255) NULL DEFAULT NULL,
    `cc_emails` TEXT NULL DEFAULT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body_text` MEDIUMTEXT NOT NULL,
    `message_id` VARCHAR(255) NULL DEFAULT NULL,
    `in_reply_to` VARCHAR(255) NULL DEFAULT NULL,
    `references_header` TEXT NULL DEFAULT NULL,
    `reply_to_email_id` INT UNSIGNED NULL DEFAULT NULL,
    `sent_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `mail_account_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    INDEX `idx_pe_proc_created` (`procurement_id`, `created_at`),
    INDEX `idx_pe_message_id` (`message_id`),
    INDEX `idx_pe_gate` (`gate_instance_id`),
    CONSTRAINT `fk_pe_procurement` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_pe_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_pe_sender` FOREIGN KEY (`sent_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_pe_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Verknüpfung importierter E-Mail-Anhänge in app_procurement_attachments
SET @col_att_pe = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_attachments' AND column_name = 'procurement_email_id'
);
SET @sql_att_pe = IF(
    @col_att_pe = 0,
    'ALTER TABLE `app_procurement_attachments` ADD COLUMN `procurement_email_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''Referenz auf eingehende Beschaffungs-E-Mail (F-072)'' AFTER `gate_instance_id`, ADD INDEX `idx_proc_att_email` (`procurement_email_id`), ADD CONSTRAINT `fk_proc_att_email` FOREIGN KEY (`procurement_email_id`) REFERENCES `app_procurement_emails` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt FROM @sql_att_pe; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. RBAC-Berechtigung procurement.email.send anlegen & Rollen zuweisen
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES (
    'procurement.email.send',
    'app_procurement',
    'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten'
)
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'agent', 'approver')
  AND p.`slug` = 'procurement.email.send';
