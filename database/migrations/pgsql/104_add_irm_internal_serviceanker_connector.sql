-- ============================================================================
-- Migration: 104_add_irm_internal_serviceanker_connector.sql (PostgreSQL 14+)
-- Beschreibung: Integrierter In-Process ServiceAnker-Provisionierungs-Konnektor
--               im IRM (`connector_type`, `is_system` sowie vorbereiteter
--               System-Konnektor-Datensatz, initial inaktiv) (F-124)
-- ============================================================================

-- 1. Erweiterung: irm_provisioning_connectors.connector_type & is_system
ALTER TABLE "irm_provisioning_connectors"
    ADD COLUMN IF NOT EXISTS "connector_type" VARCHAR(40) NOT NULL DEFAULT 'webhook';

ALTER TABLE "irm_provisioning_connectors"
    ADD COLUMN IF NOT EXISTS "is_system" SMALLINT NOT NULL DEFAULT 0;

CREATE INDEX IF NOT EXISTS "idx_irm_prov_conn_type_system"
    ON "irm_provisioning_connectors" ("connector_type", "is_system");

-- 2. Hinweis: irm_entitlements.provisioning_type ist unter PostgreSQL bereits VARCHAR(30)
--    und nimmt den neuen Wert 'internal_serviceanker' direkt auf.

-- 3. Vorbereiteter System-Konnektor (idempotent, initial inaktiv ohne CI)
INSERT INTO "irm_provisioning_connectors"
    ("name", "connector_type", "ci_id", "target_url", "http_method", "auth_type", "auth_header_name", "auth_secret_encrypted", "timeout_seconds", "is_active", "is_system", "created_at", "updated_at")
SELECT
    'ServiceAnker (Integriert)',
    'internal_serviceanker',
    NULL,
    'internal://serviceanker',
    'INTERNAL',
    'none',
    NULL,
    NULL,
    10,
    0,
    1,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
WHERE NOT EXISTS (
    SELECT 1
    FROM "irm_provisioning_connectors"
    WHERE "connector_type" = 'internal_serviceanker'
);
