-- ============================================================================
-- Migration: 087_add_service_center_teamlead_scope.sql (PostgreSQL 14+)
-- Beschreibung: Service-Center-gebundene Teamlead-Steuerung (member_role)
--               für direkte Zuordnungen, SC-Gruppen und LDAP-Mappings (F-095)
-- ============================================================================

-- 1. service_center_users.member_role ('agent' | 'lead')
ALTER TABLE "service_center_users"
    ADD COLUMN IF NOT EXISTS "member_role" VARCHAR(20) NOT NULL DEFAULT 'agent';

CREATE INDEX IF NOT EXISTS "idx_scu_center_role"
    ON "service_center_users" ("service_center_id", "member_role");

-- 2. service_center_groups.member_role ('agent' | 'lead')
ALTER TABLE "service_center_groups"
    ADD COLUMN IF NOT EXISTS "member_role" VARCHAR(20) NOT NULL DEFAULT 'agent';

CREATE INDEX IF NOT EXISTS "idx_scg_center_role"
    ON "service_center_groups" ("service_center_id", "member_role");

-- 3. ldap_group_mappings.target_member_role ('agent' | 'lead')
ALTER TABLE "ldap_group_mappings"
    ADD COLUMN IF NOT EXISTS "target_member_role" VARCHAR(20) NOT NULL DEFAULT 'agent';

-- 4. Idempotente Bestandsdaten-Migration (Zero-Breakage Upgrade)
UPDATE "service_center_users" scu
SET "member_role" = 'lead'
FROM "users" u
INNER JOIN "roles" r ON r."id" = u."role_id"
WHERE scu."user_id" = u."id"
  AND scu."member_role" = 'agent'
  AND (r."slug" = 'teamlead' OR r."base_role" = 'teamlead');

UPDATE "ldap_group_mappings" lgm
SET "target_member_role" = 'lead'
FROM "roles" r
WHERE lgm."target_role_id" = r."id"
  AND lgm."target_service_center_id" IS NOT NULL
  AND lgm."target_member_role" = 'agent'
  AND (r."slug" = 'teamlead' OR r."base_role" = 'teamlead');
