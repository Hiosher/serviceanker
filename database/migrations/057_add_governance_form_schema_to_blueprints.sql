-- ============================================================================
-- Migration: 057_add_governance_form_schema_to_blueprints.sql
-- Feature: F-046 - Formular-Baukasten für Schritt 2 (Verantwortlichkeiten, Mengengerüst & Budget)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

SET @col_bp_gov_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_blueprints' AND column_name = 'governance_form_schema_json'
);
SET @sql_bp_gov = IF(
    @col_bp_gov_exists = 0,
    'ALTER TABLE `app_procurement_blueprints` ADD COLUMN `governance_form_schema_json` LONGTEXT NULL COMMENT \'JSON-Formularschema für Schritt 2 (Verantwortlichkeiten, Mengengerüst & Budget / TCO)\' AFTER `intake_form_schema_json`',
    'SELECT 1'
);
PREPARE stmt_bp_gov FROM @sql_bp_gov;
EXECUTE stmt_bp_gov;
DEALLOCATE PREPARE stmt_bp_gov;

SET FOREIGN_KEY_CHECKS = 1;
