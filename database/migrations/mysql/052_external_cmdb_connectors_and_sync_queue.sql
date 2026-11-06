-- ============================================================================
-- Migration: 052_external_cmdb_connectors_and_sync_queue.sql
-- Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
-- Dialekt: MySQL / MariaDB
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE `configuration_items`
    ADD COLUMN `external_source` VARCHAR(64) NULL AFTER `status`,
    ADD COLUMN `external_id` VARCHAR(128) NULL AFTER `external_source`,
    ADD COLUMN `external_url` VARCHAR(512) NULL AFTER `external_id`,
    ADD COLUMN `sync_status` VARCHAR(40) NOT NULL DEFAULT 'synced' AFTER `external_url`,
    ADD COLUMN `last_synced_at` DATETIME(3) NULL AFTER `sync_status`,
    ADD COLUMN `external_sync_hash` VARCHAR(64) NULL AFTER `last_synced_at`,
    ADD INDEX `idx_ci_external` (`external_source`, `external_id`);

CREATE TABLE IF NOT EXISTS `cmdb_external_connectors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(128) NOT NULL,
    `provider` VARCHAR(64) NOT NULL DEFAULT 'idoit',
    `api_url` VARCHAR(512) NOT NULL,
    `api_key_encrypted` TEXT NOT NULL,
    `tenant_id` VARCHAR(64) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sync_mode` VARCHAR(32) NOT NULL DEFAULT 'bidirectional',
    `sync_interval_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
    `attribute_mapping_json` LONGTEXT NULL,
    `filter_criteria_json` LONGTEXT NULL,
    `last_sync_run_at` DATETIME(3) NULL,
    `last_sync_status` VARCHAR(32) NULL,
    `last_error_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_connector_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cmdb_sync_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `connector_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `direction` VARCHAR(20) NOT NULL DEFAULT 'outbound',
    `operation` VARCHAR(64) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
    `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_retries` INT UNSIGNED NOT NULL DEFAULT 5,
    `last_error` TEXT NULL,
    `scheduled_at` DATETIME(3) NOT NULL,
    `processed_at` DATETIME(3) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_sync_queue_connector` FOREIGN KEY (`connector_id`) REFERENCES `cmdb_external_connectors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sync_queue_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_sync_queue_status_schedule` (`status`, `scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cmdb_sync_conflicts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `queue_id` INT UNSIGNED NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `conflict_type` VARCHAR(64) NOT NULL DEFAULT 'concurrent_modification',
    `local_payload_json` LONGTEXT NOT NULL,
    `remote_payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'open',
    `resolved_by` INT UNSIGNED NULL,
    `resolution_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME(3) NULL,
    CONSTRAINT `fk_conflict_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_conflict_queue` FOREIGN KEY (`queue_id`) REFERENCES `cmdb_sync_queue` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_conflict_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_conflict_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('cmdb.external.manage',            'cmdb', 'Externe CMDB-Connectors verwalten und Credentials pflegen'),
    ('cmdb.external.sync',              'cmdb', 'Manuelle CMDB-Synchronisation auslösen und Status prüfen'),
    ('cmdb.external.resolve_conflicts', 'cmdb', 'CMDB-Attributkonflikte einsehen und auflösen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('cmdb.external.manage', 'cmdb.external.sync', 'cmdb.external.resolve_conflicts');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN ('cmdb.external.sync', 'cmdb.external.resolve_conflicts');

SET FOREIGN_KEY_CHECKS = 1;

