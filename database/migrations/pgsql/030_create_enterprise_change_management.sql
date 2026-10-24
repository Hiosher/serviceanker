-- ============================================================================
-- Migration: 030_create_enterprise_change_management.sql (PostgreSQL)
-- Feature: 018 - Vollwertiges Change Management (Change Enablement):
--          Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender
-- ============================================================================

CREATE TABLE IF NOT EXISTS "change_deployment_types" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(60) NOT NULL UNIQUE,
    "name" VARCHAR(120) NOT NULL,
    "description" TEXT NULL,
    "icon" VARCHAR(50) NOT NULL DEFAULT 'layers',
    "default_risk_level" VARCHAR(30) NOT NULL DEFAULT 'medium',
    "requires_cab_by_default" SMALLINT NOT NULL DEFAULT 0,
    "sort_order" INTEGER NOT NULL DEFAULT 100,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_cdt_active_sort" ON "change_deployment_types" ("is_active", "sort_order");

INSERT INTO "change_deployment_types" ("slug", "name", "description", "icon", "default_risk_level", "requires_cab_by_default", "sort_order", "is_active")
VALUES
    ('intune-software', 'Softwareverteilung (Intune / SCCM)', 'Paketierte Client-Software, Updates oder Skripte über Endpoint Management ausrollen.', 'package', 'medium', 0, 10, 1),
    ('gpo', 'Gruppenrichtlinie (Active Directory GPO)', 'Änderung oder Neuanlage von Active Directory Gruppenrichtlinien.', 'sliders', 'medium', 1, 20, 1),
    ('cloud-m365', 'Cloud / Microsoft 365 Tenant', 'Tenant-weite Konfigurationsänderungen, Conditional Access oder Cloud-Dienste.', 'cloud', 'medium', 1, 30, 1),
    ('cicd-pipeline', 'CI/CD-Pipeline & Container-Deployment', 'Automatisiertes Anwendungs-Release über Git-Pipeline oder Kubernetes.', 'git-branch', 'low', 0, 40, 1),
    ('network-rollout', 'Netzwerk- & Infrastruktur-Rollout', 'Standortübergreifende VLAN-, Routing-, WLAN- oder Firewall-Richtlinien.', 'network', 'high', 1, 50, 1),
    ('manual-onsite', 'Manuelles Vor-Ort-Rollout', 'Manuelle Durchführung an Arbeitsplätzen oder Infrastruktur vor Ort.', 'tool', 'low', 0, 60, 1)
ON CONFLICT ("slug") DO UPDATE SET
    "name" = EXCLUDED."name",
    "description" = EXCLUDED."description",
    "icon" = EXCLUDED."icon",
    "default_risk_level" = EXCLUDED."default_risk_level",
    "requires_cab_by_default" = EXCLUDED."requires_cab_by_default",
    "sort_order" = EXCLUDED."sort_order";

ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_change_category" VARCHAR(30) NULL DEFAULT NULL;
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_target_type" VARCHAR(30) NULL DEFAULT NULL;
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_deployment_type_id" INTEGER NULL DEFAULT NULL;
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_risk_level" VARCHAR(30) NULL DEFAULT NULL;
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_rollback_template" TEXT NULL DEFAULT NULL;
ALTER TABLE "service_catalog_items" ADD COLUMN IF NOT EXISTS "default_test_plan_template" TEXT NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS "change_request_details" (
    "ticket_id" INTEGER NOT NULL PRIMARY KEY,
    "change_category" VARCHAR(30) NOT NULL DEFAULT 'update',
    "target_type" VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
    "deployment_type_id" INTEGER NULL DEFAULT NULL,
    "risk_level" VARCHAR(30) NOT NULL DEFAULT 'medium',
    "change_phase" VARCHAR(30) NOT NULL DEFAULT 'submitted',
    "is_emergency_fast_track" SMALLINT NOT NULL DEFAULT 0,
    "emergency_justification" TEXT NULL DEFAULT NULL,
    "planned_start_at" TIMESTAMP NOT NULL,
    "planned_end_at" TIMESTAMP NOT NULL,
    "actual_start_at" TIMESTAMP NULL DEFAULT NULL,
    "actual_end_at" TIMESTAMP NULL DEFAULT NULL,
    "requires_downtime" SMALLINT NOT NULL DEFAULT 0,
    "estimated_downtime_minutes" INTEGER NOT NULL DEFAULT 0,
    "implementation_plan" TEXT NOT NULL,
    "rollback_plan" TEXT NOT NULL,
    "test_plan" TEXT NULL DEFAULT NULL,
    "communication_plan" TEXT NULL DEFAULT NULL,
    "publish_maintenance_window" SMALLINT NOT NULL DEFAULT 0,
    "monitored_service_id" INTEGER NULL DEFAULT NULL,
    "broadcast_id" INTEGER NULL DEFAULT NULL,
    "related_problem_ticket_id" INTEGER NULL DEFAULT NULL,
    "related_known_error_id" INTEGER NULL DEFAULT NULL,
    "pir_summary" TEXT NULL DEFAULT NULL,
    "outcome" VARCHAR(30) NULL DEFAULT NULL,
    "pir_completed_by_user_id" INTEGER NULL DEFAULT NULL,
    "pir_completed_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_crd_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_deployment_type" FOREIGN KEY ("deployment_type_id") REFERENCES "change_deployment_types" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_monitored_service" FOREIGN KEY ("monitored_service_id") REFERENCES "monitored_services" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_broadcast" FOREIGN KEY ("broadcast_id") REFERENCES "service_incidents_broadcasts" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_problem_ticket" FOREIGN KEY ("related_problem_ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_known_error" FOREIGN KEY ("related_known_error_id") REFERENCES "known_errors" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_crd_pir_user" FOREIGN KEY ("pir_completed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_crd_category" ON "change_request_details" ("change_category");
CREATE INDEX IF NOT EXISTS "idx_crd_phase" ON "change_request_details" ("change_phase");
CREATE INDEX IF NOT EXISTS "idx_crd_window" ON "change_request_details" ("planned_start_at", "planned_end_at");
CREATE INDEX IF NOT EXISTS "idx_crd_deployment" ON "change_request_details" ("deployment_type_id");

INSERT INTO "service_catalog_items" (
    "name", "slug", "category", "template_type", "description", "form_schema",
    "requires_approval", "default_impact", "default_urgency", "is_active",
    "workflow_definition", "default_change_category", "default_target_type",
    "default_risk_level", "default_rollback_template", "default_test_plan_template"
)
VALUES
    (
        'Routine-Serverwartung & Neustart',
        'change-routine-wartung',
        'Infrastruktur & Betrieb',
        'change',
        'Vorautorisierter Standard-Change für geplante Routine-Wartungen und Systemneustarts im Wartungsfenster.',
        '[{"name":"maintenance_scope","label":"Wartungsumfang","type":"select","required":true,"options":["Geplanter Systemneustart","Zertifikatsrotation","Datenbank-Wartung","Speicherbereinigung"]}]',
        0, 'low', 'low', 1,
        '[]',
        'maintenance', 'cmdb_assets', 'low',
        'Dienste über Snapshot oder vorherige Konfiguration wiederherstellen und Zustand prüfen.',
        'Erreichbarkeit aller Dienste (Ping/HTTPS) sowie System-Logs nach Neustart prüfen.'
    ),
    (
        'Software-Rollout via Endpoint Management',
        'change-software-rollout',
        'Software & Clients',
        'change',
        'Paketiertes Software-Release oder Anwendungs-Update über einen zentralen Ausbringungstyp.',
        '[{"name":"package_name","label":"Paketname & Version","type":"text","required":true},{"name":"pilot_tested","label":"Pilotgruppe erfolgreich getestet","type":"checkbox","required":true}]',
        1, 'medium', 'medium', 1,
        '[{"step_key":"step_1","name":"Teamleiter-Freigabe","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        'release', 'deployment_type', 'medium',
        'Zuweisung der Paketgruppe im Endpoint Management aufheben und Vorversion aktivieren.',
        'Stichprobenprüfung der Installation auf Referenz-Clients und Kontrolle des Deployment-Berichts.'
    ),
    (
        'Kritischer Sicherheits-Notfallpatch',
        'change-security-notfallpatch',
        'IT-Sicherheit',
        'change',
        'Kurzfristiges Einspielen sicherheitskritischer Patches (Zero-Day / aktive Schwachstelle) mit Fast-Track-Option.',
        '[{"name":"cve_reference","label":"CVE-Referenz / Sicherheitsbulletin","type":"text","required":true}]',
        1, 'critical', 'critical', 1,
        '[{"step_key":"step_1","name":"Eil-Freigabe Teamleitung","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        'emergency_patch', 'cmdb_assets', 'critical',
        'VM-Snapshot vor Patch-Einspielung wiederherstellen bzw. Patch-Paket deinstallieren.',
        'Verifikation des Patch-Stands sowie Funktionstest der kritischen Kerndienste.'
    )
ON CONFLICT ("slug") DO UPDATE SET
    "name" = EXCLUDED."name",
    "template_type" = EXCLUDED."template_type",
    "default_change_category" = EXCLUDED."default_change_category",
    "default_target_type" = EXCLUDED."default_target_type",
    "default_risk_level" = EXCLUDED."default_risk_level",
    "default_rollback_template" = EXCLUDED."default_rollback_template",
    "default_test_plan_template" = EXCLUDED."default_test_plan_template";

INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('change.view', 'change', 'Zugriff auf Change-Übersicht, Change-Kalender und Change-Details'),
    ('change.create', 'change', 'Erstellen und Einreichen von Change Requests (RfC)'),
    ('change.implement', 'change', 'Durchführung, Phasenwechsel und Post-Implementation Review (PIR) von Changes'),
    ('change.manage', 'change', 'Verwaltung von Ausbringungstypen, Change-Vorlagen und Notfall-Eskalationen'),
    ('change.approve_emergency', 'change', 'Eil- und Nachtrags-Freigabe für Notfallpatches (Emergency Patches)')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead')
  AND p."slug" IN ('change.view', 'change.create', 'change.implement', 'change.manage', 'change.approve_emergency')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent'
  AND p."slug" IN ('change.view', 'change.create', 'change.implement')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'approver'
  AND p."slug" IN ('change.view', 'change.approve_emergency')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor'
  AND p."slug" IN ('change.view')
ON CONFLICT DO NOTHING;
