-- ============================================================================
-- Migration: 053_create_application_procurement_and_onboarding.sql (PostgreSQL)
-- Feature: F-046 - Anwendungsbeschaffung & Software-Onboarding
-- ============================================================================

CREATE TABLE IF NOT EXISTS "app_procurement_blueprints" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "slug" VARCHAR(100) NOT NULL UNIQUE,
    "description" TEXT NULL,
    "icon" VARCHAR(50) NOT NULL DEFAULT 'layers',
    "intake_form_schema_json" TEXT NOT NULL,
    "stages_definition_json" TEXT NOT NULL,
    "pdf_config_json" TEXT NULL,
    "default_service_center_id" INTEGER NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_by_user_id" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_bp_sc" FOREIGN KEY ("default_service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_bp_creator" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_proc_bp_active" ON "app_procurement_blueprints" ("is_active");

CREATE TABLE IF NOT EXISTS "app_procurement_requests" (
    "id" SERIAL PRIMARY KEY,
    "request_number" VARCHAR(32) NOT NULL UNIQUE,
    "blueprint_id" INTEGER NOT NULL,
    "title" VARCHAR(255) NOT NULL,
    "application_name" VARCHAR(180) NOT NULL,
    "vendor_name" VARCHAR(180) NOT NULL,
    "target_version" VARCHAR(64) NULL,
    "deployment_model" VARCHAR(32) NOT NULL DEFAULT 'saas',
    "status" VARCHAR(32) NOT NULL DEFAULT 'draft',
    "current_stage_key" VARCHAR(64) NULL,
    "requester_user_id" INTEGER NOT NULL,
    "business_owner_user_id" INTEGER NULL,
    "technical_owner_user_id" INTEGER NULL,
    "service_center_id" INTEGER NULL,
    "cost_center" VARCHAR(64) NULL,
    "estimated_users_count" INTEGER NULL,
    "estimated_one_time_cost" DECIMAL(12, 2) NULL,
    "estimated_annual_cost" DECIMAL(12, 2) NULL,
    "currency" VARCHAR(3) NOT NULL DEFAULT 'EUR',
    "intake_data_json" TEXT NOT NULL,
    "blueprint_snapshot_json" TEXT NOT NULL,
    "final_decision_summary" TEXT NULL,
    "compiled_conditions_text" TEXT NULL,
    "linked_cmdb_ci_id" INTEGER NULL,
    "linked_contract_id" INTEGER NULL,
    "linked_license_id" INTEGER NULL,
    "linked_change_ticket_id" INTEGER NULL,
    "completion_recipients_json" TEXT NULL,
    "sla_profile_id" INTEGER NULL,
    "sla_paused_at" TIMESTAMP NULL,
    "total_sla_pause_minutes" INTEGER NOT NULL DEFAULT 0,
    "final_pdf_storage_path" VARCHAR(512) NULL,
    "final_pdf_sha256" VARCHAR(64) NULL,
    "submitted_at" TIMESTAMP NULL,
    "completed_at" TIMESTAMP NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_req_bp" FOREIGN KEY ("blueprint_id") REFERENCES "app_procurement_blueprints" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_req_requester" FOREIGN KEY ("requester_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_req_bowner" FOREIGN KEY ("business_owner_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_towner" FOREIGN KEY ("technical_owner_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_ci" FOREIGN KEY ("linked_cmdb_ci_id") REFERENCES "configuration_items" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_contract" FOREIGN KEY ("linked_contract_id") REFERENCES "contracts" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_license" FOREIGN KEY ("linked_license_id") REFERENCES "software_licenses" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_change" FOREIGN KEY ("linked_change_ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_req_sla" FOREIGN KEY ("sla_profile_id") REFERENCES "sla_profiles" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_proc_req_status" ON "app_procurement_requests" ("status", "current_stage_key");
CREATE INDEX IF NOT EXISTS "idx_proc_req_app_name" ON "app_procurement_requests" ("application_name");
CREATE INDEX IF NOT EXISTS "idx_proc_req_requester" ON "app_procurement_requests" ("requester_user_id");

CREATE TABLE IF NOT EXISTS "app_procurement_gate_instances" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "stage_key" VARCHAR(64) NOT NULL,
    "stage_title" VARCHAR(150) NOT NULL,
    "stage_order" INTEGER NOT NULL DEFAULT 1,
    "gate_key" VARCHAR(64) NOT NULL,
    "gate_title" VARCHAR(150) NOT NULL,
    "gate_order" INTEGER NOT NULL DEFAULT 1,
    "depends_on_gate_keys_json" TEXT NULL,
    "assignee_type" VARCHAR(32) NOT NULL,
    "assignee_value" VARCHAR(150) NOT NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'pending',
    "required_approvals_count" INTEGER NOT NULL DEFAULT 1,
    "approvals_received_count" INTEGER NOT NULL DEFAULT 0,
    "sla_target_minutes" INTEGER NULL,
    "sla_due_at" TIMESTAMP NULL,
    "is_adhoc" SMALLINT NOT NULL DEFAULT 0,
    "reopened_count" INTEGER NOT NULL DEFAULT 0,
    "reopened_at" TIMESTAMP NULL,
    "reopened_by_user_id" INTEGER NULL,
    "form_schema_json" TEXT NULL,
    "form_data_json" TEXT NULL,
    "conditions_text" TEXT NULL,
    "decision_comment" TEXT NULL,
    "ai_assisted" SMALLINT NOT NULL DEFAULT 0,
    "ai_source_attachment_ids_json" TEXT NULL,
    "decided_by_user_id" INTEGER NULL,
    "on_behalf_of_user_id" INTEGER NULL,
    "activated_at" TIMESTAMP NULL,
    "decided_at" TIMESTAMP NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_gate_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_gate_decider" FOREIGN KEY ("decided_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_gate_deputy" FOREIGN KEY ("on_behalf_of_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_gate_reopener" FOREIGN KEY ("reopened_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "uq_proc_gate_key" UNIQUE ("procurement_id", "gate_key")
);

CREATE INDEX IF NOT EXISTS "idx_proc_gate_status" ON "app_procurement_gate_instances" ("procurement_id", "status");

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
    "ai_assisted" SMALLINT NOT NULL DEFAULT 0,
    "ai_source_attachment_ids_json" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_vote_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_vote_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_vote_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_vote_deputy" FOREIGN KEY ("on_behalf_of_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "uq_proc_gate_user_vote" UNIQUE ("gate_instance_id", "user_id")
);

CREATE INDEX IF NOT EXISTS "idx_proc_gate_vote_gate" ON "app_procurement_gate_votes" ("gate_instance_id");

CREATE TABLE IF NOT EXISTS "app_procurement_clarifications" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NOT NULL,
    "requested_by_user_id" INTEGER NOT NULL,
    "target_user_id" INTEGER NULL,
    "question" TEXT NOT NULL,
    "due_at" TIMESTAMP NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'open',
    "answer" TEXT NULL,
    "answered_by_user_id" INTEGER NULL,
    "answered_at" TIMESTAMP NULL,
    "sla_pause_minutes" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_clar_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_clar_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_clar_req_user" FOREIGN KEY ("requested_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_proc_clar_tgt_user" FOREIGN KEY ("target_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_clar_ans_user" FOREIGN KEY ("answered_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_proc_clar_status" ON "app_procurement_clarifications" ("procurement_id", "status");

CREATE TABLE IF NOT EXISTS "app_procurement_comments" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NULL,
    "user_id" INTEGER NOT NULL,
    "comment_type" VARCHAR(32) NOT NULL DEFAULT 'note',
    "is_internal" SMALLINT NOT NULL DEFAULT 0,
    "body" TEXT NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_comm_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_comm_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_comm_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS "app_procurement_attachments" (
    "id" SERIAL PRIMARY KEY,
    "procurement_id" INTEGER NOT NULL,
    "gate_instance_id" INTEGER NULL,
    "uploaded_by_user_id" INTEGER NOT NULL,
    "document_category" VARCHAR(64) NOT NULL DEFAULT 'general',
    "original_filename" VARCHAR(255) NOT NULL,
    "storage_path" VARCHAR(512) NOT NULL,
    "mime_type" VARCHAR(100) NOT NULL,
    "file_size_bytes" BIGINT NOT NULL,
    "sha256_hash" VARCHAR(64) NOT NULL,
    "extracted_text" TEXT NULL,
    "extraction_status" VARCHAR(32) NOT NULL DEFAULT 'none',
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_proc_att_req" FOREIGN KEY ("procurement_id") REFERENCES "app_procurement_requests" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_proc_att_gate" FOREIGN KEY ("gate_instance_id") REFERENCES "app_procurement_gate_instances" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_proc_att_user" FOREIGN KEY ("uploaded_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

INSERT INTO "ai_task_configurations"
    ("task_key", "is_enabled", "provider", "model_name", "temperature", "max_tokens", "timeout_seconds", "system_prompt")
VALUES
    ('procurement_doc_analysis', 1, 'ollama', 'mistral', 0.10, 1200, 8,
     'Du bist ein präziser IT-Governance-, Informationssicherheits- (ISB) und Datenschutz-Analyst. Analysiere die bereitgestellten Herstellerunterlagen (z. B. Produktdatenblätter, Angebote, TOMs, AVV, Zertifikate) ausschließlich anhand des übergebenen Formular-Schemas. Extrahiere nachweisbare Fakten für jedes angefragte Formularfeld inklusive kurzem Quellenbeleg (Zitat/Abschnitt) und weise auf fehlende oder kritische Angaben als Vorschlag für Betriebsauflagen hin. Antworte ausschließlich als valides JSON.')
ON CONFLICT ("task_key") DO NOTHING;

INSERT INTO "system_settings" ("setting_key", "setting_value") VALUES
    ('module.app_procurement.enabled', '1')
ON CONFLICT ("setting_key") DO NOTHING;

INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('procurement.create',           'app_procurement', 'Neue Anträge zur Anwendungsbeschaffung / Software-Einführung stellen'),
    ('procurement.view.all',         'app_procurement', 'Alle laufenden und abgeschlossenen Anwendungsbeschaffungen einsehen'),
    ('procurement.gate.decide',      'app_procurement', 'Zugewiesene Fach- und Sicherheits-Gates prüfen, Checklisten ausfüllen und freigeben'),
    ('procurement.manage',           'app_procurement', 'Anwendungsbeschaffungsverfahren steuern, Phasen verwalten und abschließen'),
    ('procurement.blueprint.manage', 'app_procurement', 'Prozess-Blueprints, Phasen, Prüf-Gates und Formulare im GUI-Designer konfigurieren'),
    ('procurement.gate.reopen',      'app_procurement', 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'),
    ('procurement.gate.adhoc',       'app_procurement', 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen'),
    ('procurement.clarification.request', 'app_procurement', 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen'),
    ('procurement.transition',       'app_procurement', '1-Klick Go-Live Transition nach CMDB, Vertrags-/Lizenzmanagement (SAM), IRM und Change Management ausführen'),
    ('procurement.pdf.export',       'app_procurement', 'Revisionssicheres PDF-Freigabe- und Compliance-Dossier generieren und herunterladen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide',
    'procurement.manage', 'procurement.blueprint.manage', 'procurement.transition', 'procurement.pdf.export',
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide',
    'procurement.manage', 'procurement.transition', 'procurement.pdf.export',
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide', 'procurement.pdf.export',
    'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'approver' AND p."slug" IN (
    'procurement.create', 'procurement.gate.decide', 'procurement.pdf.export',
    'procurement.clarification.request'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'requester' AND p."slug" IN ('procurement.create')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN ('procurement.view.all', 'procurement.pdf.export')
ON CONFLICT DO NOTHING;

