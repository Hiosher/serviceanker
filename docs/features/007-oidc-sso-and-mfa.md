# [F-007] OIDC / OAuth2 Single Sign-On (SSO) & Multi-Faktor-Authentifizierung (MFA)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Desk
* **Verwandte Features:** [`F-003 (LDAP/LDAPS-Integration)`](003-ldap-integration-webgui.md), [`F-004 (Benutzer- & Rollenverwaltung)`](004-user-role-permission-management.md), [`F-005 (Microsoft Graph)`](005-ms-graph-mail-integration.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell unterstützt ServiceAnker die Authentifizierung über lokale Kennwörter sowie geplantes LDAP(S). In modernen Unternehmens- und Behördenumgebungen setzen Sicherheitsrichtlinien (z. B. BSI IT-Grundschutz, ISO 27001) jedoch zunehmend auf:
1. **Zentrales Single Sign-On (SSO):** Anmeldung über Cloud- und Enterprise-Identity-Provider (IdP) wie **Microsoft Entra ID (Azure AD)**, **Keycloak**, **Okta** oder **Google Workspace** mittels **OpenID Connect (OIDC)** und **OAuth 2.0 Authorization Code Flow mit PKCE**.
2. **Multi-Faktor-Authentifizierung (MFA):** Schutz administrativer und sicherheitskritischer Konten (insbesondere bei Notfall-Lokalkonten) vor Identitätsdiebstahl mittels zeitbasierter Einmalkennwörter (**TOTP nach RFC 6238**, z. B. Microsoft Authenticator, Google Authenticator, FreeOTP).
3. **Just-in-Time-Provisioning (JIT) & Claim-Mapping:** Neue Anwender werden beim ersten SSO-Login automatisch provisioniert; Rollen und Service-Center-Zuordnungen werden aus OIDC-Claims (z. B. `roles`, `groups`) abgeleitet.

```mermaid
flowchart TD
    User["Anwender / Browser"]
    Login["ServiceAnker Login-Maske"]
    IdP["OIDC Provider<br/>(Microsoft Entra ID / Keycloak)"]
    AuthSvc["OidcAuthService & TotpService"]
    DB[(MySQL 8 Database<br/>users, oidc_configs, audit_logs)]

    User -->|"Klick auf 'Mit Firmen-Konto anmelden'"| Login
    Login -->|"Redirect mit State & PKCE"| IdP
    IdP -->|"Authentifizierung & MFA"| User
    IdP -->|"Redirect mit Auth-Code"| Login
    Login -->|"Auth-Code einlösen (Backchannel)"| AuthSvc
    AuthSvc <-->|"Token & UserInfo Request"| IdP
    AuthSvc -->|"JIT-Provisioning / Session anlegen"| DB
```

### User Stories
* **Als Anwender** möchte ich mich mit einem Klick über das zentrale Firmenkonto (z. B. Entra ID / Keycloak) am ServiceAnker anmelden, ohne separate Zugangsdaten eingeben zu müssen.
* **Als Administrator** möchte ich OIDC-Provider in der WebGUI konfigurieren (Client-ID, Client-Secret, Discovery-URL/Metadata-Endpoint, Scopes, Claim-Mappings) und die Konfiguration interaktiv testen können.
* **Als Administrator** möchte ich für lokale Benutzerkonten (insbesondere Rollen `admin` und `revisor`) eine **Zwei-Faktor-Authentifizierung (TOTP)** verpflichtend vorschreiben oder optional aktivieren können inkl. Notfall-Wiederherstellungscodes (*Recovery Codes*).
* **Als Revisor** möchte ich lückenlos im Audit-Trail nachvollziehen können, welche Authentifizierungsmethode (`local`, `ldap`, `oidc`) bei einem Login verwendet wurde und wann MFA eingerichtet oder zurückgesetzt wurde.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: OIDC-Provider konfigurieren, MFA-Richtlinien festlegen, MFA für ausgesperrte Benutzer zurücksetzen. | `auth_security.manage` |
| **Alle Rollen** | Können ihr eigenes Konto mit TOTP-MFA verknüpfen (QR-Code-Scan & Verifizierung) und Recovery-Codes generieren. | `user.self_mfa` |
| **Revisor** | Revisionssicherer Lesezugriff auf Sicherheitskonfigurationen und Login-Audit-Logs. | `auth_security.view` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Migration: database/migrations/044_create_oidc_and_mfa.sql

CREATE TABLE IF NOT EXISTS `oidc_configs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider_name` VARCHAR(100) NOT NULL DEFAULT 'Enterprise SSO',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `discovery_url` VARCHAR(255) NOT NULL COMMENT 'Well-Known OpenID Configuration URL',
    `client_id` VARCHAR(150) NOT NULL,
    `client_secret_encrypted` TEXT NOT NULL COMMENT 'AES-256-GCM verschlüsselt',
    `scopes` VARCHAR(255) NOT NULL DEFAULT 'openid profile email',
    `claim_mapping` JSON NOT NULL COMMENT 'Zuordnung für email, name, groups, roles',
    `default_role_id` INT UNSIGNED NOT NULL,
    `enforce_mfa_roles` JSON NULL COMMENT 'Array von Rollen-Slugs mit MFA-Zwang bei lokalem Login',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_oidc_role` FOREIGN KEY (`default_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `users`
    ADD COLUMN `oidc_sub` VARCHAR(191) NULL UNIQUE AFTER `ldap_guid`,
    ADD COLUMN `totp_secret_encrypted` TEXT NULL AFTER `oidc_sub`,
    ADD COLUMN `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `totp_secret_encrypted`,
    ADD COLUMN `totp_recovery_codes_hash` JSON NULL AFTER `totp_enabled`;
```

---

## 4. Domänen-Schicht & Services

* **Enums & DTOs:** `App\Enums\AuthSource` (`LOCAL`, `LDAP`, `OIDC`), `SaveOidcConfigDto`, `OidcDiscoveryDto`, `OidcCallbackDto`.
* **Services:**
  * `OidcAuthService`: Führt PKCE-Verifikation durch, holt Discovery-Dokumente (`.well-known/openid-configuration`), validiert ID-Tokens und führt JIT-Provisioning durch.
  * `TotpService`: Erzeugt RFC-6238 Geheimschlüssel, generiert QR-Codes (ohne externe Cloud-Dienste rein lokal mittels SVG/Data-URI), verifiziert 6-stellige Codes mit Zeitfenster-Toleranz und verwaltet sichere Hash-Wiederherstellungscodes.
* **Transaktionen & Audit:** Atomare Speicherung von Sicherheits-Flags mit Protokollierung (`action: 'mfa_enabled'`, `'mfa_reset'`).

---

## 5. WebGUI & Controller

* `GET /auth/login` – Zeigt bei aktivem OIDC den Button *"Mit SSO anmelden"* an.
* `GET /auth/oidc/redirect` & `GET /auth/oidc/callback` – OpenID Connect Handshake.
* `GET /profile/mfa` & `POST /profile/mfa/enable` – Interaktive MFA-Einrichtung mit QR-Code und 6-stelligem Bestätigungscode.
* `GET /admin/security/sso` – Konfiguration des OIDC-Providers und Verbindungstest.

---

## 6. Abnahmekriterien

- [x] Reines natives PHP (`strict_types=1`, cURL, OpenSSL) ohne Third-Party-SDKs für OIDC & TOTP.
- [x] Schutz vor Replay-Attacken via OIDC-`state` und PKCE (`code_challenge` / `code_verifier`).
- [x] Lokale Admins können MFA erzwingen; Notfall-Codes werden nur einmalig im Hash-Format gespeichert.
- [x] Revisionssicherer Audit-Trail für alle Auth- und MFA-Events.
