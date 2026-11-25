-- ============================================================================
-- Migration: 065_add_webhook_secret_to_cmdb_connectors.sql
-- Feature: F-045 - HMAC-/Bearer-Absicherung für externe CMDB-Webhooks (PostgreSQL)
-- ============================================================================

ALTER TABLE "cmdb_external_connectors"
    ADD COLUMN IF NOT EXISTS "webhook_secret_encrypted" VARCHAR(512) NULL;
