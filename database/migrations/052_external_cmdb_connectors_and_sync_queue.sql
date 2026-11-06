-- ============================================================================
-- Migration: 052_external_cmdb_connectors_and_sync_queue.sql
-- Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: configuration_items erweitern (Federated CMDB Attribute)
-- ----------------------------------------------------------------------------
ALTER TABLE `configuration_items`
    ADD COLUMN `external_source` VARCHAR(64) NULL AFTER `status`,
    ADD COLUMN `external_id` VARCHAR(128) NULL AFTER `external_source`,
    ADD COLUMN `external_url` VARCHAR(512) NULL AFTER `external_id`,
    ADD COLUMN `sync_status` VARCHAR(40) NOT NULL DEFAULT 'synced' AFTER `external_url`,
    ADD COLUMN `last_synced_at` DATETIME(3) NULL AFTER `sync_status`,
    ADD COLUMN `external_sync_hash` VARCHAR(64) NULL AFTER `last_synced_at`,
    ADD INDEX `idx_ci_external` (`external_source`, `external_id`);

-- ----------------------------------------------------------------------------
-- 2. Tabelle: cmdb_external_connectors (Verbindungsprofile)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cmdb_external_connectors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(128) NOT NULL COMMENT 'Anzeigename des Quellsystems, z.B. i-doit RZ-Betrieb',
    `provider` VARCHAR(64) NOT NULL DEFAULT 'idoit' COMMENT 'idoit, snipeit, generic_rest',
    `api_url` VARCHAR(512) NOT NULL COMMENT 'API-Endpunkt (z.B. https://cmdb.firma.local/src/jsonrpc.php)',
    `api_key_encrypted` TEXT NOT NULL COMMENT 'API-Token / Key für Authentifizierung',
    `tenant_id` VARCHAR(64) NULL COMMENT 'Optionale Mandanten-ID',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Aktiv, 0 = Pausiert',
    `sync_mode` VARCHAR(32) NOT NULL DEFAULT 'bidirectional' COMMENT 'read_only, bidirectional',
    `sync_interval_minutes` INT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'Abrufintervall in Minuten',
    `attribute_mapping_json` LONGTEXT NULL COMMENT 'Mapping von Kategorien & Feldern',
    `filter_criteria_json` LONGTEXT NULL COMMENT 'Objekttypen / Filterregeln',
    `last_sync_run_at` DATETIME(3) NULL COMMENT 'Zeitpunkt des letzten Sync-Laufs',
    `last_sync_status` VARCHAR(32) NULL COMMENT 'success, failed',
    `last_error_message` TEXT NULL COMMENT 'Fehlermeldung des letzten Laufs',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_connector_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: cmdb_sync_queue (Asynchroner Outbound Write-Back Puffer)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cmdb_sync_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `connector_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `direction` VARCHAR(20) NOT NULL DEFAULT 'outbound',
    `operation` VARCHAR(64) NOT NULL COMMENT 'change_execution, status_update, force_local',
    `payload_json` LONGTEXT NOT NULL COMMENT 'JSON-Payload der modifizierten Attribute',
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT 'pending, processing, completed, failed, conflict',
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

-- ----------------------------------------------------------------------------
-- 4. Tabelle: cmdb_sync_conflicts (Kollisionen bei gleichzeitigen Änderungen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cmdb_sync_conflicts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `queue_id` INT UNSIGNED NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `conflict_type` VARCHAR(64) NOT NULL DEFAULT 'concurrent_modification',
    `local_payload_json` LONGTEXT NOT NULL,
    `remote_payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'open' COMMENT 'open, resolved_local, resolved_remote, ignored',
    `resolved_by` INT UNSIGNED NULL,
    `resolution_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME(3) NULL,
    CONSTRAINT `fk_conflict_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_conflict_queue` FOREIGN KEY (`queue_id`) REFERENCES `cmdb_sync_queue` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_conflict_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_conflict_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. RBAC-Berechtigungen registrieren
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('cmdb.external.manage',            'cmdb', 'Externe CMDB-Connectors verwalten und Credentials pflegen'),
    ('cmdb.external.sync',              'cmdb', 'Manuelle CMDB-Synchronisation auslösen und Status prüfen'),
    ('cmdb.external.resolve_conflicts', 'cmdb', 'CMDB-Attributkonflikte einsehen und auflösen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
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

