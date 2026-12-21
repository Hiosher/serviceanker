-- ============================================================================
-- Migration: 087_add_service_center_teamlead_scope.sql
-- Beschreibung: Service-Center-gebundene Teamlead-Steuerung (member_role)
--               für direkte Zuordnungen, SC-Gruppen und LDAP-Mappings (F-095)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. service_center_users.member_role ('agent' | 'lead')
-- ----------------------------------------------------------------------------
SET @col_scu_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_center_users'
      AND column_name = 'member_role'
);
SET @sql_scu_role = IF(
    @col_scu_role_exists = 0,
    'ALTER TABLE `service_center_users` ADD COLUMN `member_role` VARCHAR(20) NOT NULL DEFAULT ''agent'' COMMENT ''Rolle im Service-Center: agent | lead (F-095)'' AFTER `is_primary`, ADD INDEX `idx_scu_center_role` (`service_center_id`, `member_role`)',
    'SELECT 1'
);
PREPARE stmt_scu_role FROM @sql_scu_role;
EXECUTE stmt_scu_role;
DEALLOCATE PREPARE stmt_scu_role;

-- ----------------------------------------------------------------------------
-- 2. service_center_groups.member_role ('agent' | 'lead')
-- ----------------------------------------------------------------------------
SET @col_scg_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_center_groups'
      AND column_name = 'member_role'
);
SET @sql_scg_role = IF(
    @col_scg_role_exists = 0,
    'ALTER TABLE `service_center_groups` ADD COLUMN `member_role` VARCHAR(20) NOT NULL DEFAULT ''agent'' COMMENT ''Rolle der Gruppe im Service-Center: agent | lead (F-095)'' AFTER `ldap_group_dn`, ADD INDEX `idx_scg_center_role` (`service_center_id`, `member_role`)',
    'SELECT 1'
);
PREPARE stmt_scg_role FROM @sql_scg_role;
EXECUTE stmt_scg_role;
DEALLOCATE PREPARE stmt_scg_role;

-- ----------------------------------------------------------------------------
-- 3. ldap_group_mappings.target_member_role ('agent' | 'lead')
-- ----------------------------------------------------------------------------
SET @col_lgm_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'ldap_group_mappings'
      AND column_name = 'target_member_role'
);
SET @sql_lgm_role = IF(
    @col_lgm_role_exists = 0,
    'ALTER TABLE `ldap_group_mappings` ADD COLUMN `target_member_role` VARCHAR(20) NOT NULL DEFAULT ''agent'' COMMENT ''SC-Funktion bei Ziel-Service-Center: agent | lead (F-095)'' AFTER `target_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_lgm_role FROM @sql_lgm_role;
EXECUTE stmt_lgm_role;
DEALLOCATE PREPARE stmt_lgm_role;

-- ----------------------------------------------------------------------------
-- 4. Idempotente Bestandsdaten-Migration (Zero-Breakage Upgrade)
--    Bestehende Benutzer mit Rolle/Basistyp 'teamlead' werden in ihren bereits
--    zugeordneten Service-Centern initial als 'lead' übernommen.
-- ----------------------------------------------------------------------------
UPDATE `service_center_users` scu
INNER JOIN `users` u ON u.`id` = scu.`user_id`
INNER JOIN `roles` r ON r.`id` = u.`role_id`
SET scu.`member_role` = 'lead'
WHERE scu.`member_role` = 'agent'
  AND (r.`slug` = 'teamlead' OR r.`base_role` = 'teamlead');

UPDATE `ldap_group_mappings` lgm
INNER JOIN `roles` r ON r.`id` = lgm.`target_role_id`
SET lgm.`target_member_role` = 'lead'
WHERE lgm.`target_service_center_id` IS NOT NULL
  AND lgm.`target_member_role` = 'agent'
  AND (r.`slug` = 'teamlead' OR r.`base_role` = 'teamlead');
