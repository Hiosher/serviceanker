-- ============================================================================
-- Migration: 007_create_service_centers.sql
-- Beschreibung: Multi-Service-Center (IT, Orga, HR etc.), Agent-Zuordnung
--               und Ticket-Verschiebung für Enterprise Service Management (F-002)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_centers (Organisationseinheiten: IT, Orga, HR, etc.)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_centers" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(50) NOT NULL UNIQUE,
    "code_prefix" VARCHAR(10) NOT NULL DEFAULT 'IT',
    "name" VARCHAR(100) NOT NULL,
    "description" VARCHAR(255) NULL,
    "contact_email" VARCHAR(191) NULL,
    "default_sla_profile_id" INTEGER NULL,
    "is_confidential" SMALLINT NOT NULL DEFAULT 0,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_sc_sla" FOREIGN KEY ("default_sla_profile_id") REFERENCES "sla_profiles" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_sc_active" ON "service_centers" ("is_active");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_center_users (n:m Zuweisung von Agents/Teamleads)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_center_users" (
    "service_center_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "is_primary" SMALLINT NOT NULL DEFAULT 0,
    "assigned_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("service_center_id", "user_id"),
    CONSTRAINT "fk_scu_center" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_scu_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_scu_user" ON "service_center_users" ("user_id");

-- ----------------------------------------------------------------------------
-- 3. Initial-Seeding: Standard-Service-Center (IT, Orga, HR)
-- ----------------------------------------------------------------------------
INSERT INTO "service_centers" ("id", "slug", "code_prefix", "name", "description", "contact_email", "is_confidential", "is_active")
VALUES
    (1, 'it', 'IT', 'IT-Service', 'IT Support, Infrastruktur und Plattformbetrieb', 'it-service@serviceanker.local', 0, 1),
    (2, 'orga', 'ORGA', 'Organisation', 'Interne Organisation, Liegenschaften und Beschaffung', 'orga@serviceanker.local', 0, 1),
    (3, 'hr', 'HR', 'Personal (HR)', 'Personalwesen, Arbeitsverträge und vertrauliche Mitarbeiteranfragen', 'hr@serviceanker.local', 1, 1)
ON CONFLICT ("id") DO UPDATE SET
    "slug" = EXCLUDED."slug",
    "code_prefix" = EXCLUDED."code_prefix",
    "name" = EXCLUDED."name",
    "description" = EXCLUDED."description",
    "contact_email" = EXCLUDED."contact_email",
    "is_confidential" = EXCLUDED."is_confidential",
    "is_active" = EXCLUDED."is_active";

SELECT setval(pg_get_serial_sequence('"service_centers"', 'id'), COALESCE((SELECT MAX("id") FROM "service_centers"), 1));

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: service_catalog_items (Vorgegebenes Ziel-Service-Center pro Vorlage)
-- ----------------------------------------------------------------------------
ALTER TABLE "service_catalog_items"
    ADD COLUMN IF NOT EXISTS "default_service_center_id" INTEGER NOT NULL DEFAULT 1;
CREATE INDEX IF NOT EXISTS "idx_catalog_sc" ON "service_catalog_items" ("default_service_center_id");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_catalog_sc') THEN
        ALTER TABLE "service_catalog_items"
            ADD CONSTRAINT "fk_catalog_sc" FOREIGN KEY ("default_service_center_id") REFERENCES "service_centers" ("id") ON DELETE RESTRICT ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 5. Erweiterung: routing_rules (Routing an ein Ziel-Service-Center)
-- ----------------------------------------------------------------------------
ALTER TABLE "routing_rules"
    ADD COLUMN IF NOT EXISTS "target_service_center_id" INTEGER NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_routing_sc') THEN
        ALTER TABLE "routing_rules"
            ADD CONSTRAINT "fk_routing_sc" FOREIGN KEY ("target_service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 6. Erweiterung: tickets (Zugeordnetes Service-Center pro Ticket)
-- ----------------------------------------------------------------------------
ALTER TABLE "tickets"
    ADD COLUMN IF NOT EXISTS "service_center_id" INTEGER NOT NULL DEFAULT 1;
CREATE INDEX IF NOT EXISTS "idx_tickets_sc_status" ON "tickets" ("service_center_id", "status");
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_tickets_sc') THEN
        ALTER TABLE "tickets"
            ADD CONSTRAINT "fk_tickets_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE RESTRICT ON UPDATE CASCADE;
    END IF;
END $$;

-- ----------------------------------------------------------------------------
-- 7. Bestehende Agents & Teamleads dem IT-Service-Center (ID 1) zuordnen
-- ----------------------------------------------------------------------------
INSERT INTO "service_center_users" ("service_center_id", "user_id", "is_primary")
SELECT 1, u."id", 1
FROM "users" u
JOIN "roles" r ON r."id" = u."role_id"
WHERE r."slug" IN ('agent', 'teamlead', 'admin')
ON CONFLICT ("service_center_id", "user_id") DO NOTHING;

-- ----------------------------------------------------------------------------
-- 8. RBAC-Berechtigungen für Service-Center definieren & zuweisen
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('service_center.manage',   'admin',  'Service-Center anlegen, bearbeiten und Agenten zuweisen'),
    ('ticket.transfer_center',  'ticket', 'Tickets an ein anderes Service-Center verschieben/übertragen'),
    ('service_center.view_all', 'audit',  'Systemweiter Lesezugriff auf alle Service-Center')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- service_center.manage an Admin zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" = 'service_center.manage'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- ticket.transfer_center an Admin, Teamlead, Agent zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'agent') AND p."slug" = 'ticket.transfer_center'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- service_center.view_all an Admin und Revisor zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'revisor') AND p."slug" = 'service_center.view_all'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
