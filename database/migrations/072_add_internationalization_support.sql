-- ============================================================================
-- Migration 072: Internationalisierung (i18n) & Mehrsprachigkeit (F-074)
-- Ziel-DBMS: MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci, UTC)
-- ============================================================================

-- 1. Persönliche Sprachpräferenz pro Benutzerkonto (NULL = Instanz-Standard folgen)
SET @col_user_locale = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'locale'
);
SET @sql_user_locale = IF(
    @col_user_locale = 0,
    'ALTER TABLE `users` ADD COLUMN `locale` VARCHAR(10) NULL DEFAULT NULL COMMENT ''Bevorzugter Sprachcode (z.B. de, en); NULL = Instanz-Standard'' AFTER `phone`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_user_locale; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Sprach-Dimension für bearbeitbare System-E-Mail-Vorlagen (F-068 / F-074)
SET @col_tpl_locale = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'email_notification_templates' AND column_name = 'locale'
);
SET @sql_tpl_locale = IF(
    @col_tpl_locale = 0,
    'ALTER TABLE `email_notification_templates` ADD COLUMN `locale` VARCHAR(10) NOT NULL DEFAULT ''de'' COMMENT ''Sprachcode der Vorlage (z.B. de, en)'' AFTER `service_center_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_tpl_locale; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- scope_key-Spalte auf VARCHAR(96) erweitern (für Suffix ':{locale}')
ALTER TABLE `email_notification_templates`
    MODIFY COLUMN `scope_key` VARCHAR(96) NOT NULL;

-- Bestehende scope_key-Werte idempotent um ':{locale}' ergänzen
UPDATE `email_notification_templates`
SET `scope_key` = CONCAT('global:', `template_key`, ':', `locale`)
WHERE `service_center_id` IS NULL
  AND `scope_key` = CONCAT('global:', `template_key`);

UPDATE `email_notification_templates`
SET `scope_key` = CONCAT('sc:', `service_center_id`, ':', `template_key`, ':', `locale`)
WHERE `service_center_id` IS NOT NULL
  AND `scope_key` = CONCAT('sc:', `service_center_id`, ':', `template_key`);

SET @idx_tpl_locale = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'email_notification_templates' AND index_name = 'idx_email_tpl_key_sc_locale'
);
SET @sql_idx_tpl_locale = IF(
    @idx_tpl_locale = 0,
    'CREATE INDEX `idx_email_tpl_key_sc_locale` ON `email_notification_templates` (`template_key`, `service_center_id`, `locale`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_idx_tpl_locale; EXECUTE stmt; DEALLOCATE PREPARE stmt;
