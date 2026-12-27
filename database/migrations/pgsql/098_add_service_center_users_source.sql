-- ============================================================================
-- Migration: 098_add_service_center_users_source.sql (PostgreSQL 14+)
-- Sicherheitshärtung (SA-C01): Herkunftskennzeichnung (`manual` | `ldap` | `scim`)
-- für Service-Center-Mitgliedschaften zur fail-closed Gruppenentzugs-Synchronisation
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'service_center_users'
          AND column_name = 'source'
    ) THEN
        ALTER TABLE "service_center_users"
            ADD COLUMN "source" VARCHAR(20) NOT NULL DEFAULT 'manual';
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_scu_user_source"
    ON "service_center_users" ("user_id", "source");
