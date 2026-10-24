-- ============================================================================
-- Migration: 028_complex_workflows_and_orchestration.sql (PostgreSQL)
-- Feature: 015 Phase 2 - Komplexe, parallele DAG-Workflows & Orchestrierung
-- ============================================================================

CREATE TABLE IF NOT EXISTS "ticket_workflow_steps" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "step_key" VARCHAR(50) NOT NULL,
    "name" VARCHAR(150) NOT NULL,
    "step_type" VARCHAR(30) NOT NULL DEFAULT 'approval',
    "status" VARCHAR(30) NOT NULL DEFAULT 'waiting',
    "depends_on" JSONB NULL,
    "is_visible_to_requester" BOOLEAN NOT NULL DEFAULT TRUE,
    "config" JSONB NULL,
    "linked_entity_type" VARCHAR(50) NULL,
    "linked_entity_id" INTEGER NULL,
    "error_message" TEXT NULL,
    "completed_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_wf_step_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_wf_step_ticket" ON "ticket_workflow_steps" ("ticket_id");
CREATE INDEX IF NOT EXISTS "idx_wf_step_status" ON "ticket_workflow_steps" ("status");
CREATE INDEX IF NOT EXISTS "idx_wf_step_key" ON "ticket_workflow_steps" ("ticket_id", "step_key");
CREATE INDEX IF NOT EXISTS "idx_wf_step_linked" ON "ticket_workflow_steps" ("linked_entity_type", "linked_entity_id");
