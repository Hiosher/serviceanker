-- ============================================================================
-- Migration: 100_harden_machine_api_scopes.sql (PostgreSQL 14+)
-- Feature: F-119 - Härtung externer Angriffsvektoren (M-03: Granulare
--                  Maschinen-API-Scopes für CMDB- & Monitoring-Tokens)
-- ============================================================================

-- 1. cmdb_api_keys: Granulare Endpunkt-, Standort- & CI-Nummernpräfix-Scopes
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_endpoints'
    ) THEN
        ALTER TABLE "cmdb_api_keys" ADD COLUMN "allowed_endpoints" JSONB NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_locations'
    ) THEN
        ALTER TABLE "cmdb_api_keys" ADD COLUMN "allowed_locations" JSONB NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'cmdb_api_keys' AND column_name = 'allowed_ci_number_prefixes'
    ) THEN
        ALTER TABLE "cmdb_api_keys" ADD COLUMN "allowed_ci_number_prefixes" JSONB NULL DEFAULT NULL;
    END IF;
END $$;

-- 2. monitoring_api_tokens: Konfigurierbares CMDB-Auto-Link & CI-Scopes
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'monitoring_api_tokens' AND column_name = 'allow_cmdb_auto_link'
    ) THEN
        ALTER TABLE "monitoring_api_tokens" ADD COLUMN "allow_cmdb_auto_link" SMALLINT NOT NULL DEFAULT 1;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_ci_types'
    ) THEN
        ALTER TABLE "monitoring_api_tokens" ADD COLUMN "allowed_ci_types" JSONB NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_locations'
    ) THEN
        ALTER TABLE "monitoring_api_tokens" ADD COLUMN "allowed_locations" JSONB NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'monitoring_api_tokens' AND column_name = 'allowed_ci_number_prefixes'
    ) THEN
        ALTER TABLE "monitoring_api_tokens" ADD COLUMN "allowed_ci_number_prefixes" JSONB NULL DEFAULT NULL;
    END IF;
END $$;
