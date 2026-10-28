-- ============================================================================
-- Migration: 039_add_is_sla_enabled_to_service_catalog_items.sql (MySQL)
-- Feature: F-029 - Optionale Deaktivierung von Fristen (SLA) auf Vorlagen-Ebene
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Spalte is_sla_enabled in service_catalog_items ergänzen
SET @col_sci_sla_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_catalog_items'
      AND column_name = 'is_sla_enabled'
);
SET @sql_col_sci_sla = IF(
    @col_sci_sla_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `is_sla_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 = Fristen & SLA-Berechnung aktiv, 0 = Fristfrei (keine SLA-Fristen)\' AFTER `is_csat_enabled`',
    'SELECT 1'
);
PREPARE stmt_col_sci_sla FROM @sql_col_sci_sla;
EXECUTE stmt_col_sci_sla;
DEALLOCATE PREPARE stmt_col_sci_sla;

-- 2. Spalte is_sla_exempt in tickets ergänzen
SET @col_t_sla_exempt_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'tickets'
      AND column_name = 'is_sla_exempt'
);
SET @sql_col_t_sla_exempt = IF(
    @col_t_sla_exempt_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `is_sla_exempt` TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'1 = Ticket ist explizit von Fristen/SLAs befreit\' AFTER `sla_breached_at`',
    'SELECT 1'
);
PREPARE stmt_col_t_sla_exempt FROM @sql_col_t_sla_exempt;
EXECUTE stmt_col_t_sla_exempt;
DEALLOCATE PREPARE stmt_col_t_sla_exempt;

-- 3. Index für SLA-Monitor & Abfragen
SET @idx_t_sla_mon_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'tickets'
      AND index_name = 'idx_tickets_sla_exempt'
);
SET @sql_idx_t_sla_mon = IF(
    @idx_t_sla_mon_exists = 0,
    'ALTER TABLE `tickets` ADD INDEX `idx_tickets_sla_exempt` (`is_sla_exempt`, `status`)',
    'SELECT 1'
);
PREPARE stmt_idx_t_sla_mon FROM @sql_idx_t_sla_mon;
EXECUTE stmt_idx_t_sla_mon;
DEALLOCATE PREPARE stmt_idx_t_sla_mon;

SET FOREIGN_KEY_CHECKS = 1;
