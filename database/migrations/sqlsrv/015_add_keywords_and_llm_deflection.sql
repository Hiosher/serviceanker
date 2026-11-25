-- ============================================================================
-- Migration: 015_add_keywords_and_llm_deflection.sql
-- Feature: F-012 – Intelligenter Melder-Einstieg, Ticket-Deflection & Optionale LLM-Anbindung (Ollama)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Schlagwörter (Keywords) an kb_articles erweitern
-- ----------------------------------------------------------------------------
IF COL_LENGTH('kb_articles', 'keywords') IS NULL
    ALTER TABLE [kb_articles] ADD [keywords] NVARCHAR(500) NULL;

-- ----------------------------------------------------------------------------
-- 2. Schlagwörter (Keywords) an service_catalog_items erweitern
-- ----------------------------------------------------------------------------
IF COL_LENGTH('service_catalog_items', 'keywords') IS NULL
    ALTER TABLE [service_catalog_items] ADD [keywords] NVARCHAR(500) NULL;

-- ----------------------------------------------------------------------------
-- 3. LLM-Konfiguration für optionale KI-Unterstützung (Ollama / OpenAI-kompatibel)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[llm_configurations]', N'U') IS NULL
CREATE TABLE [llm_configurations] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [is_enabled] BIT NOT NULL DEFAULT 0,
    [provider] NVARCHAR(50) NOT NULL DEFAULT 'ollama',
    [api_url] NVARCHAR(255) NOT NULL DEFAULT 'http://localhost:11434',
    [model_name] NVARCHAR(100) NOT NULL DEFAULT 'llama3.2',
    [api_key] NVARCHAR(255) NULL,
    [timeout_seconds] INT NOT NULL DEFAULT 2,
    [temperature] DECIMAL(3,2) NOT NULL DEFAULT 0.10,
    [system_prompt] NVARCHAR(MAX) NULL,
    [last_tested_at] DATETIME2 NULL DEFAULT NULL,
    [last_test_status] NVARCHAR(50) NULL,
    [last_test_message] NVARCHAR(255) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
) ;

-- Standard-Konfiguration vorbereiten (inaktiv)
IF NOT EXISTS (SELECT 1 FROM [llm_configurations] WHERE [id] = 1)
BEGIN
    SET IDENTITY_INSERT [llm_configurations] ON;
    INSERT INTO [llm_configurations]
        ([id], [is_enabled], [provider], [api_url], [model_name], [timeout_seconds], [temperature], [system_prompt])
    VALUES
        (1, 0, 'ollama', 'http://localhost:11434', 'llama3.2', 2, 0.10,
         N'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.');
    SET IDENTITY_INSERT [llm_configurations] OFF;
END;

-- ----------------------------------------------------------------------------
-- 4. Tracking für Ticket-Deflection (Erfolgsmessung nach ITIL Continual Improvement)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_deflection_logs]', N'U') IS NULL
CREATE TABLE [ticket_deflection_logs] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [user_id] INT NULL,
    [search_query] NVARCHAR(255) NOT NULL,
    [matched_kb_article_id] INT NULL,
    [matched_catalog_item_id] INT NULL,
    [result_action] NVARCHAR(40) NOT NULL,
    [llm_boosted] BIT NOT NULL DEFAULT 0,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    INDEX [idx_tdl_action] ([result_action]),
    INDEX [idx_tdl_created] ([created_at]),
    CONSTRAINT [fk_tdl_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL,
    CONSTRAINT [fk_tdl_kb] FOREIGN KEY ([matched_kb_article_id]) REFERENCES [kb_articles] ([id]) ON DELETE SET NULL,
    CONSTRAINT [fk_tdl_item] FOREIGN KEY ([matched_catalog_item_id]) REFERENCES [service_catalog_items] ([id]) ON DELETE SET NULL
) ;

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'llm_config.manage')
    UPDATE [permissions] SET [module] = 'llm', [description] = N'LLM-Konfiguration für Smart Search und Intent Detection verwalten' WHERE [slug] = 'llm_config.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('llm_config.manage', 'llm', N'LLM-Konfiguration für Smart Search und Intent Detection verwalten');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'llm_config.view')
    UPDATE [permissions] SET [module] = 'llm', [description] = N'LLM-Konfiguration und Test-Status einsehen' WHERE [slug] = 'llm_config.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('llm_config.view', 'llm', N'LLM-Konfiguration und Test-Status einsehen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'deflection.use')
    UPDATE [permissions] SET [module] = 'deflection', [description] = N'Intelligente Einstiegssuche und Ticket-Deflection nutzen' WHERE [slug] = 'deflection.use';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('deflection.use', 'deflection', N'Intelligente Einstiegssuche und Ticket-Deflection nutzen');

IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'deflection.view')
    UPDATE [permissions] SET [module] = 'deflection', [description] = N'Statistiken und Logs zur Ticket-Deflection einsehen' WHERE [slug] = 'deflection.view';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('deflection.view', 'deflection', N'Statistiken und Logs zur Ticket-Deflection einsehen');

-- Admin erhält vollen Zugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('llm_config.manage', 'llm_config.view', 'deflection.use', 'deflection.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Teamlead erhält Lese- und Nutzungszugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN ('llm_config.view', 'deflection.use', 'deflection.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Revisor erhält Lesezugriff auf LLM-Config und Deflection-Logs
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN ('llm_config.view', 'deflection.view')
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);

-- Alle Rollen erhalten standardmäßig die Nutzungsberechtigung für Deflection (deflection.use)
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] = 'deflection.use'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
