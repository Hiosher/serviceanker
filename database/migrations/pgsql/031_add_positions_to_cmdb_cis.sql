-- ============================================================================
-- Migration: 031_add_positions_to_cmdb_cis.sql (PostgreSQL)
-- CMDB Erweiterung: Stellen aus der Organisation als Verantwortliche
-- (Fachverantwortlicher, Technischer Verantwortlicher, Berechtigungsmanager)
-- ============================================================================

ALTER TABLE "configuration_items"
    ADD COLUMN IF NOT EXISTS "business_owner_position_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "technical_owner_position_id" INTEGER NULL,
    ADD COLUMN IF NOT EXISTS "access_manager_position_id" INTEGER NULL;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_business_owner_pos') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_business_owner_pos" FOREIGN KEY ("business_owner_position_id") REFERENCES "org_positions"("id") ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_technical_owner_pos') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_technical_owner_pos" FOREIGN KEY ("technical_owner_position_id") REFERENCES "org_positions"("id") ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_ci_access_manager_pos') THEN
        ALTER TABLE "configuration_items"
            ADD CONSTRAINT "fk_ci_access_manager_pos" FOREIGN KEY ("access_manager_position_id") REFERENCES "org_positions"("id") ON DELETE SET NULL;
    END IF;
END $$;
