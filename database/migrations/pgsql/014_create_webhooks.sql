-- ============================================================================
-- Migration: 014_create_webhooks.sql
-- Feature: F-011 – Webhook- & Event-Automation-Engine (Outbound Webhooks & REST Trigger)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: webhook_subscriptions (Abonnements für ausgehende Webhooks)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "webhook_subscriptions" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(120) NOT NULL,
    "target_url" VARCHAR(255) NOT NULL,
    "http_method" VARCHAR(10) NOT NULL DEFAULT 'POST',
    "secret_token" VARCHAR(100) NULL,
    "subscribed_events" JSONB NOT NULL,
    "filter_service_center_id" INTEGER NULL,
    "payload_format" VARCHAR(20) NOT NULL DEFAULT 'generic_json',
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ws_sc" FOREIGN KEY ("filter_service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ws_active" ON "webhook_subscriptions" ("is_active");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: webhook_queue (Asynchrone Ausgangs-Warteschlange)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "webhook_queue" (
    "id" BIGSERIAL PRIMARY KEY,
    "subscription_id" INTEGER NOT NULL,
    "event_name" VARCHAR(100) NOT NULL,
    "payload_json" TEXT NOT NULL,
    "status" VARCHAR(20) NOT NULL DEFAULT 'queued',
    "attempts" SMALLINT NOT NULL DEFAULT 0,
    "last_http_code" INTEGER NULL,
    "last_error" TEXT NULL,
    "scheduled_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "delivered_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_wq_sub" FOREIGN KEY ("subscription_id") REFERENCES "webhook_subscriptions" ("id") ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_wh_dispatch" ON "webhook_queue" ("status", "scheduled_at");

-- ----------------------------------------------------------------------------
-- 3. Tabelle: monitoring_api_tokens (Inbound Monitoring Authentifizierung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "monitoring_api_tokens" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(120) NOT NULL,
    "token_hash" VARCHAR(64) NOT NULL UNIQUE,
    "default_service_center_id" INTEGER NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "last_used_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_mat_sc" FOREIGN KEY ("default_service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_mat_active" ON "monitoring_api_tokens" ("is_active");

-- ----------------------------------------------------------------------------
-- 4. Erweiterung: tickets (Alarm-Deduplizierung für Monitoring-Trigger)
-- ----------------------------------------------------------------------------
ALTER TABLE "tickets"
    ADD COLUMN IF NOT EXISTS "external_alarm_id" VARCHAR(100) NULL;
CREATE INDEX IF NOT EXISTS "idx_tickets_ext_alarm" ON "tickets" ("external_alarm_id");

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('webhook.manage', 'webhooks', 'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen'),
    ('webhook.view',   'webhooks', 'Webhook-Konfigurationen, Logs und Queue-Status einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Admin erhält vollen Zugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('webhook.manage', 'webhook.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Teamlead und Revisor erhalten Lesezugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('teamlead', 'revisor') AND p."slug" = 'webhook.view'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
