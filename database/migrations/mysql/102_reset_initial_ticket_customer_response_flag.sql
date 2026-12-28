-- ============================================================================
-- Migration: 102_reset_initial_ticket_customer_response_flag.sql (MySQL / MariaDB)
-- Bugfix zu F-024: Bereinigt fälschlich bei der Ticket-Erstanlage gesetzte
--                  Kundenantwort-Flags für Tickets ohne Kommentarverlauf.
-- ============================================================================

SET NAMES utf8mb4;

UPDATE `tickets`
SET `last_activity_is_requester` = 0,
    `last_activity_author_name` = NULL
WHERE `last_activity_is_requester` = 1
  AND (`version` <= 1 OR `status` IN ('new', 'assigned'))
  AND NOT EXISTS (
      SELECT 1 FROM `ticket_comments` tc WHERE tc.`ticket_id` = `tickets`.`id`
  );
