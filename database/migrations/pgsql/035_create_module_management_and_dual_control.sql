-- ============================================================================
-- Migration: 035_create_module_management_and_dual_control.sql (PostgreSQL)
-- Feature: F-019 - Modulare Architektur & Modulverwaltung (Dual Control)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "module_activation_requests" (
    "id" SERIAL PRIMARY KEY,
    "module_key" VARCHAR(50) NOT NULL,
    "requested_state" SMALLINT NOT NULL DEFAULT 1,
    "reason" TEXT NOT NULL,
    "requested_by_user_id" INTEGER NOT NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'pending',
    "reviewed_by_user_id" INTEGER NULL,
    "reviewed_at" TIMESTAMP NULL DEFAULT NULL,
    "review_comment" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mar_requester" FOREIGN KEY ("requested_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_mar_reviewer" FOREIGN KEY ("reviewed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_mar_status" ON "module_activation_requests" ("status");
CREATE INDEX IF NOT EXISTS "idx_mar_module" ON "module_activation_requests" ("module_key");
CREATE INDEX IF NOT EXISTS "idx_mar_requester" ON "module_activation_requests" ("requested_by_user_id");

INSERT INTO "system_settings" ("setting_key", "setting_value", "description")
VALUES 
    ('module.ticketing.enabled', '1', 'Incident- und Service-Request-Management'),
    ('module.change_management.enabled', '1', 'Enterprise Change Management'),
    ('module.cmdb.enabled', '1', 'Configuration Management Database & Inventar'),
    ('module.irm.enabled', '1', 'Identity & Rights Management'),
    ('module.knowledge_base.enabled', '1', 'Wissensdatenbank und FAQ'),
    ('module.reporting_csat.enabled', '1', 'Kennzahlen, Berichte und CSAT-Umfragen'),
    ('module.status_page.enabled', '1', 'Systemstatus und Dienstverfügbarkeit')
ON CONFLICT ("setting_key") DO UPDATE SET "description" = EXCLUDED."description";

INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('system.modules.manage', 'admin', 'Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" = 'system.modules.manage'
ON CONFLICT DO NOTHING;
