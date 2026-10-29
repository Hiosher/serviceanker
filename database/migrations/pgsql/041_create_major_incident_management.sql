-- ============================================================================
-- Migration: 041_create_major_incident_management.sql (PostgreSQL)
-- Feature: F-033 - Major Incident Management (MIM) & Live-War-Room
-- ============================================================================

-- 1. Tabelle für Major Incidents
CREATE TABLE IF NOT EXISTS "major_incidents" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL UNIQUE,
    "commander_user_id" INTEGER NOT NULL,
    "bridge_url" VARCHAR(255) NULL,
    "business_impact" TEXT NOT NULL,
    "current_status" VARCHAR(32) NOT NULL DEFAULT 'active',
    "started_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "mitigated_at" TIMESTAMP NULL,
    "resolved_at" TIMESTAMP NULL,
    "next_broadcast_due_at" TIMESTAMP NULL,
    "pir_summary" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mi_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_mi_commander" FOREIGN KEY ("commander_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_mi_status" ON "major_incidents" ("current_status");
CREATE INDEX IF NOT EXISTS "idx_mi_started_at" ON "major_incidents" ("started_at");

-- 2. Tabelle für beteiligte Swarm-Mitglieder
CREATE TABLE IF NOT EXISTS "major_incident_responders" (
    "id" SERIAL PRIMARY KEY,
    "major_incident_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "role_in_incident" VARCHAR(64) NOT NULL DEFAULT 'tech_lead',
    "joined_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mir_mi" FOREIGN KEY ("major_incident_id") REFERENCES "major_incidents" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_mir_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_mi_responder" UNIQUE ("major_incident_id", "user_id")
);

-- 3. Tabelle für die sekundengenaue Krisen-Timeline
CREATE TABLE IF NOT EXISTS "major_incident_timeline" (
    "id" SERIAL PRIMARY KEY,
    "major_incident_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "event_type" VARCHAR(32) NOT NULL DEFAULT 'status_update',
    "message" TEXT NOT NULL,
    "is_pinned" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mit_mi" FOREIGN KEY ("major_incident_id") REFERENCES "major_incidents" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_mit_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_mit_mi" ON "major_incident_timeline" ("major_incident_id");
CREATE INDEX IF NOT EXISTS "idx_mit_created_at" ON "major_incident_timeline" ("created_at");

-- 4. Modul-Setting
INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES ('module.major_incidents.enabled', '1', 'Major Incident Management & Live-War-Room')
ON CONFLICT ("setting_key") DO UPDATE SET "description" = EXCLUDED."description";

-- 5. Berechtigungen registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('major_incident.view', 'major_incidents', 'Major Incidents und War-Rooms einsehen'),
('major_incident.declare', 'major_incidents', 'Incidents zu Major Incidents hochstufen'),
('major_incident.contribute', 'major_incidents', 'Im War-Room mitwirken und Timeline-Einträge verfassen'),
('major_incident.broadcast', 'major_incidents', 'Stakeholder-Broadcasts versenden'),
('major_incident.manage', 'major_incidents', 'Major Incident Management und Swarm-Teams koordinieren'),
('major_incident.close', 'major_incidents', 'Major Incidents beenden und PIR freigeben')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
)
ON CONFLICT DO NOTHING;

-- Teamlead: Alle Arbeitsfunktionen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
)
ON CONFLICT DO NOTHING;

-- Agent: War-Room-Teilnahme und Timeline-Beiträge
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'major_incident.view', 'major_incident.contribute'
)
ON CONFLICT DO NOTHING;

-- Revisor: Revisionssicherer Lesezugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'major_incident.view'
)
ON CONFLICT DO NOTHING;
