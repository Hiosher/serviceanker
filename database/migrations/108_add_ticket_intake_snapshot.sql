-- ============================================================================
-- Migration 108: Unveränderlicher Erfassungs-Snapshot für Störungen (F-127)
-- ============================================================================
-- Speichert die ursprünglichen Angaben des Erfassers aus dem geführten
-- Störungsformular (Antworten auf die zwei objektiven Fragen, Einstiegsbereich,
-- Störungsvorlage, gewähltes CI und Melder-Standort zum Erfassungszeitpunkt)
-- als strukturiertes JSON am Ticket (`tickets.intake_snapshot_json`).
-- ============================================================================

SET @col_tickets_intake_snapshot_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'tickets'
      AND column_name = 'intake_snapshot_json'
);
SET @sql_tickets_intake_snapshot = IF(
    @col_tickets_intake_snapshot_exists = 0,
    'ALTER TABLE `tickets` ADD COLUMN `intake_snapshot_json` TEXT NULL DEFAULT NULL COMMENT ''Unveränderlicher Erfassungs-Snapshot aus der geführten Störungserfassung (F-127)'' AFTER `intake_area_id`',
    'SELECT 1'
);
PREPARE stmt_tickets_intake_snapshot FROM @sql_tickets_intake_snapshot;
EXECUTE stmt_tickets_intake_snapshot;
DEALLOCATE PREPARE stmt_tickets_intake_snapshot;
