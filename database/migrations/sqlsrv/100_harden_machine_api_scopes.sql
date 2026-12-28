-- ============================================================================
-- Migration: 100_harden_machine_api_scopes.sql (MS SQL Server 2017+)
-- Feature: F-119 - Härtung externer Angriffsvektoren (M-03: Granulare
--                  Maschinen-API-Scopes für CMDB- & Monitoring-Tokens)
-- ============================================================================

-- 1. cmdb_api_keys: Granulare Endpunkt-, Standort- & CI-Nummernpräfix-Scopes
IF COL_LENGTH('cmdb_api_keys', 'allowed_endpoints') IS NULL
    ALTER TABLE [cmdb_api_keys] ADD [allowed_endpoints] NVARCHAR(MAX) NULL DEFAULT NULL;

IF COL_LENGTH('cmdb_api_keys', 'allowed_locations') IS NULL
    ALTER TABLE [cmdb_api_keys] ADD [allowed_locations] NVARCHAR(MAX) NULL DEFAULT NULL;

IF COL_LENGTH('cmdb_api_keys', 'allowed_ci_number_prefixes') IS NULL
    ALTER TABLE [cmdb_api_keys] ADD [allowed_ci_number_prefixes] NVARCHAR(MAX) NULL DEFAULT NULL;

-- 2. monitoring_api_tokens: Konfigurierbares CMDB-Auto-Link & CI-Scopes
IF COL_LENGTH('monitoring_api_tokens', 'allow_cmdb_auto_link') IS NULL
BEGIN
    ALTER TABLE [monitoring_api_tokens]
        ADD [allow_cmdb_auto_link] BIT NOT NULL CONSTRAINT [DF_monitoring_api_tokens_allow_cmdb_auto_link] DEFAULT 1;
END;

IF COL_LENGTH('monitoring_api_tokens', 'allowed_ci_types') IS NULL
    ALTER TABLE [monitoring_api_tokens] ADD [allowed_ci_types] NVARCHAR(MAX) NULL DEFAULT NULL;

IF COL_LENGTH('monitoring_api_tokens', 'allowed_locations') IS NULL
    ALTER TABLE [monitoring_api_tokens] ADD [allowed_locations] NVARCHAR(MAX) NULL DEFAULT NULL;

IF COL_LENGTH('monitoring_api_tokens', 'allowed_ci_number_prefixes') IS NULL
    ALTER TABLE [monitoring_api_tokens] ADD [allowed_ci_number_prefixes] NVARCHAR(MAX) NULL DEFAULT NULL;
