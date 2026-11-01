-- ============================================================================
-- Migration: 044_create_oidc_and_mfa.sql (SQL Server)
-- Feature: F-007 - OIDC / OAuth2 Single Sign-On (SSO) & Multi-Faktor-Authentifizierung (MFA)
-- ============================================================================

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'oidc_configs')
BEGIN
    CREATE TABLE [oidc_configs] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [provider_name] NVARCHAR(100) NOT NULL DEFAULT 'Enterprise SSO',
        [is_enabled] TINYINT NOT NULL DEFAULT 0,
        [discovery_url] NVARCHAR(255) NOT NULL,
        [client_id] NVARCHAR(150) NOT NULL,
        [client_secret_encrypted] NVARCHAR(MAX) NOT NULL,
        [scopes] NVARCHAR(255) NOT NULL DEFAULT 'openid profile email',
        [claim_mapping] NVARCHAR(MAX) NOT NULL,
        [default_role_id] INT NOT NULL,
        [enforce_mfa_roles] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_oidc_role] FOREIGN KEY ([default_role_id]) REFERENCES [roles] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[users]') AND name = 'oidc_sub')
BEGIN
    ALTER TABLE [users] ADD [oidc_sub] NVARCHAR(191) NULL;
    CREATE UNIQUE INDEX [uk_users_oidc_sub] ON [users] ([oidc_sub]) WHERE [oidc_sub] IS NOT NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[users]') AND name = 'totp_secret_encrypted')
BEGIN
    ALTER TABLE [users] ADD [totp_secret_encrypted] NVARCHAR(MAX) NULL;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[users]') AND name = 'totp_enabled')
BEGIN
    ALTER TABLE [users] ADD [totp_enabled] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[users]') AND name = 'totp_recovery_codes_hash')
BEGIN
    ALTER TABLE [users] ADD [totp_recovery_codes_hash] NVARCHAR(MAX) NULL;
END;

-- Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('auth_security.manage', 'auth_security', 'OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen'),
    ('auth_security.view', 'auth_security', 'Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen'),
    ('user.self_mfa', 'auth_security', 'Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren')
) AS source ([slug], [module], [description])
ON (target.[slug] = source.[slug])
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description])
    VALUES (source.[slug], source.[module], source.[description]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'auth_security.manage', 'auth_security.view', 'user.self_mfa'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'auth_security.view', 'user.self_mfa'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('teamlead', 'agent', 'approver', 'requester') AND p.[slug] IN (
    'user.self_mfa'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

