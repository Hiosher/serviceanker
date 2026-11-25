-- ============================================================================
-- Migration: 006_extend_templates_and_catalog.sql
-- Beschreibung: Erweiterung der Service-Katalog-Vorlagen für Incidents,
--               Standard-Texte, Sortierung, Sichtbarkeit und RBAC-Berechtigungen (F-001)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle service_catalog_items erweitern
-- ----------------------------------------------------------------------------
ALTER TABLE "service_catalog_items"
    ADD COLUMN IF NOT EXISTS "template_type" VARCHAR(30) NOT NULL DEFAULT 'service_request',
    ADD COLUMN IF NOT EXISTS "default_title_prefix" VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS "default_description_template" TEXT NULL,
    ADD COLUMN IF NOT EXISTS "is_public" SMALLINT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS "sort_order" INTEGER NOT NULL DEFAULT 100;

CREATE INDEX IF NOT EXISTS "idx_catalog_type_active_sort"
    ON "service_catalog_items" ("template_type", "is_active", "sort_order");

-- ----------------------------------------------------------------------------
-- 2. Neue RBAC-Berechtigungen für F-001
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('template.manage', 'admin',  'Ticket- und Service-Katalog-Vorlagen verwalten'),
    ('template.use',    'ticket', 'Vorlagen für Incidents und Service Requests anwenden'),
    ('template.view',   'audit',  'Vorlagen-Konfiguration und Änderungen einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Rollen-Zuweisungen (Matrix)
-- Admin erhält template.manage, template.use, template.view
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('template.manage', 'template.use', 'template.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Teamlead erhält template.manage, template.use, template.view
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN ('template.manage', 'template.use', 'template.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Agent erhält template.use, template.view
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'agent' AND p."slug" IN ('template.use', 'template.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Revisor erhält template.view
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" = 'template.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
