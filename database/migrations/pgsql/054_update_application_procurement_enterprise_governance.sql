-- ============================================================================
-- Migration: 054_update_application_procurement_enterprise_governance.sql
-- Feature: F-046 - Enterprise Governance für Anwendungsbeschaffung (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "completion_recipients_json" TEXT NULL,
    ADD COLUMN IF NOT EXISTS "sla_profile_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "sla_paused_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    ADD COLUMN IF NOT EXISTS "total_sla_pause_minutes" INTEGER NOT NULL DEFAULT 0;

ALTER TABLE "app_procurement_gate_instances"
    ADD COLUMN IF NOT EXISTS "required_approvals_count" INTEGER NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS "approvals_received_count" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "sla_target_minutes" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "sla_due_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    ADD COLUMN IF NOT EXISTS "is_adhoc" BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS "reopened_count" INTEGER NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "reopened_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    ADD COLUMN IF NOT EXISTS "reopened_by_user_id" INTEGER NULL;

CREATE TABLE IF NOT EXISTS "app_procurement_gate_votes" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "on_behalf_of_user_id" INTEGER NULL,
    "vote_status" VARCHAR(32) NOT NULL,
    "conditions_text" TEXT NULL,
    "decision_comment" TEXT NULL,
    "form_data_json" TEXT NULL,
    "ai_assisted" BOOLEAN NOT NULL DEFAULT FALSE,
    "ai_source_attachment_ids_json" TEXT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_vote_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_vote_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_vote_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_vote_deputy" FOREIGN KEY ("on_behalf_of_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS "app_procurement_clarifications" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NOT NULL,
    "requested_by_user_id" INTEGER NOT NULL,
    "target_user_id" INTEGER NULL,
    "question" TEXT NOT NULL,
    "due_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'open',
    "answer" TEXT NULL,
    "answered_by_user_id" INTEGER NULL,
    "answered_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
    "sla_pause_minutes" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_clar_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_clar_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_clar_req_user" FOREIGN KEY ("requested_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_clar_tgt_user" FOREIGN KEY ("target_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_clar_ans_user" FOREIGN KEY ("answered_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);

INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('procurement.gate.reopen',           'app_procurement', 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'),
    ('procurement.gate.adhoc',            'app_procurement', 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen'),
    ('procurement.clarification.request', 'app_procurement', 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('agent', 'approver', 'revisor') AND p."slug" = 'procurement.clarification.request'
ON CONFLICT DO NOTHING;
