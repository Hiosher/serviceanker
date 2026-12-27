-- ============================================================================
-- Migration: 097_add_users_last_totp_time_step.sql (PostgreSQL 14+)
-- Sicherheitshärtung (SEC-05): Atomarer TOTP-Anti-Replay-Schutz auf DB-Ebene
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'users'
          AND column_name = 'last_totp_time_step'
    ) THEN
        ALTER TABLE "users"
            ADD COLUMN "last_totp_time_step" BIGINT NULL DEFAULT NULL;
    END IF;
END $$;
