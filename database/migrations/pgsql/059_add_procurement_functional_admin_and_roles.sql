-- ============================================================================
-- Migration: 059_add_procurement_functional_admin_and_roles.sql (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_requests"
    ADD COLUMN IF NOT EXISTS "functional_admin_user_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "functional_admin_type" VARCHAR(32) NOT NULL DEFAULT 'role',
    ADD COLUMN IF NOT EXISTS "functional_admin_value" VARCHAR(150) NOT NULL DEFAULT '';
