-- ============================================================================
-- Migration: 094_add_ticket_auto_close.sql
-- Feature: F-112 - Automatisches Schließen gelöster Tickets (Gelöst -> Geschlossen)
--                  & automatische Wiedereröffnung bei Rückmeldung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung der Tabelle tickets um Vorwarn-Zeitstempel & Per-Ticket-Ausnahme
-- ----------------------------------------------------------------------------
SET @col_warn_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'auto_close_warning_sent_at'
);
SET @sql_warn = IF(
    @col_warn_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `auto_close_warning_sent_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''Zeitstempel der einmaligen Auto-Close-Vorwarnung (F-112)'' AFTER `closed_at`',
    'SELECT 1'
);
PREPARE stmt_warn FROM @sql_warn; EXECUTE stmt_warn; DEALLOCATE PREPARE stmt_warn;

SET @col_exempt_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND column_name = 'auto_close_exempt'
);
SET @sql_exempt = IF(
    @col_exempt_cnt = 0,
    'ALTER TABLE `tickets` ADD COLUMN `auto_close_exempt` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = Ticket dauerhaft vom automatischen Schließen ausgenommen (F-112)'' AFTER `auto_close_warning_sent_at`',
    'SELECT 1'
);
PREPARE stmt_exempt FROM @sql_exempt; EXECUTE stmt_exempt; DEALLOCATE PREPARE stmt_exempt;

SET @idx_res_cnt = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'tickets' AND index_name = 'idx_tickets_status_resolved_at'
);
SET @sql_idx_res = IF(
    @idx_res_cnt = 0,
    'ALTER TABLE `tickets` ADD INDEX `idx_tickets_status_resolved_at` (`status`, `resolved_at`)',
    'SELECT 1'
);
PREPARE stmt_idx_res FROM @sql_idx_res; EXECUTE stmt_idx_res; DEALLOCATE PREPARE stmt_idx_res;

-- ----------------------------------------------------------------------------
-- 2. ticket_comments.author_id nullable machen für revisionssichere Systemkommentare
-- ----------------------------------------------------------------------------
SET @tc_author_not_null = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'ticket_comments'
      AND column_name = 'author_id'
      AND is_nullable = 'NO'
);
SET @sql_tc_author = IF(
    @tc_author_not_null > 0,
    'ALTER TABLE `ticket_comments` MODIFY COLUMN `author_id` INT UNSIGNED NULL DEFAULT NULL COMMENT ''NULL = Automatischer Systemkommentar ohne Benutzerkonto (F-112)''',
    'SELECT 1'
);
PREPARE stmt_tc_author FROM @sql_tc_author; EXECUTE stmt_tc_author; DEALLOCATE PREPARE stmt_tc_author;

-- ----------------------------------------------------------------------------
-- 3. Standard-Konfiguration für Auto-Close in system_settings (idempotent)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('ticket.auto_close.enabled', '1', 'Automatisches Schließen gelöster Tickets aktiviert (0/1, F-112)'),
('ticket.auto_close.close_after_days', '7', 'Kalendertage nach Lösung bis zum automatischen Schließen (1-365, F-112)'),
('ticket.auto_close.enabled_types', '["incident","service_request"]', 'JSON-Liste der aktivierten Ticket-Typen für Auto-Close (F-112)'),
('ticket.auto_close.warning_enabled', '1', 'Einmalige Vorwarn-E-Mail vor dem automatischen Schließen aktiviert (0/1, F-112)'),
('ticket.auto_close.warning_days_before', '2', 'Kalendertage vor automatischer Schließung für Vorwarn-E-Mail (F-112)'),
('ticket.auto_close.send_closure_email', '1', 'Abschluss-E-Mail an Melder beim automatischen Schließen senden (0/1, F-112)'),
('ticket.auto_close.closure_comment', '', 'Optionaler benutzerdefinierter Systemkommentar beim automatischen Schließen (F-112)');

SET FOREIGN_KEY_CHECKS = 1;
