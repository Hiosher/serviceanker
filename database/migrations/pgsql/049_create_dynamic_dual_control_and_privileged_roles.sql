-- ============================================================================
-- Migration: 049_create_dynamic_dual_control_and_privileged_roles.sql (PostgreSQL)
-- Feature: F-042 - Dynamische 4-Augen-Prinzip-Verwaltung (4AP) für Berechtigungen und privilegierte Rollen
-- ============================================================================

-- 1. Spalte requires_dual_control in Tabelle permissions ergänzen
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns 
        WHERE table_name = 'permissions' AND column_name = 'requires_dual_control'
    ) THEN
        ALTER TABLE "permissions" ADD COLUMN "requires_dual_control" SMALLINT NOT NULL DEFAULT 0;
    END IF;
END $$;

UPDATE "permissions" SET "requires_dual_control" = 1 WHERE "slug" = 'audit.view_ip';

-- 2. Tabelle permission_grant_requests für privilegierte Rollenzuweisungen erweitern
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns 
        WHERE table_name = 'permission_grant_requests' AND column_name = 'grant_type'
    ) THEN
        ALTER TABLE "permission_grant_requests" ADD COLUMN "grant_type" VARCHAR(30) NOT NULL DEFAULT 'permission';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns 
        WHERE table_name = 'permission_grant_requests' AND column_name = 'target_user_id'
    ) THEN
        ALTER TABLE "permission_grant_requests" ADD COLUMN "target_user_id" INTEGER NULL;
        ALTER TABLE "permission_grant_requests" ADD CONSTRAINT "fk_pgr_target_user" FOREIGN KEY ("target_user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE;
    END IF;
END $$;

ALTER TABLE "permission_grant_requests" ALTER COLUMN "permission_slug" DROP NOT NULL;

CREATE INDEX IF NOT EXISTS "idx_pgr_type_status" ON "permission_grant_requests" ("grant_type", "status");

