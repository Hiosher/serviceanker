-- ============================================================================
-- Migration: 052_external_cmdb_connectors_and_sync_queue.sql (PostgreSQL)
-- Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
-- ============================================================================

ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "external_source" VARCHAR(64) NULL,
    ADD COLUMN IF NOT EXISTS "external_id" VARCHAR(128) NULL,
    ADD COLUMN IF NOT EXISTS "external_url" VARCHAR(512) NULL,
    ADD COLUMN IF NOT EXISTS "sync_status" VARCHAR(40) NOT NULL DEFAULT 'synced',
    ADD COLUMN IF NOT EXISTS "last_synced_at" TIMESTAMP NULL,
    ADD COLUMN IF NOT EXISTS "external_sync_hash" VARCHAR(64) NULL;

CREATE INDEX IF NOT EXISTS "idx_ci_external" ON "configuration_items" ("external_source", "external_id");

CREATE TABLE IF NOT EXISTS "cmdb_external_connectors" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(128) NOT NULL,
    "provider" VARCHAR(64) NOT NULL DEFAULT 'idoit',
    "api_url" VARCHAR(512) NOT NULL,
    "api_key_encrypted" TEXT NOT NULL,
    "tenant_id" VARCHAR(64) NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "sync_mode" VARCHAR(32) NOT NULL DEFAULT 'bidirectional',
    "sync_interval_minutes" INTEGER NOT NULL DEFAULT 30,
    "attribute_mapping_json" TEXT NULL,
    "filter_criteria_json" TEXT NULL,
    "last_sync_run_at" TIMESTAMP NULL,
    "last_sync_status" VARCHAR(32) NULL,
    "last_error_message" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_connector_active" ON "cmdb_external_connectors" ("is_active");

CREATE TABLE IF NOT EXISTS "cmdb_sync_queue" (
    "id" SERIAL PRIMARY KEY,
    "connector_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "direction" VARCHAR(20) NOT NULL DEFAULT 'outbound',
    "operation" VARCHAR(64) NOT NULL,
    "payload_json" TEXT NOT NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'pending',
    "retry_count" INTEGER NOT NULL DEFAULT 0,
    "max_retries" INTEGER NOT NULL DEFAULT 5,
    "last_error" TEXT NULL,
    "scheduled_at" TIMESTAMP NOT NULL,
    "processed_at" TIMESTAMP NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_sync_queue_connector" FOREIGN KEY ("connector_id") REFERENCES "cmdb_external_connectors" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_sync_queue_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_sync_queue_status_schedule" ON "cmdb_sync_queue" ("status", "scheduled_at");

CREATE TABLE IF NOT EXISTS "cmdb_sync_conflicts" (
    "id" SERIAL PRIMARY KEY,
    "queue_id" INTEGER NULL,
    "ci_id" INTEGER NOT NULL,
    "conflict_type" VARCHAR(64) NOT NULL DEFAULT 'concurrent_modification',
    "local_payload_json" TEXT NOT NULL,
    "remote_payload_json" TEXT NOT NULL,
    "status" VARCHAR(32) NOT NULL DEFAULT 'open',
    "resolved_by" INTEGER NULL,
    "resolution_notes" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "resolved_at" TIMESTAMP NULL,
    CONSTRAINT "fk_conflict_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_conflict_queue" FOREIGN KEY ("queue_id") REFERENCES "cmdb_sync_queue" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_conflict_resolver" FOREIGN KEY ("resolved_by") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_conflict_status" ON "cmdb_sync_conflicts" ("status");

INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('cmdb.external.manage',            'cmdb', 'Externe CMDB-Connectors verwalten und Credentials pflegen'),
    ('cmdb.external.sync',              'cmdb', 'Manuelle CMDB-Synchronisation auslösen und Status prüfen'),
    ('cmdb.external.resolve_conflicts', 'cmdb', 'CMDB-Attributkonflikte einsehen und auflösen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('cmdb.external.manage', 'cmdb.external.sync', 'cmdb.external.resolve_conflicts')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN ('cmdb.external.sync', 'cmdb.external.resolve_conflicts')
ON CONFLICT DO NOTHING;

