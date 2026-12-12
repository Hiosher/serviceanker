-- ============================================================================
-- Migration: 075_harden_approval_authorization_and_override.sql (MySQL/MariaDB)
-- Feature: F-079 - Härtung der Genehmigungsautorisierung & 4AP-Sonderrecht approval.override
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Neue 4AP-Berechtigung `approval.override` (ab Werk keiner Rolle zugewiesen!)
INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`) VALUES
    ('approval.override', 'approval', 'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)', 1)
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`),
    `requires_dual_control` = 1;

-- 2. Revisionssichere Kennzeichnung von Override-Entscheidungen (`is_override`) in allen 4 Genehmigungsbereichen
SET @col_ta_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approvals' AND column_name = 'is_override');
SET @sql_ta_ovr = IF(@col_ta_ovr = 0, 'ALTER TABLE `ticket_approvals` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `decided_by_user_id`', 'SELECT 1');
PREPARE s1 FROM @sql_ta_ovr; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @col_tav_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ticket_approval_votes' AND column_name = 'is_override');
SET @sql_tav_ovr = IF(@col_tav_ovr = 0, 'ALTER TABLE `ticket_approval_votes` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `deputy_type`', 'SELECT 1');
PREPARE s2 FROM @sql_tav_ovr; EXECUTE s2; DEALLOCATE PREPARE s2;

SET @col_ca_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'change_approvals' AND column_name = 'is_override');
SET @sql_ca_ovr = IF(@col_ca_ovr = 0, 'ALTER TABLE `change_approvals` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `decided_by_user_id`', 'SELECT 1');
PREPARE s3 FROM @sql_ca_ovr; EXECUTE s3; DEALLOCATE PREPARE s3;

SET @col_pgi_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_instances' AND column_name = 'is_override');
SET @sql_pgi_ovr = IF(@col_pgi_ovr = 0, 'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `on_behalf_of_user_id`', 'SELECT 1');
PREPARE s4 FROM @sql_pgi_ovr; EXECUTE s4; DEALLOCATE PREPARE s4;

SET @col_pgv_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_procurement_gate_votes' AND column_name = 'is_override');
SET @sql_pgv_ovr = IF(@col_pgv_ovr = 0, 'ALTER TABLE `app_procurement_gate_votes` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `on_behalf_of_user_id`', 'SELECT 1');
PREPARE s5 FROM @sql_pgv_ovr; EXECUTE s5; DEALLOCATE PREPARE s5;

SET @col_ici_ovr = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'irm_certification_items' AND column_name = 'is_override');
SET @sql_ici_ovr = IF(@col_ici_ovr = 0, 'ALTER TABLE `irm_certification_items` ADD COLUMN `is_override` TINYINT(1) NOT NULL DEFAULT 0 AFTER `decided_by`', 'SELECT 1');
PREPARE s6 FROM @sql_ici_ovr; EXECUTE s6; DEALLOCATE PREPARE s6;

SET FOREIGN_KEY_CHECKS = 1;
