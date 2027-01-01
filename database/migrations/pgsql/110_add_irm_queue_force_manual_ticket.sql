-- ============================================================================
-- Migration: 110_add_irm_queue_force_manual_ticket.sql (PostgreSQL 14+)
-- Beschreibung: Erzwungener manueller Provisionierungs-Auftrag an den
--               Berechtigungsmanager bei zugelassener Fachverantwortlichen-
--               Selbstvergabe (`irm_provisioning_queue.force_manual_ticket`
--               und `manual_ticket_reason`) (F-133)
-- ============================================================================

ALTER TABLE "irm_provisioning_queue"
    ADD COLUMN IF NOT EXISTS "force_manual_ticket" BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE "irm_provisioning_queue"
    ADD COLUMN IF NOT EXISTS "manual_ticket_reason" VARCHAR(100) NULL DEFAULT NULL;
