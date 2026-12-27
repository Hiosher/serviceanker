-- ============================================================================
-- Migration: 098_add_service_center_users_source.sql
-- Sicherheitshärtung (SA-C01): Herkunftskennzeichnung (`manual` | `ldap` | `scim`)
-- für Service-Center-Mitgliedschaften zur fail-closed Gruppenentzugs-Synchronisation
-- ============================================================================

SET NAMES utf8mb4;

SET @col_scu_source_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'service_center_users' AND column_name = 'source'
);
SET @sql_scu_source = IF(
    @col_scu_source_cnt = 0,
    'ALTER TABLE `service_center_users` ADD COLUMN `source` VARCHAR(20) NOT NULL DEFAULT ''manual'' COMMENT ''Herkunft der Zuweisung: manual | ldap | scim (SA-C01)'' AFTER `member_role`, ADD INDEX `idx_scu_user_source` (`user_id`, `source`)',
    'SELECT 1'
);
PREPARE stmt_scu_source FROM @sql_scu_source;
EXECUTE stmt_scu_source;
DEALLOCATE PREPARE stmt_scu_source;
