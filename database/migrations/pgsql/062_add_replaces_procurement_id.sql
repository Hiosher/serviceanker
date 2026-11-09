-- ============================================================================
-- Migration: 062_add_replaces_procurement_id.sql
-- Feature: F-049 - Anwendungsbeschaffung Neuantrag aus abgelehntem Vorgang (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "replaces_procurement_id" INTEGER NULL REFERENCES "app_procurement_requests"("id") ON DELETE SET NULL;
