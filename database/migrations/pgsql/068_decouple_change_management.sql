-- ============================================================================
-- Migration: 068_decouple_change_management.sql (PostgreSQL)
-- Feature: F-071 - Vollständige Herauslösung des Change Managements aus dem Ticketing
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Eigenständige Change-Vorlagen (change_templates)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "change_templates" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "slug" VARCHAR(100) NOT NULL UNIQUE,
    "category" VARCHAR(100) NOT NULL DEFAULT 'Allgemein',
    "description" TEXT NULL,
    "form_schema" JSONB NULL,
    "workflow_definition" JSONB NULL,
    "requires_approval" SMALLINT NOT NULL DEFAULT 1,
    "default_change_category" VARCHAR(30) NOT NULL DEFAULT 'update',
    "default_target_type" VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
    "default_deployment_type_id" INTEGER NULL DEFAULT NULL,
    "default_risk_level" VARCHAR(30) NOT NULL DEFAULT 'medium',
    "default_impact" VARCHAR(20) NOT NULL DEFAULT 'medium',
    "default_urgency" VARCHAR(20) NOT NULL DEFAULT 'medium',
    "default_rollback_template" TEXT NULL,
    "default_test_plan_template" TEXT NULL,
    "is_public" SMALLINT NOT NULL DEFAULT 0,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ct_deployment_type" FOREIGN KEY ("default_deployment_type_id") REFERENCES "change_deployment_types" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_ct_active_public" ON "change_templates" ("is_active", "is_public");

INSERT INTO "change_templates" (
    "name", "slug", "category", "description", "form_schema", "workflow_definition",
    "requires_approval", "default_change_category", "default_target_type",
    "default_risk_level", "default_impact", "default_urgency",
    "default_rollback_template", "default_test_plan_template", "is_public", "is_active"
) VALUES
    (
        'Routine-Serverwartung & Neustart',
        'change-routine-wartung',
        'Infrastruktur & Betrieb',
        'Vorautorisierter Standard-Change für geplante Routine-Wartungen und Systemneustarts im Wartungsfenster.',
        '[{"name":"maintenance_scope","label":"Wartungsumfang","type":"select","required":true,"options":["Geplanter Systemneustart","Zertifikatsrotation","Datenbank-Wartung","Speicherbereinigung"]}]'::jsonb,
        '[]'::jsonb,
        0, 'maintenance', 'cmdb_assets', 'low', 'low', 'low',
        'Dienste über Snapshot oder vorherige Konfiguration wiederherstellen und Zustand prüfen.',
        'Erreichbarkeit aller Dienste (Ping/HTTPS) sowie System-Logs nach Neustart prüfen.',
        0, 1
    ),
    (
        'Software-Rollout via Endpoint Management',
        'change-software-rollout',
        'Software & Clients',
        'Paketiertes Software-Release oder Anwendungs-Update über einen zentralen Ausbringungstyp.',
        '[{"name":"package_name","label":"Paketname & Version","type":"text","required":true},{"name":"pilot_tested","label":"Pilotgruppe erfolgreich getestet","type":"checkbox","required":true}]'::jsonb,
        '[{"step_key":"step_1","name":"Teamleiter-Freigabe","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]'::jsonb,
        1, 'release', 'deployment_type', 'medium', 'medium', 'medium',
        'Zuweisung der Paketgruppe im Endpoint Management aufheben und Vorversion aktivieren.',
        'Stichprobenprüfung der Installation auf Referenz-Clients und Kontrolle des Deployment-Berichts.',
        1, 1
    ),
    (
        'Kritischer Sicherheits-Notfallpatch',
        'change-security-notfallpatch',
        'IT-Sicherheit',
        'Kurzfristiges Einspielen sicherheitskritischer Patches (Zero-Day / aktive Schwachstelle) mit Fast-Track-Option.',
        '[{"name":"cve_reference","label":"CVE-Referenz / Sicherheitsbulletin","type":"text","required":true}]'::jsonb,
        '[{"step_key":"step_1","name":"Eil-Freigabe Teamleitung","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]'::jsonb,
        1, 'emergency_patch', 'cmdb_assets', 'critical', 'critical', 'critical',
        'VM-Snapshot vor Patch-Einspielung wiederherstellen bzw. Patch-Paket deinstallieren.',
        'Verifikation des Patch-Stands sowie Funktionstest der kritischen Kerndienste.',
        0, 1
    )
ON CONFLICT ("slug") DO UPDATE SET
    "name" = EXCLUDED."name",
    "description" = EXCLUDED."description",
    "default_change_category" = EXCLUDED."default_change_category",
    "default_target_type" = EXCLUDED."default_target_type",
    "default_risk_level" = EXCLUDED."default_risk_level",
    "default_rollback_template" = EXCLUDED."default_rollback_template",
    "default_test_plan_template" = EXCLUDED."default_test_plan_template";

-- ----------------------------------------------------------------------------
-- 2. Eigenständige Haupttabelle changes
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "changes" (
    "id" SERIAL PRIMARY KEY,
    "change_number" VARCHAR(40) NOT NULL UNIQUE,
    "template_id" INTEGER NULL DEFAULT NULL,
    "service_center_id" INTEGER NULL DEFAULT NULL,
    "requester_id" INTEGER NOT NULL,
    "assigned_user_id" INTEGER NULL DEFAULT NULL,
    "title" VARCHAR(255) NOT NULL,
    "description" TEXT NOT NULL,
    "change_category" VARCHAR(30) NOT NULL DEFAULT 'update',
    "target_type" VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
    "deployment_type_id" INTEGER NULL DEFAULT NULL,
    "risk_level" VARCHAR(30) NOT NULL DEFAULT 'medium',
    "impact" VARCHAR(20) NOT NULL DEFAULT 'medium',
    "urgency" VARCHAR(20) NOT NULL DEFAULT 'medium',
    "priority" VARCHAR(20) NOT NULL DEFAULT 'p3_medium',
    "change_phase" VARCHAR(30) NOT NULL DEFAULT 'submitted',
    "is_emergency_fast_track" SMALLINT NOT NULL DEFAULT 0,
    "emergency_justification" TEXT NULL DEFAULT NULL,
    "planned_start_at" TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    "planned_end_at" TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    "actual_start_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "actual_end_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "requires_downtime" SMALLINT NOT NULL DEFAULT 0,
    "estimated_downtime_minutes" INTEGER NOT NULL DEFAULT 0,
    "implementation_plan" TEXT NOT NULL,
    "rollback_plan" TEXT NOT NULL,
    "test_plan" TEXT NULL DEFAULT NULL,
    "communication_plan" TEXT NULL DEFAULT NULL,
    "custom_fields" JSONB NULL DEFAULT NULL,
    "publish_maintenance_window" SMALLINT NOT NULL DEFAULT 0,
    "monitored_service_id" INTEGER NULL DEFAULT NULL,
    "broadcast_id" INTEGER NULL DEFAULT NULL,
    "related_problem_id" INTEGER NULL DEFAULT NULL,
    "related_known_error_id" INTEGER NULL DEFAULT NULL,
    "pir_summary" TEXT NULL DEFAULT NULL,
    "outcome" VARCHAR(30) NULL DEFAULT NULL,
    "pir_completed_by_user_id" INTEGER NULL DEFAULT NULL,
    "pir_completed_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_chg_template" FOREIGN KEY ("template_id") REFERENCES "change_templates" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_service_center" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_requester" FOREIGN KEY ("requester_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_assignee" FOREIGN KEY ("assigned_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_deployment_type" FOREIGN KEY ("deployment_type_id") REFERENCES "change_deployment_types" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_monitored_service" FOREIGN KEY ("monitored_service_id") REFERENCES "monitored_services" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_broadcast" FOREIGN KEY ("broadcast_id") REFERENCES "service_incidents_broadcasts" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_problem" FOREIGN KEY ("related_problem_id") REFERENCES "problems" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_known_error" FOREIGN KEY ("related_known_error_id") REFERENCES "known_errors" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_chg_pir_user" FOREIGN KEY ("pir_completed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_chg_phase" ON "changes" ("change_phase");
CREATE INDEX IF NOT EXISTS "idx_chg_category" ON "changes" ("change_category");
CREATE INDEX IF NOT EXISTS "idx_chg_risk" ON "changes" ("risk_level");
CREATE INDEX IF NOT EXISTS "idx_chg_window" ON "changes" ("planned_start_at", "planned_end_at");
CREATE INDEX IF NOT EXISTS "idx_chg_requester" ON "changes" ("requester_id");
CREATE INDEX IF NOT EXISTS "idx_chg_assignee" ON "changes" ("assigned_user_id");
CREATE INDEX IF NOT EXISTS "idx_chg_service_center" ON "changes" ("service_center_id");
CREATE INDEX IF NOT EXISTS "idx_chg_deployment" ON "changes" ("deployment_type_id");

-- ----------------------------------------------------------------------------
-- 3. Verknüpfungs- & Kollaborationstabellen
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "change_asset_links" (
    "change_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("change_id", "ci_id"),
    CONSTRAINT "fk_cal_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_cal_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_cal_ci" ON "change_asset_links" ("ci_id");

CREATE TABLE IF NOT EXISTS "change_ticket_links" (
    "change_id" INTEGER NOT NULL,
    "ticket_id" INTEGER NOT NULL,
    "linked_by_user_id" INTEGER NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("change_id", "ticket_id"),
    CONSTRAINT "fk_ctl_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ctl_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ctl_user" FOREIGN KEY ("linked_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ctl_ticket" ON "change_ticket_links" ("ticket_id");

CREATE TABLE IF NOT EXISTS "change_comments" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "author_id" INTEGER NOT NULL,
    "body" TEXT NOT NULL,
    "is_internal" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cc_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_cc_author" FOREIGN KEY ("author_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_cc_change_created" ON "change_comments" ("change_id", "created_at");

CREATE TABLE IF NOT EXISTS "change_attachments" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "uploaded_by_user_id" INTEGER NOT NULL,
    "original_filename" VARCHAR(255) NOT NULL,
    "stored_filename" VARCHAR(255) NOT NULL,
    "mime_type" VARCHAR(120) NOT NULL,
    "file_size_bytes" BIGINT NOT NULL DEFAULT 0,
    "sha256_hash" CHAR(64) NOT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ca_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ca_uploader" FOREIGN KEY ("uploaded_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ca_change" ON "change_attachments" ("change_id");

CREATE TABLE IF NOT EXISTS "change_subtasks" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "title" VARCHAR(255) NOT NULL,
    "assigned_user_id" INTEGER NULL DEFAULT NULL,
    "is_completed" SMALLINT NOT NULL DEFAULT 0,
    "completed_by_user_id" INTEGER NULL DEFAULT NULL,
    "completed_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "sort_order" INTEGER NOT NULL DEFAULT 100,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cs_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_cs_assignee" FOREIGN KEY ("assigned_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_cs_completer" FOREIGN KEY ("completed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_cs_change" ON "change_subtasks" ("change_id", "sort_order");

-- ----------------------------------------------------------------------------
-- 4. CAB-Genehmigungen & DAG-Workflow-Schritte
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "change_approvals" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "step_order" INTEGER NOT NULL DEFAULT 1,
    "step_name" VARCHAR(150) NOT NULL,
    "approver_role" VARCHAR(60) NULL DEFAULT NULL,
    "approver_id" INTEGER NULL DEFAULT NULL,
    "approver_source" VARCHAR(40) NULL DEFAULT NULL,
    "approver_source_ref" VARCHAR(150) NULL DEFAULT NULL,
    "deputy_user_id" INTEGER NULL DEFAULT NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'pending',
    "decision_comment" TEXT NULL DEFAULT NULL,
    "decided_by_user_id" INTEGER NULL DEFAULT NULL,
    "decided_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cap_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_cap_approver" FOREIGN KEY ("approver_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_cap_deputy" FOREIGN KEY ("deputy_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_cap_decider" FOREIGN KEY ("decided_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_cap_change_status" ON "change_approvals" ("change_id", "status");
CREATE INDEX IF NOT EXISTS "idx_cap_approver" ON "change_approvals" ("approver_id", "status");

CREATE TABLE IF NOT EXISTS "change_workflow_steps" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "step_key" VARCHAR(60) NOT NULL,
    "name" VARCHAR(150) NOT NULL,
    "step_type" VARCHAR(30) NOT NULL DEFAULT 'approval',
    "depends_on" JSONB NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'waiting',
    "is_visible_to_requester" SMALLINT NOT NULL DEFAULT 1,
    "config" JSONB NULL,
    "linked_entity_type" VARCHAR(40) NULL DEFAULT NULL,
    "linked_entity_id" INTEGER NULL DEFAULT NULL,
    "started_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "completed_at" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uk_cws_change_key" UNIQUE ("change_id", "step_key"),
    CONSTRAINT "fk_cws_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_cws_change_status" ON "change_workflow_steps" ("change_id", "status");

-- ----------------------------------------------------------------------------
-- 5. Bidirektionale E-Mail-Kommunikation für Changes (change_emails)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "change_emails" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "comment_id" INTEGER NULL DEFAULT NULL,
    "direction" VARCHAR(20) NOT NULL DEFAULT 'outbound',
    "recipient_type" VARCHAR(30) NOT NULL DEFAULT 'third_party',
    "from_email" VARCHAR(255) NOT NULL,
    "to_email" VARCHAR(255) NOT NULL,
    "cc_emails" TEXT NULL DEFAULT NULL,
    "subject" VARCHAR(255) NOT NULL,
    "body_text" TEXT NOT NULL,
    "message_id" VARCHAR(255) NULL DEFAULT NULL,
    "in_reply_to" VARCHAR(255) NULL DEFAULT NULL,
    "references_header" TEXT NULL DEFAULT NULL,
    "sent_by_user_id" INTEGER NULL DEFAULT NULL,
    "mail_account_id" INTEGER NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ce_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ce_comment" FOREIGN KEY ("comment_id") REFERENCES "change_comments" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_ce_sender" FOREIGN KEY ("sent_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_ce_account" FOREIGN KEY ("mail_account_id") REFERENCES "mail_accounts" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ce_change_created" ON "change_emails" ("change_id", "created_at");
CREATE INDEX IF NOT EXISTS "idx_ce_message_id" ON "change_emails" ("message_id");

-- ----------------------------------------------------------------------------
-- 6. Modulübergreifende Referenzen auf changes.id umstellen (Clean Cut)
-- ----------------------------------------------------------------------------
ALTER TABLE "problems" DROP CONSTRAINT IF EXISTS "fk_problem_change";
ALTER TABLE "problems" DROP COLUMN IF EXISTS "change_ticket_id";
ALTER TABLE "problems" ADD COLUMN IF NOT EXISTS "change_id" INTEGER NULL DEFAULT NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_problem_change') THEN
        ALTER TABLE "problems" ADD CONSTRAINT "fk_problem_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

ALTER TABLE "app_procurement_requests" DROP CONSTRAINT IF EXISTS "fk_proc_req_change";
ALTER TABLE "app_procurement_requests" DROP COLUMN IF EXISTS "linked_change_ticket_id";
ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "linked_change_id" INTEGER NULL DEFAULT NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_proc_req_change') THEN
        ALTER TABLE "app_procurement_requests" ADD CONSTRAINT "fk_proc_req_change" FOREIGN KEY ("linked_change_id") REFERENCES "changes" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

UPDATE "ci_drifts" SET "change_id" = NULL WHERE "change_id" IS NOT NULL;
ALTER TABLE "ci_drifts" DROP CONSTRAINT IF EXISTS "fk_drift_change";
ALTER TABLE "ci_drifts" ADD CONSTRAINT "fk_drift_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE SET NULL ON UPDATE CASCADE;

DELETE FROM "ci_change_attributes";
ALTER TABLE "ci_change_attributes" DROP CONSTRAINT IF EXISTS "fk_cca_change";
ALTER TABLE "ci_change_attributes" ADD CONSTRAINT "fk_cca_change" FOREIGN KEY ("change_id") REFERENCES "changes" ("id") ON DELETE CASCADE ON UPDATE CASCADE;

DROP TABLE IF EXISTS "change_request_details";
DELETE FROM "service_catalog_items" WHERE "template_type" = 'change';

-- ----------------------------------------------------------------------------
-- 7. RBAC-Berechtigungen
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('change.edit', 'change', 'Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails'),
    ('change.approve', 'change', 'Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead')
  AND p."slug" IN ('change.edit', 'change.approve')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent'
  AND p."slug" = 'change.edit'
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'approver'
  AND p."slug" = 'change.approve'
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'requester'
  AND p."slug" = 'change.create'
ON CONFLICT DO NOTHING;
