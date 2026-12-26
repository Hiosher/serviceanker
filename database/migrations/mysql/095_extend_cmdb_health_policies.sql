-- ============================================================================
-- Migration: 095_extend_cmdb_health_policies.sql
-- Feature: F-113 - Konfigurierbare CMDB Health & Policies (Regel-Baukasten,
--                  erweiterte Prüftypen, Multi-CI-Typ-/Status-Filter & RBAC)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Schema-Erweiterung ci_policy_rules
-- ----------------------------------------------------------------------------
ALTER TABLE `ci_policy_rules`
    MODIFY COLUMN `code` VARCHAR(64) NOT NULL,
    MODIFY COLUMN `filter_ci_type` TEXT NULL COMMENT 'JSON-Array der CI-Typ-Filter (NULL = alle Typen, F-113)',
    MODIFY COLUMN `rule_type` VARCHAR(64) NOT NULL;

SET @col_status_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ci_policy_rules' AND column_name = 'filter_ci_status'
);
SET @sql_status = IF(
    @col_status_cnt = 0,
    'ALTER TABLE `ci_policy_rules` ADD COLUMN `filter_ci_status` VARCHAR(32) NULL DEFAULT NULL COMMENT ''Optionaler Status-Filter (operational, degraded, maintenance; decommissioned stets ausgeschlossen, F-113)'' AFTER `filter_ci_type`',
    'SELECT 1'
);
PREPARE stmt_status FROM @sql_status; EXECUTE stmt_status; DEALLOCATE PREPARE stmt_status;

SET @col_sys_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ci_policy_rules' AND column_name = 'is_system'
);
SET @sql_sys = IF(
    @col_sys_cnt = 0,
    'ALTER TABLE `ci_policy_rules` ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = vorinstallierte geschützte Systemregel (bearbeitbar & deaktivierbar, nicht löschbar, F-113)'' AFTER `is_active`',
    'SELECT 1'
);
PREPARE stmt_sys FROM @sql_sys; EXECUTE stmt_sys; DEALLOCATE PREPARE stmt_sys;

SET @col_upd_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ci_policy_rules' AND column_name = 'updated_at'
);
SET @sql_upd = IF(
    @col_upd_cnt = 0,
    'ALTER TABLE `ci_policy_rules` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`',
    'SELECT 1'
);
PREPARE stmt_upd FROM @sql_upd; EXECUTE stmt_upd; DEALLOCATE PREPARE stmt_upd;

SET @idx_rt_cnt = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'ci_policy_rules' AND index_name = 'idx_cpr_cmdb_rule_type'
);
SET @sql_idx_rt = IF(
    @idx_rt_cnt = 0,
    'ALTER TABLE `ci_policy_rules` ADD INDEX `idx_cpr_cmdb_rule_type` (`rule_type`)',
    'SELECT 1'
);
PREPARE stmt_idx_rt FROM @sql_idx_rt; EXECUTE stmt_idx_rt; DEALLOCATE PREPARE stmt_idx_rt;

-- ----------------------------------------------------------------------------
-- 2. Schema-Erweiterung ci_policy_violations
-- ----------------------------------------------------------------------------
ALTER TABLE `ci_policy_violations`
    MODIFY COLUMN `violation_message` VARCHAR(500) NOT NULL;

SET @idx_cpv_ci_res = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'ci_policy_violations' AND index_name = 'idx_ci_pv_ci_resolved'
);
SET @sql_idx_cpv_ci = IF(
    @idx_cpv_ci_res = 0,
    'ALTER TABLE `ci_policy_violations` ADD INDEX `idx_ci_pv_ci_resolved` (`ci_id`, `resolved_at`)',
    'SELECT 1'
);
PREPARE stmt_idx_cpv_ci FROM @sql_idx_cpv_ci; EXECUTE stmt_idx_cpv_ci; DEALLOCATE PREPARE stmt_idx_cpv_ci;

-- ----------------------------------------------------------------------------
-- 3. Bestehende 4 Standardregeln als Systemregeln markieren & RULE_CONTRACT-Alt-Bug beheben
-- ----------------------------------------------------------------------------
UPDATE `ci_policy_rules`
SET `is_system` = 1
WHERE `code` IN ('RULE_OWNER', 'RULE_RELATION', 'RULE_CONTRACT', 'RULE_STALE');

UPDATE `ci_policy_rules`
SET `filter_ci_type` = '["server","workstation","network"]',
    `filter_ci_status` = COALESCE(`filter_ci_status`, 'operational'),
    `description` = CASE
        WHEN `description` = 'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.'
        THEN 'Prüft, ob für produktive Server-, Workstation- oder Netzwerk-Assets ein aktiver Wartungs- oder Supportvertrag verknüpft ist.'
        ELSE `description`
    END
WHERE `code` = 'RULE_CONTRACT'
  AND `filter_ci_type` = 'hardware';

-- ----------------------------------------------------------------------------
-- 4. 6 neue geschützte Standardregeln (initial deaktiviert: is_active = 0)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `ci_policy_rules` (
    `code`, `name`, `description`, `severity`, `filter_ci_type`, `filter_ci_status`, `rule_type`, `parameters`, `is_active`, `is_system`
) VALUES
(
    'RULE_INACTIVE_OWNER',
    'Inaktiver Verantwortlicher oder unbesetzte Stelle',
    'Prüft, ob zugeordnete Verantwortliche (Tech-/Business-Owner, Berechtigungsmanager) noch aktiv sind und zugeordnete Stellen mindestens einen aktiven Stelleninhaber besitzen.',
    'critical',
    NULL,
    NULL,
    'inactive_owner',
    NULL,
    0,
    1
),
(
    'RULE_MISSING_ASSET_TAG',
    'Fehlende Inventarnummer (Asset-Tag)',
    'Prüft, ob für Server-, Workstation- oder Netzwerk-Assets eine Inventarnummer (Asset-Tag) hinterlegt ist.',
    'info',
    '["server","workstation","network"]',
    NULL,
    'missing_field',
    '{"field_key":"core:asset_tag"}',
    0,
    1
),
(
    'RULE_MISSING_BASELINE',
    'Fehlende freigegebene Baseline',
    'Prüft, ob ein produktives CI in mindestens einer genehmigten oder aktiven Configuration Baseline erfasst ist.',
    'warning',
    NULL,
    'operational',
    'missing_baseline',
    NULL,
    0,
    1
),
(
    'RULE_OPEN_DRIFT',
    'Offener Configuration Drift',
    'Prüft, ob für das CI unaufgelöste Konfigurationsabweichungen (Drifts) vorliegen.',
    'warning',
    NULL,
    NULL,
    'open_drift',
    '{"max_days":0}',
    0,
    1
),
(
    'RULE_UNKNOWN_ACCESS_CONTROL',
    'Ungeklärter Zugriffskontroll-Status',
    'Prüft, ob am CI bereits geklärt wurde, ob es ein Berechtigungssystem für die Rezertifizierung darstellt.',
    'warning',
    NULL,
    NULL,
    'unknown_access_control',
    NULL,
    0,
    1
),
(
    'RULE_EXPOSED_CRITICAL',
    'Exponiertes / hochkritisches CI ohne Mindest-Absicherung',
    'Prüft, ob exponierte CIs (Internet/DMZ) ab hoher Kritikalität über Verantwortlichen, freigegebene Baseline und geklärte Zugriffskontrolle verfügen.',
    'critical',
    NULL,
    'operational',
    'exposed_critical_ci',
    '{"min_criticality":"high","network_exposures":["internet_exposed","dmz"],"required_safeguards":["owner","baseline","access_control_classified"]}',
    0,
    1
);

-- ----------------------------------------------------------------------------
-- 5. RBAC: cmdb.policy_manage standardmäßig auch an teamlead & asset_manager vergeben
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'teamlead', 'asset_manager')
  AND p.`slug` = 'cmdb.policy_manage';

SET FOREIGN_KEY_CHECKS = 1;
