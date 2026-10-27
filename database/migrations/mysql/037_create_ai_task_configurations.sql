-- ============================================================================
-- Migration: 037_create_ai_task_configurations.sql
-- Feature: F-027 - Modularer KI-Core & Task-basierte Modell- und Prompt-Konfiguration
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `ai_task_configurations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_key` VARCHAR(50) NOT NULL UNIQUE COMMENT 'App\\Enums\\AiTask: smart_search, ticket_reply, ticket_summary, ticket_triage, kb_draft',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Task aktiv, 0 = Task deaktiviert',
    `provider` VARCHAR(50) NOT NULL DEFAULT 'ollama' COMMENT 'App\\Enums\\LlmProvider: ollama, openai_compatible',
    `api_url` VARCHAR(255) NULL COMMENT 'Optionale abweichende URL (NULL = erbt globale Provider-URL)',
    `model_name` VARCHAR(100) NOT NULL COMMENT 'Zugeordnetes Sprachmodell',
    `temperature` DECIMAL(3,2) NOT NULL DEFAULT 0.20 COMMENT 'Temperatur für diesen spezifischen Task',
    `max_tokens` SMALLINT UNSIGNED NOT NULL DEFAULT 500 COMMENT 'Maximale Antwortlänge',
    `timeout_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Timeout in Sekunden',
    `system_prompt` TEXT NOT NULL COMMENT 'Aufgabenspezifischer System-Prompt mit Variablen',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_task_active` (`task_key`, `is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial-Tasks anlegen
INSERT INTO `ai_task_configurations` 
    (`task_key`, `is_enabled`, `provider`, `model_name`, `temperature`, `max_tokens`, `timeout_seconds`, `system_prompt`)
VALUES 
    ('smart_search', 1, 'ollama', 'llama3.2', 0.05, 200, 2, 
     'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.'),
    
    ('ticket_reply', 1, 'ollama', 'mistral', 0.35, 600, 4, 
     'Du bist ein freundlicher, professioneller IT-Support-Mitarbeiter im Service Desk. Verfasse basierend auf dem Anliegen, der bisherigen Historie und den bereitgestellten Lösungshinweisen einen verständlichen, lösungsorientierten E-Mail-Antwortentwurf an den Melder. Antworte auf Deutsch und wahre eine respektvolle, hilfsbereite Tonalität.'),
    
    ('ticket_summary', 1, 'ollama', 'llama3.2', 0.20, 300, 3, 
     'Du bist ein präziser Ticket-Analyst. Fasse den folgenden Ticketverlauf kompakt in genau 3 Stichpunkten zusammen:\n1. Gemeldetes Kernproblem\n2. Bisher durchgeführte Maßnahmen\n3. Aktueller Stand / Nächster empfohlener Schritt.'),
    
    ('ticket_triage', 1, 'ollama', 'llama3.2', 0.10, 250, 2, 
     'Du bist ein ITIL-Triage-Experte. Klassifiziere das Ticket anhand von Betreff und Beschreibung. Gib ausschließlich kompaktes JSON zurück mit den Schlüsseln "ticket_type" (incident|service_request), "priority" (low|medium|high|critical) und "suggested_category".'),
    
    ('kb_draft', 1, 'ollama', 'mistral', 0.30, 800, 5, 
     'Erstelle aus der Lösung dieses gelösten Tickets einen strukturierten Wissensdatenbank-Artikelentwurf in sauberem Markdown. Gliedere in:\n# Problembeschreibung\n# Ursache\n# Schritt-für-Schritt-Lösung\nEntferne zwingend alle personenbezogenen Daten (PII wie Namen, IP-Adressen, E-Mail-Adressen).')
ON DUPLICATE KEY UPDATE `task_key` = `task_key`;

-- 2. Initiale Standard-Einstellung für das Modul in system_settings sicherstellen
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES ('module.ai_assistant.enabled', '1', 'Künstliche Intelligenz & LLM-Assistenz')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

SET FOREIGN_KEY_CHECKS = 1;
