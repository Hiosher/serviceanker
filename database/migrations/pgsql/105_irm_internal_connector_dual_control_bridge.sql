-- ============================================================================
-- Migration: 105_irm_internal_connector_dual_control_bridge.sql (PostgreSQL 14+)
-- Beschreibung: Bidirektionale 4-Augen-Prinzip-Brücke für den integrierten
--               ServiceAnker-IRM-Konnektor (`irm_provisioning_queue.status`
--               für `awaiting_approval`, `permission_grant_request_id` sowie
--               `requested_by_user_id` als Erstauge) (F-125)
-- ============================================================================

-- 1. Erweiterung: irm_provisioning_queue.status (ausreichend Puffer fuer 'awaiting_approval')
ALTER TABLE "irm_provisioning_queue"
    ALTER COLUMN "status" TYPE VARCHAR(30);

-- 2. Erweiterung: irm_provisioning_queue.permission_grant_request_id
ALTER TABLE "irm_provisioning_queue"
    ADD COLUMN IF NOT EXISTS "permission_grant_request_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_prov_queue_pgr') THEN
        ALTER TABLE "irm_provisioning_queue"
            ADD CONSTRAINT "fk_prov_queue_pgr"
            FOREIGN KEY ("permission_grant_request_id")
            REFERENCES "permission_grant_requests"("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_prov_queue_pgr"
    ON "irm_provisioning_queue" ("permission_grant_request_id");

-- 3. Erweiterung: irm_provisioning_queue.requested_by_user_id
ALTER TABLE "irm_provisioning_queue"
    ADD COLUMN IF NOT EXISTS "requested_by_user_id" INTEGER NULL DEFAULT NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_prov_queue_requester') THEN
        ALTER TABLE "irm_provisioning_queue"
            ADD CONSTRAINT "fk_prov_queue_requester"
            FOREIGN KEY ("requested_by_user_id")
            REFERENCES "users"("id")
            ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_prov_queue_requester"
    ON "irm_provisioning_queue" ("requested_by_user_id");
