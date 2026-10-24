-- ============================================================================
-- Migration: 005_enterprise_reporting_and_gdpr.sql
-- Beschreibung: Meilenstein 5 – Enterprise Reporting, Revisor-Prüfpfad & DSGVO
-- Enthält: Protokolltabelle für automatisierte DSGVO-Pseudonymisierungsläufe
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: gdpr_cleanup_logs (Protokollierung nächtlicher DSGVO-Bereinigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `gdpr_cleanup_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Zeitpunkt der Ausführung (UTC)',
    `retention_days` INT UNSIGNED NOT NULL DEFAULT 365 COMMENT 'Aufbewahrungsfrist in Tagen',
    `users_anonymized` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anzahl pseudonymisierter inaktiver Benutzer',
    `tickets_scrubbed` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anzahl bereinigter alter Ticket-Texte',
    `comments_scrubbed` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anzahl bereinigter Ticket-Kommentare',
    `attachments_deleted` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anzahl gelöschter physischer Dateianhänge',
    `status` VARCHAR(30) NOT NULL DEFAULT 'completed' COMMENT 'completed, failed, partial',
    `details` TEXT NULL COMMENT 'JSON oder Text-Zusammenfassung des Worker-Laufs',
    INDEX `idx_gdpr_exec` (`executed_at`),
    INDEX `idx_gdpr_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
