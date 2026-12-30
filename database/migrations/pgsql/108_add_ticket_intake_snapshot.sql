-- ============================================================================
-- Migration 108 (PostgreSQL): Unveränderlicher Erfassungs-Snapshot für Störungen (F-127)
-- ============================================================================

ALTER TABLE "tickets"
    ADD COLUMN IF NOT EXISTS "intake_snapshot_json" TEXT NULL DEFAULT NULL;
