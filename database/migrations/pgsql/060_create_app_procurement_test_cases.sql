-- ============================================================================
-- Migration: 060_create_app_procurement_test_cases.sql (PostgreSQL)
-- Feature: F-047 - Anwendungsbeschaffung Test- & Qualitätssicherungs-Dokumentation
-- ============================================================================

CREATE TABLE IF NOT EXISTS "app_procurement_test_cases" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NOT NULL,
    "sort_order" INTEGER NOT NULL DEFAULT 1,
    "test_case_title" VARCHAR(255) NOT NULL,
    "expected_behavior" TEXT NULL,
    "test_status" VARCHAR(32) NOT NULL DEFAULT 'pending',
    "actual_result" TEXT NULL,
    "executed_by_user_id" INTEGER NULL,
    "executed_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_tc_proc" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_tc_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_tc_exec" FOREIGN KEY ("executed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_tc_creator" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_proc_tc_gate_status" ON "app_procurement_test_cases" ("gate_instance_id", "test_status");
CREATE INDEX IF NOT EXISTS "idx_proc_tc_proc" ON "app_procurement_test_cases" ("procurement_id");

ALTER TABLE "app_procurement_attachments"
    ADD COLUMN IF NOT EXISTS "test_case_id" INTEGER NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_proc_att_tc') THEN
        ALTER TABLE "app_procurement_attachments"
            ADD CONSTRAINT "fk_proc_att_tc" FOREIGN KEY ("test_case_id") REFERENCES "app_procurement_test_cases" ("id") ON DELETE CASCADE;
    END IF;
END $$;
