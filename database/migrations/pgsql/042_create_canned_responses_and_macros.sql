-- ============================================================================
-- Migration: 042_create_canned_responses_and_macros.sql (PostgreSQL)
-- Feature: F-032 - Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros
-- ============================================================================

-- 1. Tabelle für Textbausteine (Canned Responses)
CREATE TABLE IF NOT EXISTS "canned_responses" (
    "id" SERIAL PRIMARY KEY,
    "service_center_id" INTEGER NULL,
    "category" VARCHAR(64) NOT NULL DEFAULT 'Allgemein',
    "title" VARCHAR(150) NOT NULL,
    "shortcut" VARCHAR(32) NULL UNIQUE,
    "content" TEXT NOT NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_cr_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_cr_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_cr_sc_active" ON "canned_responses" ("service_center_id", "is_active");
CREATE INDEX IF NOT EXISTS "idx_cr_category" ON "canned_responses" ("category");

-- 2. Tabelle für Aktions-Makros
CREATE TABLE IF NOT EXISTS "ticket_macros" (
    "id" SERIAL PRIMARY KEY,
    "service_center_id" INTEGER NULL,
    "name" VARCHAR(150) NOT NULL,
    "description" VARCHAR(255) NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_macro_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_macro_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS "idx_macro_sc_active" ON "ticket_macros" ("service_center_id", "is_active");

-- 3. Tabelle für Einzelschritte eines Makros
CREATE TABLE IF NOT EXISTS "ticket_macro_actions" (
    "id" SERIAL PRIMARY KEY,
    "macro_id" INTEGER NOT NULL,
    "action_type" VARCHAR(64) NOT NULL,
    "action_value" JSONB NOT NULL,
    "sort_order" SMALLINT NOT NULL DEFAULT 0,
    CONSTRAINT "fk_tma_macro" FOREIGN KEY ("macro_id") REFERENCES "ticket_macros" ("id") ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_tma_macro_order" ON "ticket_macro_actions" ("macro_id", "sort_order");

-- 4. Modul-Setting
INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES ('module.canned_responses_macros.enabled', '1', 'Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros')
ON CONFLICT ("setting_key") DO UPDATE SET "description" = EXCLUDED."description";

-- 5. Berechtigungen registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('canned_response.view', 'canned_responses_macros', 'Textbausteine (Canned Responses) einsehen'),
('canned_response.use', 'canned_responses_macros', 'Textbausteine im Ticket-Editor und E-Mail-Composer verwenden'),
('canned_response.manage', 'canned_responses_macros', 'Textbausteine erstellen, bearbeiten und löschen'),
('macro.view', 'canned_responses_macros', '1-Klick-Aktions-Makros und deren Aktionsketten einsehen'),
('macro.use', 'canned_responses_macros', '1-Klick-Aktions-Makros auf Tickets ausführen'),
('macro.manage', 'canned_responses_macros', '1-Klick-Aktions-Makros erstellen, bearbeiten und löschen')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 6. Berechtigungen den Rollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN (
    'canned_response.view', 'canned_response.use', 'canned_response.manage',
    'macro.view', 'macro.use', 'macro.manage'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN (
    'canned_response.view', 'canned_response.use',
    'macro.view', 'macro.use'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'canned_response.view', 'macro.view'
)
ON CONFLICT DO NOTHING;

