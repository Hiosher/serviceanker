-- ============================================================================
-- Migration: 088_irm_provisioning_connectors_and_queue_tickets.sql (PostgreSQL 14+)
-- Beschreibung: Anwendungs-Provisionierungs-Konnektoren (Webhooks) für IRM,
--               Konnektor-Verknüpfung an Berechtigungen sowie Ticket-Verlinkung
--               für manuelle & eskalierte Provisionierungsaufträge (F-100)
-- ============================================================================

-- 1. Tabelle: irm_provisioning_connectors
CREATE TABLE IF NOT EXISTS "irm_provisioning_connectors" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(150) NOT NULL,
    "ci_id" INTEGER NULL DEFAULT NULL,
    "target_url" VARCHAR(500) NOT NULL,
    "http_method" VARCHAR(10) NOT NULL DEFAULT 'POST',
    "auth_type" VARCHAR(30) NOT NULL DEFAULT 'none',
    "auth_header_name" VARCHAR(100) NULL DEFAULT NULL,
    "auth_secret_encrypted" TEXT NULL,
    "timeout_seconds" INTEGER NOT NULL DEFAULT 10,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "last_tested_at" TIMESTAMP NULL DEFAULT NULL,
    "last_test_status" VARCHAR(24) NULL DEFAULT NULL,
    "last_test_message" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_irm_prov_conn_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_irm_prov_conn_ci_active"
    ON "irm_provisioning_connectors" ("ci_id", "is_active");

-- 2. Erweiterung: irm_entitlements.provisioning_connector_id
ALTER TABLE "irm_entitlements"
    ADD COLUMN IF NOT EXISTS "provisioning_connector_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_irm_ent_prov_conn') THEN
        ALTER TABLE "irm_entitlements"
            ADD CONSTRAINT "fk_irm_ent_prov_conn"
            FOREIGN KEY ("provisioning_connector_id")
            REFERENCES "irm_provisioning_connectors"("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_irm_ent_prov_conn"
    ON "irm_entitlements" ("provisioning_connector_id");

-- 3. Erweiterung: irm_provisioning_queue.manual_ticket_id
ALTER TABLE "irm_provisioning_queue"
    ADD COLUMN IF NOT EXISTS "manual_ticket_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_prov_queue_manual_ticket') THEN
        ALTER TABLE "irm_provisioning_queue"
            ADD CONSTRAINT "fk_prov_queue_manual_ticket"
            FOREIGN KEY ("manual_ticket_id")
            REFERENCES "tickets"("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_prov_queue_manual_ticket"
    ON "irm_provisioning_queue" ("manual_ticket_id");
