-- ============================================================================
-- Migration: 097_add_users_last_totp_time_step.sql
-- Sicherheitshärtung (SEC-05): Atomarer TOTP-Anti-Replay-Schutz auf DB-Ebene
-- ============================================================================

SET NAMES utf8mb4;

SET @col_totp_step_cnt = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'last_totp_time_step'
);
SET @sql_totp_step = IF(
    @col_totp_step_cnt = 0,
    'ALTER TABLE `users` ADD COLUMN `last_totp_time_step` BIGINT NULL DEFAULT NULL COMMENT ''Zuletzt akzeptierter TOTP-Zeitschritt (floor(epoch/30)) für atomaren Anti-Replay-Schutz'' AFTER `totp_recovery_codes_hash`',
    'SELECT 1'
);
PREPARE stmt_totp_step FROM @sql_totp_step;
EXECUTE stmt_totp_step;
DEALLOCATE PREPARE stmt_totp_step;
