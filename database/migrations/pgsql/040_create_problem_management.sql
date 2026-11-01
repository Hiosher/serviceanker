-- ============================================================================
-- Migration: 040_create_problem_management.sql (PostgreSQL)
-- Feature: F-031 - Problem Management & Ursachenanalyse (RCA / Root Cause Analysis)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "problems" (
    "id" SERIAL PRIMARY KEY,
    "problem_number" VARCHAR(32) NOT NULL UNIQUE,
    "service_center_id" INTEGER NOT NULL,
    "title" VARCHAR(255) NOT NULL,
    "description" TEXT NOT NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'draft',
    "priority" VARCHAR(32) NOT NULL DEFAULT 'p3_medium',
    "assigned_user_id" INTEGER NULL,
    "root_cause" TEXT NULL,
    "five_whys" JSONB NULL,
    "workaround" TEXT NULL,
    "workaround_published_at" TIMESTAMP NULL,
    "resolution" TEXT NULL,
    "resolved_at" TIMESTAMP NULL,
    "closed_at" TIMESTAMP NULL,
    "kedb_article_id" INTEGER NULL,
    "change_ticket_id" INTEGER NULL,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_problem_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_problem_assignee" FOREIGN KEY ("assigned_user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_problem_creator" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_problem_kedb" FOREIGN KEY ("kedb_article_id") REFERENCES "known_errors" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_problem_change" FOREIGN KEY ("change_ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_problems_status" ON "problems" ("status");
CREATE INDEX IF NOT EXISTS "idx_problems_sc" ON "problems" ("service_center_id");
CREATE INDEX IF NOT EXISTS "idx_problems_assignee" ON "problems" ("assigned_user_id");
CREATE INDEX IF NOT EXISTS "idx_problems_created_at" ON "problems" ("created_at");

CREATE TABLE IF NOT EXISTS "problem_incident_links" (
    "id" SERIAL PRIMARY KEY,
    "problem_id" INTEGER NOT NULL,
    "incident_id" INTEGER NOT NULL,
    "linked_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_pil_problem" FOREIGN KEY ("problem_id") REFERENCES "problems" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_pil_incident" FOREIGN KEY ("incident_id") REFERENCES "tickets" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_pil_user" FOREIGN KEY ("linked_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT,
    CONSTRAINT "uk_problem_incident" UNIQUE ("problem_id", "incident_id")
);

CREATE INDEX IF NOT EXISTS "idx_pil_incident" ON "problem_incident_links" ("incident_id");

CREATE TABLE IF NOT EXISTS "problem_asset_links" (
    "id" SERIAL PRIMARY KEY,
    "problem_id" INTEGER NOT NULL,
    "ci_item_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_pal_problem" FOREIGN KEY ("problem_id") REFERENCES "problems" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_pal_asset" FOREIGN KEY ("ci_item_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_problem_asset" UNIQUE ("problem_id", "ci_item_id")
);

CREATE INDEX IF NOT EXISTS "idx_pal_asset" ON "problem_asset_links" ("ci_item_id");

INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES ('module.problem_management.enabled', '1', 'Problem Management & Ursachenanalyse (RCA)')
ON CONFLICT ("setting_key") DO UPDATE SET "description" = EXCLUDED."description";

INSERT INTO "permissions" ("slug", "module", "description") VALUES
('problem.view', 'problem', 'Problem-Tickets und Ursachenanalysen einsehen'),
('problem.create', 'problem', 'Neue Problem-Tickets erstellen'),
('problem.edit', 'problem', 'Problem-Tickets und RCA bearbeiten'),
('problem.broadcast', 'problem', 'Workaround an verknüpfte Incidents verteilen'),
('problem.link_incident', 'problem', 'Incidents mit Problems verknüpfen und lösen'),
('problem.close', 'problem', 'Problem-Tickets schließen'),
('problem.manage', 'problem', 'Problem-Management vollumfänglich verwalten'),
('problem.delete', 'problem', 'Problem-Tickets unwiderruflich löschen')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close', 'problem.manage', 'problem.delete'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast',
    'problem.link_incident', 'problem.close'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast', 'problem.link_incident'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN ('problem.view')
ON CONFLICT DO NOTHING;
