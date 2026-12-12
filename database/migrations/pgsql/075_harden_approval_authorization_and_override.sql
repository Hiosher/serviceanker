-- ============================================================================
-- Migration: 075_harden_approval_authorization_and_override.sql (PostgreSQL)
-- Feature: F-079 - Härtung der Genehmigungsautorisierung & 4AP-Sonderrecht approval.override
-- ============================================================================

-- 1. Neue 4AP-Berechtigung `approval.override` (ab Werk keiner Rolle zugewiesen!)
INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control") VALUES
    ('approval.override', 'approval', 'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)', 1)
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description",
    "requires_dual_control" = 1;

-- 2. Revisionssichere Kennzeichnung von Override-Entscheidungen (`is_override`)
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "ticket_approval_votes" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "change_approvals" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "app_procurement_gate_votes" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "irm_certification_items" ADD COLUMN IF NOT EXISTS "is_override" SMALLINT NOT NULL DEFAULT 0;
