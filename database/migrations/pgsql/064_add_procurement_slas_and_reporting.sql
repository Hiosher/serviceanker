-- ============================================================================
-- Migration: 064_add_procurement_slas_and_reporting.sql (PostgreSQL)
-- Feature: F-053 - Procurement-SLAs, Stakeholder-Zeittracking & Reporting
-- ============================================================================

-- 1. app_procurement_blueprints
ALTER TABLE "app_procurement_blueprints"
    ADD COLUMN IF NOT EXISTS "target_completion_days" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "sla_profile_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "escalation_config" TEXT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_proc_bp_sla_profile') THEN
        ALTER TABLE "app_procurement_blueprints"
            ADD CONSTRAINT "fk_proc_bp_sla_profile" FOREIGN KEY ("sla_profile_id") REFERENCES "sla_profiles" ("id") ON DELETE SET NULL;
    END IF;
END $$;

-- 2. app_procurement_requests
ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "sla_target_days" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "sla_due_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    ADD COLUMN IF NOT EXISTS "total_applicant_wait_minutes" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "sla_escalation_level" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "last_sla_escalated_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL;

-- 3. app_procurement_gate_instances
ALTER TABLE "app_procurement_gate_instances"
    ADD COLUMN IF NOT EXISTS "target_duration_days" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "net_processing_minutes" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "escalation_level" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "last_escalated_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL;

-- 4. app_procurement_sla_pauses
CREATE TABLE IF NOT EXISTS "app_procurement_sla_pauses" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NULL,
    "pause_reason" VARCHAR(50) NOT NULL,
    "clarification_id" INTEGER NULL,
    "started_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL,
    "ended_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    "net_paused_minutes" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_pause_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_pause_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_proc_sla_pause" ON "app_procurement_sla_pauses" ("procurement_id", "gate_instance_id");

-- 5. RBAC Permission procurement.reporting
INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('procurement.reporting', 'app_procurement', 'Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen')
ON CONFLICT ("slug") DO UPDATE SET "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead') AND p."slug" = 'procurement.reporting'
ON CONFLICT DO NOTHING;
