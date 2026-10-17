-- ============================================================================
-- Migration: 015_add_keywords_and_llm_deflection.sql
-- Feature: F-012 – Intelligenter Melder-Einstieg, Ticket-Deflection & Optionale LLM-Anbindung (Ollama)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Schlagwörter (Keywords) an kb_articles erweitern
-- ----------------------------------------------------------------------------
SET @col_kb_kw_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'kb_articles' AND column_name = 'keywords'
);
SET @sql_kb_kw = IF(@col_kb_kw_exists = 0,
    'ALTER TABLE `kb_articles` ADD COLUMN `keywords` VARCHAR(500) NULL COMMENT \'Kommaseparierte Schlagwörter & Synonyme für Deflection-Suche\' AFTER `category`',
    'SELECT 1'
);
PREPARE stmt_kb_kw FROM @sql_kb_kw;
EXECUTE stmt_kb_kw;
DEALLOCATE PREPARE stmt_kb_kw;

-- Volltext-Index auf KB-Artikel um Keywords erweitern
SET @idx_kb_search_exists = (
    SELECT COUNT(*) FROM information_schema.statistics 
    WHERE table_schema = DATABASE() AND table_name = 'kb_articles' AND index_name = 'idx_kb_search_v2'
);
SET @sql_kb_idx = IF(@idx_kb_search_exists = 0,
    'ALTER TABLE `kb_articles` ADD FULLTEXT INDEX `idx_kb_search_v2` (`title`, `content`, `keywords`)',
    'SELECT 1'
);
PREPARE stmt_kb_idx FROM @sql_kb_idx;
EXECUTE stmt_kb_idx;
DEALLOCATE PREPARE stmt_kb_idx;

-- ----------------------------------------------------------------------------
-- 2. Schlagwörter (Keywords) an service_catalog_items erweitern
-- ----------------------------------------------------------------------------
SET @col_sci_kw_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND column_name = 'keywords'
);
SET @sql_sci_kw = IF(@col_sci_kw_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `keywords` VARCHAR(500) NULL COMMENT \'Kommaseparierte Schlagwörter & Synonyme für Katalogsuche\' AFTER `description`',
    'SELECT 1'
);
PREPARE stmt_sci_kw FROM @sql_sci_kw;
EXECUTE stmt_sci_kw;
DEALLOCATE PREPARE stmt_sci_kw;

SET @idx_sci_search_exists = (
    SELECT COUNT(*) FROM information_schema.statistics 
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND index_name = 'idx_sci_search'
);
SET @sql_sci_idx = IF(@idx_sci_search_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD FULLTEXT INDEX `idx_sci_search` (`name`, `description`, `keywords`)',
    'SELECT 1'
);
PREPARE stmt_sci_idx FROM @sql_sci_idx;
EXECUTE stmt_sci_idx;
DEALLOCATE PREPARE stmt_sci_idx;

-- ----------------------------------------------------------------------------
-- 3. LLM-Konfiguration für optionale KI-Unterstützung (Ollama / OpenAI-kompatibel)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `llm_configurations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = Aus (nur SQL), 1 = Aktiv',
    `provider` VARCHAR(50) NOT NULL DEFAULT 'ollama' COMMENT 'App\\Enums\\LlmProvider: ollama, openai_compatible',
    `api_url` VARCHAR(255) NOT NULL DEFAULT 'http://localhost:11434' COMMENT 'URL des Ollama-Daemons oder API-Gateways',
    `model_name` VARCHAR(100) NOT NULL DEFAULT 'llama3.2' COMMENT 'Name des Modells, z.B. llama3.2, mistral, phi3',
    `api_key` VARCHAR(255) NULL COMMENT 'Optionaler Bearer-Token / API-Key',
    `timeout_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Strikter Timeout für Web-Requests (Sekunden)',
    `temperature` DECIMAL(3,2) NOT NULL DEFAULT 0.10 COMMENT 'Niedrige Temperatur für deterministische Klassifikation',
    `system_prompt` TEXT NULL COMMENT 'Instruktionen für die Keyword-/Intent-Extraktion',
    `last_tested_at` TIMESTAMP NULL DEFAULT NULL,
    `last_test_status` VARCHAR(50) NULL COMMENT 'success, connection_failed, timeout, model_not_found',
    `last_test_message` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Konfiguration vorbereiten (inaktiv)
INSERT INTO `llm_configurations` 
    (`id`, `is_enabled`, `provider`, `api_url`, `model_name`, `timeout_seconds`, `temperature`, `system_prompt`)
VALUES 
    (1, 0, 'ollama', 'http://localhost:11434', 'llama3.2', 2, 0.10, 
     'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.')
ON DUPLICATE KEY UPDATE `id` = `id`;

-- ----------------------------------------------------------------------------
-- 4. Tracking für Ticket-Deflection (Erfolgsmessung nach ITIL Continual Improvement)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_deflection_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL COMMENT 'FK users.id (NULL bei anonymem Zugriff)',
    `search_query` VARCHAR(255) NOT NULL COMMENT 'Ursprüngliche Eingabe des Melders',
    `matched_kb_article_id` INT UNSIGNED NULL COMMENT 'FK kb_articles.id',
    `matched_catalog_item_id` INT UNSIGNED NULL COMMENT 'FK service_catalog_items.id',
    `result_action` VARCHAR(40) NOT NULL COMMENT 'App\\Enums\\DeflectionAction: resolved_by_kb, service_selected, incident_created, abandoned',
    `llm_boosted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Wurden Treffer durch LLM-Analyse beeinflusst?',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tdl_action` (`result_action`),
    INDEX `idx_tdl_created` (`created_at`),
    CONSTRAINT `fk_tdl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tdl_kb` FOREIGN KEY (`matched_kb_article_id`) REFERENCES `kb_articles` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tdl_item` FOREIGN KEY (`matched_catalog_item_id`) REFERENCES `service_catalog_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('llm_config.manage', 'llm', 'LLM-Konfiguration für Smart Search und Intent Detection verwalten'),
    ('llm_config.view',   'llm', 'LLM-Konfiguration und Test-Status einsehen'),
    ('deflection.use',    'deflection', 'Intelligente Einstiegssuche und Ticket-Deflection nutzen'),
    ('deflection.view',   'deflection', 'Statistiken und Logs zur Ticket-Deflection einsehen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- Admin erhält vollen Zugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('llm_config.manage', 'llm_config.view', 'deflection.use', 'deflection.view');

-- Teamlead erhält Lese- und Nutzungszugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN ('llm_config.view', 'deflection.use', 'deflection.view');

-- Revisor erhält Lesezugriff auf LLM-Config und Deflection-Logs
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN ('llm_config.view', 'deflection.view');

-- Requester, Agent und Approver erhalten Nutzungsberechtigung für Deflection
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('requester', 'agent', 'approver') AND p.`slug` = 'deflection.use';

SET FOREIGN_KEY_CHECKS = 1;
