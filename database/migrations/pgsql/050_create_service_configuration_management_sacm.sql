-- ============================================================================
-- Migration: 050_create_service_configuration_management_sacm.sql (PostgreSQL)
-- Feature: F-043 - Service Configuration Management (SACM) – Baselines, Drift-Erkennung, Interaktive Topologie & Change-Kopplung
-- ============================================================================

-- 1. Configuration Baselines (Freigegebene Soll-Stände)
CREATE TABLE IF NOT EXISTS "ci_baselines" (
    "id" SERIAL PRIMARY KEY,
    "baseline_number" VARCHAR(32) NOT NULL UNIQUE,
    "name" VARCHAR(150) NOT NULL,
    "description" TEXT NULL,
    "service_ci_id" INTEGER NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'draft',
    "approved_by" INTEGER NULL,
    "approved_at" TIMESTAMP NULL DEFAULT NULL,
    "created_by" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_base_service_ci" FOREIGN KEY ("service_ci_id") REFERENCES "configuration_items" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_base_approver" FOREIGN KEY ("approved_by") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_base_creator" FOREIGN KEY ("created_by") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_base_status" ON "ci_baselines" ("status");

-- 2. Baseline Items (Eingefrorener CI-Schnappschuss)
CREATE TABLE IF NOT EXISTS "ci_baseline_items" (
    "id" SERIAL PRIMARY KEY,
    "baseline_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "snapshot_data" TEXT NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_baseitem_baseline" FOREIGN KEY ("baseline_id") REFERENCES "ci_baselines" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_baseitem_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_base_ci" UNIQUE ("baseline_id", "ci_id")
);

-- 3. Configuration Drift Tracking (Erkannte Abweichungen)
CREATE TABLE IF NOT EXISTS "ci_drifts" (
    "id" SERIAL PRIMARY KEY,
    "ci_id" INTEGER NOT NULL,
    "baseline_id" INTEGER NULL,
    "change_id" INTEGER NULL,
    "drift_type" VARCHAR(40) NOT NULL,
    "field_name" VARCHAR(100) NOT NULL,
    "expected_value" TEXT NULL,
    "actual_value" TEXT NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'detected',
    "detected_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "resolved_by" INTEGER NULL,
    "resolved_at" TIMESTAMP NULL DEFAULT NULL,
    "resolution_notes" TEXT NULL,
    CONSTRAINT "fk_drift_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_drift_baseline" FOREIGN KEY ("baseline_id") REFERENCES "ci_baselines" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_drift_change" FOREIGN KEY ("change_id") REFERENCES "tickets" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_drift_resolver" FOREIGN KEY ("resolved_by") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_drift_status" ON "ci_drifts" ("status");
CREATE INDEX IF NOT EXISTS "idx_drift_ci_field" ON "ci_drifts" ("ci_id", "field_name");

-- 4. Geplante CI-Attributänderungen im Change Management
CREATE TABLE IF NOT EXISTS "ci_change_attributes" (
    "id" SERIAL PRIMARY KEY,
    "change_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "attribute_key" VARCHAR(100) NOT NULL,
    "planned_value" TEXT NOT NULL,
    "previous_value" TEXT NULL,
    "applied_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cca_change" FOREIGN KEY ("change_id") REFERENCES "tickets" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cca_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_cca_change_ci" ON "ci_change_attributes" ("change_id", "ci_id");

-- 5. Configuration Health & Policy Rules
CREATE TABLE IF NOT EXISTS "ci_policy_rules" (
    "id" SERIAL PRIMARY KEY,
    "code" VARCHAR(50) NOT NULL UNIQUE,
    "name" VARCHAR(150) NOT NULL,
    "description" TEXT NOT NULL,
    "severity" VARCHAR(20) NOT NULL DEFAULT 'warning',
    "filter_ci_type" VARCHAR(50) NULL,
    "rule_type" VARCHAR(50) NOT NULL,
    "parameters" JSONB NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_policy_active" ON "ci_policy_rules" ("is_active");

CREATE TABLE IF NOT EXISTS "ci_policy_violations" (
    "id" SERIAL PRIMARY KEY,
    "rule_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "violation_message" VARCHAR(255) NOT NULL,
    "detected_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "resolved_at" TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT "fk_cpv_rule" FOREIGN KEY ("rule_id") REFERENCES "ci_policy_rules" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cpv_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_rule_ci" UNIQUE ("rule_id", "ci_id")
);

-- Standard-Policy-Regeln initial einfügen
INSERT INTO "ci_policy_rules" ("code", "name", "description", "severity", "filter_ci_type", "rule_type", "parameters") VALUES
('RULE_OWNER', 'Fehlender Verantwortlicher (Owner)', 'Prüft, ob für das CI ein fachlicher oder technischer Verantwortlicher hinterlegt ist.', 'warning', NULL, 'missing_owner', NULL),
('RULE_RELATION', 'Verwaistes CI (Keine Beziehungen)', 'Prüft, ob das CI mit übergeordneten Services oder Unterkomponenten verknüpft ist.', 'info', NULL, 'missing_relationship', NULL),
('RULE_CONTRACT', 'Fehlender Wartungsvertrag (Hardware)', 'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.', 'warning', 'hardware', 'unlinked_contract', NULL),
('RULE_STALE', 'Veralteter Datenbestand (> 180 Tage)', 'Prüft, ob das CI seit mehr als 180 Tagen weder aktualisiert noch per Discovery synchronisiert wurde.', 'info', NULL, 'lifecycle_stale', '{"max_days": 180}')
ON CONFLICT ("code") DO UPDATE SET "name" = EXCLUDED."name", "description" = EXCLUDED."description";

-- 6. Neue RBAC-Berechtigungen für SACM registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('cmdb.baseline_manage', 'cmdb', 'Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen'),
('cmdb.drift_manage', 'cmdb', 'Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren'),
('cmdb.drift_view', 'cmdb', 'Erkannte Configuration Drifts und Abweichungen einsehen'),
('cmdb.policy_manage', 'cmdb', 'Configuration Health & Policy-Regeln verwalten und manuell ausführen'),
('cmdb.topology_view', 'cmdb', 'Interaktive Topologie- und Blast-Radius-Karten einsehen')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 7. Berechtigungen den Rollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'cmdb.baseline_manage', 'cmdb.drift_manage', 'cmdb.drift_view', 'cmdb.policy_manage', 'cmdb.topology_view'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.topology_view'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'cmdb.drift_view', 'cmdb.topology_view'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'approver' AND p."slug" IN (
    'cmdb.baseline_manage', 'cmdb.topology_view'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'cmdb.drift_view', 'cmdb.topology_view'
)
ON CONFLICT DO NOTHING;

