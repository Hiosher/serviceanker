-- ============================================================================
-- Migration: 069_harden_security_dual_control_permissions.sql
-- Feature: Security Hardening - Erweiterung des 4-Augen-Prinzips auf sicherheitskritische Admin-Rechte
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

UPDATE `permissions`
SET `requires_dual_control` = 1
WHERE `slug` IN (
    'auth_security.manage',
    'ldap.manage',
    'scim.manage',
    'admin.database.manage',
    'mail_account.manage',
    'webhook.manage',
    'cmdb.external.manage',
    'system.modules.manage'
);

SET FOREIGN_KEY_CHECKS = 1;
