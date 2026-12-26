-- ============================================================================
-- Migration: 094_add_ticket_auto_close.sql (PostgreSQL 14+)
-- Feature: F-112 - Automatisches Schließen gelöster Tickets (Gelöst -> Geschlossen)
--                  & automatische Wiedereröffnung bei Rückmeldung
-- ============================================================================

-- 1. Erweiterung der Tabelle tickets um Vorwarn-Zeitstempel & Per-Ticket-Ausnahme
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'auto_close_warning_sent_at'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "auto_close_warning_sent_at" TIMESTAMP NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'tickets'
          AND column_name = 'auto_close_exempt'
    ) THEN
        ALTER TABLE "tickets"
            ADD COLUMN "auto_close_exempt" SMALLINT NOT NULL DEFAULT 0;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_tickets_status_resolved_at" ON "tickets" ("status", "resolved_at");

-- 2. ticket_comments.author_id nullable machen für revisionssichere Systemkommentare
ALTER TABLE "ticket_comments" ALTER COLUMN "author_id" DROP NOT NULL;

-- 3. Standard-Konfiguration für Auto-Close in system_settings (idempotent)
INSERT INTO "system_settings" ("setting_key", "setting_value", "description") VALUES
('ticket.auto_close.enabled', '1', 'Automatisches Schließen gelöster Tickets aktiviert (0/1, F-112)'),
('ticket.auto_close.close_after_days', '7', 'Kalendertage nach Lösung bis zum automatischen Schließen (1-365, F-112)'),
('ticket.auto_close.enabled_types', '["incident","service_request"]', 'JSON-Liste der aktivierten Ticket-Typen für Auto-Close (F-112)'),
('ticket.auto_close.warning_enabled', '1', 'Einmalige Vorwarn-E-Mail vor dem automatischen Schließen aktiviert (0/1, F-112)'),
('ticket.auto_close.warning_days_before', '2', 'Kalendertage vor automatischer Schließung für Vorwarn-E-Mail (F-112)'),
('ticket.auto_close.send_closure_email', '1', 'Abschluss-E-Mail an Melder beim automatischen Schließen senden (0/1, F-112)'),
('ticket.auto_close.closure_comment', '', 'Optionaler benutzerdefinierter Systemkommentar beim automatischen Schließen (F-112)')
ON CONFLICT ("setting_key") DO NOTHING;
