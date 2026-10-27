-- ============================================================================
-- Migration: 037_create_ai_task_configurations.sql (SQL Server)
-- Feature: F-027 - Modularer KI-Core & Task-basierte Modell- und Prompt-Konfiguration
-- ============================================================================

IF OBJECT_ID(N'ai_task_configurations', N'U') IS NULL
BEGIN
    CREATE TABLE [ai_task_configurations] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [task_key] NVARCHAR(50) NOT NULL UNIQUE,
        [is_enabled] BIT NOT NULL DEFAULT 1,
        [provider] NVARCHAR(50) NOT NULL DEFAULT 'ollama',
        [api_url] NVARCHAR(255) NULL,
        [model_name] NVARCHAR(100) NOT NULL,
        [temperature] DECIMAL(3,2) NOT NULL DEFAULT 0.20,
        [max_tokens] INT NOT NULL DEFAULT 500,
        [timeout_seconds] INT NOT NULL DEFAULT 3,
        [system_prompt] NVARCHAR(MAX) NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_task_active] ([task_key], [is_enabled])
    );
END;

IF NOT EXISTS (SELECT 1 FROM [ai_task_configurations] WHERE [task_key] = 'smart_search')
BEGIN
    INSERT INTO [ai_task_configurations] 
        ([task_key], [is_enabled], [provider], [model_name], [temperature], [max_tokens], [timeout_seconds], [system_prompt])
    VALUES 
        ('smart_search', 1, 'ollama', 'llama3.2', 0.05, 200, 2, 
         'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.');
END;

IF NOT EXISTS (SELECT 1 FROM [ai_task_configurations] WHERE [task_key] = 'ticket_reply')
BEGIN
    INSERT INTO [ai_task_configurations] 
        ([task_key], [is_enabled], [provider], [model_name], [temperature], [max_tokens], [timeout_seconds], [system_prompt])
    VALUES 
        ('ticket_reply', 1, 'ollama', 'mistral', 0.35, 600, 4, 
         'Du bist ein freundlicher, professioneller IT-Support-Mitarbeiter im Service Desk. Verfasse basierend auf dem Anliegen, der bisherigen Historie und den bereitgestellten Lösungshinweisen einen verständlichen, lösungsorientierten E-Mail-Antwortentwurf an den Melder. Antworte auf Deutsch und wahre eine respektvolle, hilfsbereite Tonalität.');
END;

IF NOT EXISTS (SELECT 1 FROM [ai_task_configurations] WHERE [task_key] = 'ticket_summary')
BEGIN
    INSERT INTO [ai_task_configurations] 
        ([task_key], [is_enabled], [provider], [model_name], [temperature], [max_tokens], [timeout_seconds], [system_prompt])
    VALUES 
        ('ticket_summary', 1, 'ollama', 'llama3.2', 0.20, 300, 3, 
         'Du bist ein präziser Ticket-Analyst. Fasse den folgenden Ticketverlauf kompakt in genau 3 Stichpunkten zusammen:\n1. Gemeldetes Kernproblem\n2. Bisher durchgeführte Maßnahmen\n3. Aktueller Stand / Nächster empfohlener Schritt.');
END;

IF NOT EXISTS (SELECT 1 FROM [ai_task_configurations] WHERE [task_key] = 'ticket_triage')
BEGIN
    INSERT INTO [ai_task_configurations] 
        ([task_key], [is_enabled], [provider], [model_name], [temperature], [max_tokens], [timeout_seconds], [system_prompt])
    VALUES 
        ('ticket_triage', 1, 'ollama', 'llama3.2', 0.10, 250, 2, 
         'Du bist ein ITIL-Triage-Experte. Klassifiziere das Ticket anhand von Betreff und Beschreibung. Gib ausschließlich kompaktes JSON zurück mit den Schlüsseln "ticket_type" (incident|service_request), "priority" (low|medium|high|critical) und "suggested_category".');
END;

IF NOT EXISTS (SELECT 1 FROM [ai_task_configurations] WHERE [task_key] = 'kb_draft')
BEGIN
    INSERT INTO [ai_task_configurations] 
        ([task_key], [is_enabled], [provider], [model_name], [temperature], [max_tokens], [timeout_seconds], [system_prompt])
    VALUES 
        ('kb_draft', 1, 'ollama', 'mistral', 0.30, 800, 5, 
         'Erstelle aus der Lösung dieses gelösten Tickets einen strukturierten Wissensdatenbank-Artikelentwurf in sauberem Markdown. Gliedere in:\n# Problembeschreibung\n# Ursache\n# Schritt-für-Schritt-Lösung\nEntferne zwingend alle personenbezogenen Daten (PII wie Namen, IP-Adressen, E-Mail-Adressen).');
END;

IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'module.ai_assistant.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('module.ai_assistant.enabled', '1', 'Künstliche Intelligenz & LLM-Assistenz');
END;
