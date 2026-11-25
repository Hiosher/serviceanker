-- ============================================================================
-- Migration: 025_create_identity_and_rights_management_irm.sql
-- Feature: 014 - Identity & Rights Management (IRM / IGA)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: org_positions (Organisatorische Stellen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "org_positions" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "code" VARCHAR(50) NOT NULL UNIQUE,
    "description" TEXT NULL,
    "department" VARCHAR(100) NULL,
    "supervisor_position_id" INTEGER NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_org_pos_supervisor" FOREIGN KEY ("supervisor_position_id")
        REFERENCES "org_positions"("id") ON DELETE RESTRICT
);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: user_positions (Zuordnung Mitarbeiter <-> Stellen 1..n)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "user_positions" (
    "id" SERIAL PRIMARY KEY,
    "user_id" INTEGER NOT NULL,
    "position_id" INTEGER NOT NULL,
    "is_primary" SMALLINT NOT NULL DEFAULT 1,
    "valid_from" DATE NOT NULL,
    "valid_until" DATE NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_user_pos_user" FOREIGN KEY ("user_id") REFERENCES "users"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_user_pos_pos" FOREIGN KEY ("position_id") REFERENCES "org_positions"("id") ON DELETE RESTRICT,
    CONSTRAINT "uq_user_pos_period" UNIQUE ("user_id", "position_id", "valid_from")
);

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: configuration_items (Verantwortlichkeiten Fach & Berechtigungsmanager)
-- ----------------------------------------------------------------------------
ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "business_owner_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "access_manager_id" INTEGER NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_business_owner') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_business_owner" FOREIGN KEY ("business_owner_id") REFERENCES "users"("id") ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_access_manager') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_access_manager" FOREIGN KEY ("access_manager_id") REFERENCES "users"("id") ON DELETE SET NULL;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: irm_entitlements (Berechtigungen / Rollen an CIs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "irm_entitlements" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NOT NULL,
    "name" VARCHAR(150) NOT NULL,
    "identifier" VARCHAR(100) NOT NULL,
    "description" TEXT NULL,
    "risk_level" VARCHAR(20) NOT NULL DEFAULT 'low',
    "is_auto_provisionable" SMALLINT NOT NULL DEFAULT 0,
    "provisioning_type" VARCHAR(30) NOT NULL DEFAULT 'manual_ticket',
    "provisioning_target" VARCHAR(255) NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_entitlement_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE RESTRICT,
    CONSTRAINT "uq_ci_entitlement" UNIQUE ("ci_id", "identifier")
);

-- ----------------------------------------------------------------------------
-- 5. Tabelle: irm_position_entitlements (Sollkonzept: Stelle <-> Berechtigungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "irm_position_entitlements" (
    "id" SERIAL PRIMARY KEY,
    "position_id" INTEGER NOT NULL,
    "entitlement_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_pos_ent_pos" FOREIGN KEY ("position_id") REFERENCES "org_positions"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_pos_ent_ent" FOREIGN KEY ("entitlement_id") REFERENCES "irm_entitlements"("id") ON DELETE CASCADE,
    CONSTRAINT "uq_pos_ent" UNIQUE ("position_id", "entitlement_id")
);

-- ----------------------------------------------------------------------------
-- 6. Tabelle: irm_user_entitlements (Ist-Zuweisungen der Benutzer)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "irm_user_entitlements" (
    "id" SERIAL PRIMARY KEY,
    "user_id" INTEGER NOT NULL,
    "entitlement_id" INTEGER NOT NULL,
    "assignment_type" VARCHAR(30) NOT NULL DEFAULT 'position_based',
    "source_position_id" INTEGER NULL,
    "ticket_id" INTEGER NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'pending_provisioning',
    "valid_from" DATE NOT NULL,
    "valid_until" DATE NULL,
    "last_certified_at" TIMESTAMP NULL DEFAULT NULL,
    "last_certified_by" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_user_ent_user" FOREIGN KEY ("user_id") REFERENCES "users"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_user_ent_ent" FOREIGN KEY ("entitlement_id") REFERENCES "irm_entitlements"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_user_ent_pos" FOREIGN KEY ("source_position_id") REFERENCES "org_positions"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_user_ent_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets"("id") ON DELETE SET NULL,
    CONSTRAINT "fk_user_ent_certifier" FOREIGN KEY ("last_certified_by") REFERENCES "users"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_user_ent_lookup" ON "irm_user_entitlements" ("user_id", "status");

-- ----------------------------------------------------------------------------
-- 7. Tabelle: irm_provisioning_queue (Asynchrone Provisioning-Queue)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "irm_provisioning_queue" (
    "id" SERIAL PRIMARY KEY,
    "user_entitlement_id" INTEGER NOT NULL,
    "action" VARCHAR(20) NOT NULL,
    "status" VARCHAR(20) NOT NULL DEFAULT 'pending',
    "attempts" INTEGER NOT NULL DEFAULT 0,
    "error_message" TEXT NULL,
    "scheduled_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "processed_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_prov_queue_ent" FOREIGN KEY ("user_entitlement_id") REFERENCES "irm_user_entitlements"("id") ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_prov_queue_status" ON "irm_provisioning_queue" ("status", "scheduled_at");

-- ----------------------------------------------------------------------------
-- 8. Tabellen: Rezertifizierungs-Kampagnen & Items (Access Reviews)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "irm_certification_campaigns" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "reviewer_id" INTEGER NOT NULL,
    "deadline" DATE NOT NULL,
    "status" VARCHAR(20) NOT NULL DEFAULT 'active',
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_camp_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_camp_reviewer" FOREIGN KEY ("reviewer_id") REFERENCES "users"("id") ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS "irm_certification_items" (
    "id" SERIAL PRIMARY KEY,
    "campaign_id" INTEGER NOT NULL,
    "user_entitlement_id" INTEGER NOT NULL,
    "decision" VARCHAR(20) NOT NULL DEFAULT 'pending',
    "comment" TEXT NULL,
    "decided_at" TIMESTAMP NULL DEFAULT NULL,
    "decided_by" INTEGER NULL,
    CONSTRAINT "fk_cert_item_camp" FOREIGN KEY ("campaign_id") REFERENCES "irm_certification_campaigns"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cert_item_ent" FOREIGN KEY ("user_entitlement_id") REFERENCES "irm_user_entitlements"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cert_item_decided_by" FOREIGN KEY ("decided_by") REFERENCES "users"("id") ON DELETE SET NULL
);

-- ----------------------------------------------------------------------------
-- 9. Berechtigungen (Permissions) & Rollen-Zuweisung
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('irm.admin', 'irm', 'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht'),
    ('irm.positions.manage', 'irm', 'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen'),
    ('irm.entitlements.manage', 'irm', 'Berechtigungen an CIs und Soll-Matrix verwalten'),
    ('irm.ci.manage_entitlements', 'irm', 'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben'),
    ('irm.certification.review', 'irm', 'Periodische Rezertifizierungen (Access Reviews) durchführen'),
    ('irm.fulfillment.process', 'irm', 'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten'),
    ('irm.team.view_rights', 'irm', 'Ist-Berechtigungen unterstellter Mitarbeiter einsehen'),
    ('irm.requests.approve_supervisor', 'irm', 'Disziplinarische Freigabe von Berechtigungsanträgen'),
    ('irm.catalog.request', 'irm', 'Berechtigungen über den Service-Katalog anfordern'),
    ('irm.audit.view', 'irm', 'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen'),
    ('irm.reports.export', 'irm', 'IRM-Berichte und Soll-Ist-Abweichungen exportieren')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Admin erhält alle IRM-Rechte
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."module" = 'irm'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Teamlead (Führungskraft)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'irm.team.view_rights',
    'irm.requests.approve_supervisor',
    'irm.ci.manage_entitlements',
    'irm.certification.review',
    'irm.catalog.request'
)
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Approver (Genehmiger)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'approver' AND p."slug" IN (
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.catalog.request'
)
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Agent (Bearbeiter / Berechtigungsmanager)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'irm.fulfillment.process',
    'irm.catalog.request'
)
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Revisor (Prüfer)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'irm.catalog.request',
    'irm.requests.approve_supervisor',
    'irm.certification.review',
    'irm.audit.view',
    'irm.reports.export'
)
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Requester (Melder)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'requester' AND p."slug" = 'irm.catalog.request'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- ----------------------------------------------------------------------------
-- 10. Standard Service-Katalog-Leistung für Berechtigungsantrag
-- ----------------------------------------------------------------------------
INSERT INTO "service_catalog_items" (
    "slug", "template_type", "name", "category", "description", "default_title_prefix",
    "form_schema", "default_impact", "default_urgency", "default_priority", "requires_approval", "is_public", "sort_order", "is_active"
) VALUES (
    'irm-access-request',
    'service_request',
    'Berechtigung anfordern',
    'Zugriff & Identität',
    'Standardisierter Antrag auf Anwendungskonten, Rollen oder Gruppenberechtigungen mit automatisierter Soll-Prüfung.',
    'Berechtigungsantrag: ',
    '[
        {"name": "ci_id", "label": "Anwendung / System (CI)", "type": "cmdb_ci", "required": true},
        {"name": "entitlement_id", "label": "Gewünschte Berechtigung", "type": "number", "required": true},
        {"name": "target_user_id", "label": "Berechtigungsempfänger (Benutzer-ID)", "type": "number", "required": true},
        {"name": "validity_type", "label": "Gültigkeitsdauer", "type": "select", "required": true, "options": ["permanent", "temporary"]},
        {"name": "valid_until", "label": "Befristet bis (Stichtag)", "type": "date", "required": false},
        {"name": "justification", "label": "Begründung des Zugriffs", "type": "textarea", "required": true}
    ]'::jsonb,
    'low',
    'medium',
    'p3_medium',
    1,
    1,
    20,
    1
)
ON CONFLICT ("slug") DO UPDATE SET
    "name" = EXCLUDED."name",
    "category" = EXCLUDED."category",
    "description" = EXCLUDED."description",
    "form_schema" = EXCLUDED."form_schema";
