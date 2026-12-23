-- ============================================================================
-- Migration: 090_add_combined_certification_and_access_control.sql (PostgreSQL 14+)
-- Beschreibung: Dreiwertige CI-Berechtigungssystem-Klassifikation,
--               zweistufige Kombi-Rezertifizierung (Soll-Soll + Soll-Ist)
--               sowie Soll-Nacherfassung & Null-Soll-Dokumentation (F-106)
-- ============================================================================

-- 1. Erweiterung: configuration_items.access_control_status
ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "access_control_status" VARCHAR(20) NOT NULL DEFAULT 'unknown';

CREATE INDEX IF NOT EXISTS "idx_ci_access_control_status"
    ON "configuration_items" ("access_control_status");

UPDATE "configuration_items"
SET "access_control_status" = 'yes'
WHERE "access_control_status" = 'unknown'
  AND (
      "id" IN (SELECT DISTINCT "ci_id" FROM "irm_entitlements")
      OR "id" IN (SELECT DISTINCT "ci_id" FROM "irm_certification_schedules" WHERE "interval_type" <> 'none')
      OR "id" IN (SELECT DISTINCT "ci_id" FROM "irm_certification_campaigns")
      OR "id" IN (SELECT DISTINCT "ci_id" FROM "irm_target_system_snapshots")
  );

-- 2. Erweiterung: irm_certification_campaigns
ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "current_phase" VARCHAR(20) NOT NULL DEFAULT 'soll_soll';

ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "phase1_completed_at" TIMESTAMP NULL DEFAULT NULL;

ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "phase1_completed_by" INTEGER NULL DEFAULT NULL;

ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "zero_soll_justification" TEXT NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_camp_phase1_by') THEN
        ALTER TABLE "irm_certification_campaigns"
            ADD CONSTRAINT "fk_camp_phase1_by"
            FOREIGN KEY ("phase1_completed_by")
            REFERENCES "users"("id")
            ON DELETE SET NULL;
    END IF;
END $$;

UPDATE "irm_certification_campaigns"
SET "current_phase" = 'soll_ist'
WHERE "campaign_type" = 'soll_ist' AND "current_phase" = 'soll_soll';

-- 3. Erweiterung: irm_certification_items
ALTER TABLE "irm_certification_items"
    ADD COLUMN IF NOT EXISTS "review_phase" VARCHAR(20) NOT NULL DEFAULT 'soll_soll';

ALTER TABLE "irm_certification_items"
    ADD COLUMN IF NOT EXISTS "is_auto_resolved" SMALLINT NOT NULL DEFAULT 0;

ALTER TABLE "irm_certification_items"
    ADD COLUMN IF NOT EXISTS "is_captured_in_review" SMALLINT NOT NULL DEFAULT 0;

CREATE INDEX IF NOT EXISTS "idx_cert_items_camp_phase"
    ON "irm_certification_items" ("campaign_id", "review_phase");

UPDATE "irm_certification_items"
SET "review_phase" = 'soll_ist'
WHERE "review_phase" = 'soll_soll'
  AND "campaign_id" IN (
      SELECT "id" FROM "irm_certification_campaigns" WHERE "campaign_type" = 'soll_ist'
  );
