-- ============================================================================
-- Migration: 089_create_irm_certification_schedules.sql (PostgreSQL 14+)
-- Beschreibung: Rezertifizierungs-Turnus an Anwendungen / CIs
--               (irm_certification_schedules) sowie Herkunftskennzeichnung,
--               Planungs-Stichtag und Abschlusszeitstempel an Kampagnen (F-105)
-- ============================================================================

-- 1. Erweiterung: irm_certification_campaigns
ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "trigger_source" VARCHAR(20) NOT NULL DEFAULT 'manual';

ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "scheduled_due_date" DATE NULL DEFAULT NULL;

ALTER TABLE "irm_certification_campaigns"
    ADD COLUMN IF NOT EXISTS "completed_at" TIMESTAMP NULL DEFAULT NULL;

-- 2. Tabelle: irm_certification_schedules
CREATE TABLE IF NOT EXISTS "irm_certification_schedules" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NOT NULL,
    "interval_type" VARCHAR(20) NOT NULL DEFAULT 'none',
    "campaign_type" VARCHAR(20) NOT NULL DEFAULT 'soll_soll',
    "next_due_date" DATE NULL DEFAULT NULL,
    "default_reviewer_id" INTEGER NULL DEFAULT NULL,
    "deadline_days_override" INTEGER NULL DEFAULT NULL,
    "auto_start_on_fresh_snapshot" SMALLINT NOT NULL DEFAULT 1,
    "last_completed_at" TIMESTAMP NULL DEFAULT NULL,
    "last_completed_campaign_id" INTEGER NULL DEFAULT NULL,
    "last_blocker_code" VARCHAR(60) NULL DEFAULT NULL,
    "last_blocker_message" TEXT NULL,
    "updated_by" INTEGER NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_irm_cert_sched_ci" UNIQUE ("ci_id"),
    CONSTRAINT "fk_irm_cert_sched_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_irm_cert_sched_reviewer" FOREIGN KEY ("default_reviewer_id") REFERENCES "users"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_irm_cert_sched_campaign" FOREIGN KEY ("last_completed_campaign_id") REFERENCES "irm_certification_campaigns"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_irm_cert_sched_updated_by" FOREIGN KEY ("updated_by") REFERENCES "users"("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_irm_cert_sched_due"
    ON "irm_certification_schedules" ("interval_type", "next_due_date");
