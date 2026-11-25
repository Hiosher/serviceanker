-- ============================================================================
-- Migration: 023_create_ssl_settings.sql
-- Feature: SSL/TLS-Zertifikatsverwaltung & HTTPS-Erzwingung (HSTS)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: system_settings vorbereiten
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[system_settings]', N'U') IS NULL
CREATE TABLE [system_settings] (
    [setting_key] NVARCHAR(100) NOT NULL PRIMARY KEY,
    [setting_value] NVARCHAR(MAX) NULL,
    [description] NVARCHAR(255) NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
) ;

-- Standardwerte für SSL/TLS & HTTPS-Erzwingung
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.certificate_installed')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.certificate_installed', '0', N'Gibt an, ob ein valides SSL/TLS-Zertifikat installiert ist (0/1)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.certificate_pem')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.certificate_pem', NULL, N'X.509-Zertifikat im PEM-Format');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.private_key_pem')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.private_key_pem', NULL, N'Privater Schlüssel zum Zertifikat (AES-256-GCM verschlüsselt)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.chain_pem')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.chain_pem', NULL, N'Optionale CA- oder Intermediate-Zertifikatskette');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.force_https')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.force_https', '0', N'Erzwingt systemweite HTTPS-Weiterleitung (301) aller Anfragen (0/1)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.hsts_enabled')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.hsts_enabled', '1', N'HTTP Strict Transport Security (HSTS) Header mitsenden (0/1)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.hsts_max_age')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.hsts_max_age', '31536000', N'HSTS max-age Gültigkeitsdauer in Sekunden (Standard: 31536000 = 1 Jahr)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.hsts_include_subdomains')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.hsts_include_subdomains', '1', N'HSTS includeSubDomains Flag mitsenden (0/1)');
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'ssl.hsts_preload')
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description]) VALUES ('ssl.hsts_preload', '0', N'HSTS preload Flag mitsenden (0/1)');

-- ----------------------------------------------------------------------------
-- 2. Berechtigung ssl.manage anlegen und Administrator zuweisen
-- ----------------------------------------------------------------------------
IF EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'ssl.manage')
    UPDATE [permissions] SET [module] = 'admin', [description] = N'SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten' WHERE [slug] = 'ssl.manage';
ELSE
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES ('ssl.manage', 'admin', N'SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten');

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] = 'ssl.manage'
  AND NOT EXISTS (SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]);
