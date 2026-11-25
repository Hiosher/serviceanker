-- ============================================================================
-- Migration: 065_add_webhook_secret_to_cmdb_connectors.sql
-- Feature: F-045 - HMAC-/Bearer-Absicherung für externe CMDB-Webhooks (SQL Server)
-- ============================================================================

IF COL_LENGTH('cmdb_external_connectors', 'webhook_secret_encrypted') IS NULL
    ALTER TABLE cmdb_external_connectors ADD webhook_secret_encrypted NVARCHAR(512) NULL;
