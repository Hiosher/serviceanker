-- ============================================================================
-- Migration: 055_add_procurement_ownership_and_triage_support.sql
-- Feature: F-046 - Rollen- und Stellen-Zuständigkeiten sowie Triage-Phase (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "business_owner_type" VARCHAR(32) NOT NULL DEFAULT 'role',
    ADD COLUMN IF NOT EXISTS "business_owner_value" VARCHAR(150) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS "technical_owner_type" VARCHAR(32) NOT NULL DEFAULT 'role',
    ADD COLUMN IF NOT EXISTS "technical_owner_value" VARCHAR(150) NOT NULL DEFAULT '';
