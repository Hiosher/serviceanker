-- ============================================================================
-- Migration: 012_create_status_page_and_maintenance.sql
-- Beschreibung: Wartungsfenster, Service-Status-Page & Incident-Broadcast-Banner (F-009)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: monitored_services (Zentrale Geschäftsanwendungen & Services)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "monitored_services" (
    "id" SERIAL PRIMARY KEY,
    "service_center_id" INTEGER NOT NULL,
    "name" VARCHAR(120) NOT NULL,
    "description" VARCHAR(255) NULL,
    "current_status" VARCHAR(30) NOT NULL DEFAULT 'operational',
    "ci_id" INTEGER NULL,
    "display_order" INTEGER NOT NULL DEFAULT 10,
    "is_visible_public" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ms_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_ms_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ms_status" ON "monitored_services" ("current_status");
CREATE INDEX IF NOT EXISTS "idx_ms_sc" ON "monitored_services" ("service_center_id");
CREATE INDEX IF NOT EXISTS "idx_ms_ci" ON "monitored_services" ("ci_id");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: service_incidents_broadcasts (Störungen, Wartungsfenster & Banner)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_incidents_broadcasts" (
    "id" SERIAL PRIMARY KEY,
    "service_id" INTEGER NULL,
    "title" VARCHAR(200) NOT NULL,
    "message" TEXT NOT NULL,
    "severity" VARCHAR(30) NOT NULL DEFAULT 'warning',
    "status" VARCHAR(30) NOT NULL DEFAULT 'investigating',
    "start_time" TIMESTAMP NOT NULL,
    "end_time" TIMESTAMP NULL DEFAULT NULL,
    "pause_sla" SMALLINT NOT NULL DEFAULT 0,
    "show_banner_in_portal" SMALLINT NOT NULL DEFAULT 1,
    "created_by_user_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_sib_service" FOREIGN KEY ("service_id") REFERENCES "monitored_services" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_sib_user" FOREIGN KEY ("created_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_sib_service" ON "service_incidents_broadcasts" ("service_id");
CREATE INDEX IF NOT EXISTS "idx_sib_status" ON "service_incidents_broadcasts" ("status");
CREATE INDEX IF NOT EXISTS "idx_sib_start_end" ON "service_incidents_broadcasts" ("start_time", "end_time");
CREATE INDEX IF NOT EXISTS "idx_sib_banner" ON "service_incidents_broadcasts" ("show_banner_in_portal", "status");
CREATE INDEX IF NOT EXISTS "idx_sib_pause_sla" ON "service_incidents_broadcasts" ("pause_sla", "status");

-- ----------------------------------------------------------------------------
-- 3. Tabelle: service_broadcast_subscribers (Abonnenten / 'Ich bin auch betroffen')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_broadcast_subscribers" (
    "id" SERIAL PRIMARY KEY,
    "broadcast_id" INTEGER NOT NULL,
    "user_id" INTEGER NULL,
    "email" VARCHAR(191) NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_sbs_broadcast_email" UNIQUE ("broadcast_id", "email"),
    CONSTRAINT "fk_sbs_broadcast" FOREIGN KEY ("broadcast_id") REFERENCES "service_incidents_broadcasts" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_sbs_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_sbs_broadcast" ON "service_broadcast_subscribers" ("broadcast_id");
CREATE INDEX IF NOT EXISTS "idx_sbs_user" ON "service_broadcast_subscribers" ("user_id");

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_broadcast_tickets (Verknüpfung von Tickets mit Großstörungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_broadcast_tickets" (
    "id" SERIAL PRIMARY KEY,
    "broadcast_id" INTEGER NOT NULL,
    "ticket_id" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_sbt_broadcast_ticket" UNIQUE ("broadcast_id", "ticket_id"),
    CONSTRAINT "fk_sbt_broadcast" FOREIGN KEY ("broadcast_id") REFERENCES "service_incidents_broadcasts" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_sbt_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_sbt_broadcast" ON "service_broadcast_tickets" ("broadcast_id");
CREATE INDEX IF NOT EXISTS "idx_sbt_ticket" ON "service_broadcast_tickets" ("ticket_id");

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) für Status-Page & Wartungsfenster
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('service_status.manage', 'admin', 'Wartungsfenster, Status-Services und Broadcasts verwalten'),
    ('service_status.view', 'service_status', 'Status-Page, Wartungen und Störungen einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- service_status.manage für Admin & Teamlead
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead') AND p."slug" = 'service_status.manage'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- service_status.view für Admin, Teamlead, Agent, Revisor
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'agent', 'revisor') AND p."slug" = 'service_status.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
