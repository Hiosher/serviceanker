# [F-034] SCIM 2.0 Enterprise Identity Provisioning API (RFC 7643 / RFC 7644)

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Information Security Management, Service Desk, Workforce & Talent Management
* **Verwandte Features:** [`F-003 (LDAP/LDAPS-Integration)`](003-ldap-integration-webgui.md), [`F-004 (Benutzer- & Rollenverwaltung)`](004-user-role-permission-management.md), [`F-007 (OIDC / SSO & MFA)`](007-oidc-sso-and-mfa.md), [`F-014 (Identity & Rights Management IRM)`](014-identity-and-rights-management-irm.md), [`F-019 (Modulverwaltung)`](019-modular-architecture-and-module-management.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell synchronisiert **ServiceAnker** Benutzerdaten entweder periodisch über geplante CLI-Cronjobs (`bin/ldap_sync.php`) oder per Just-in-Time-Provisioning beim interaktiven Login.
In modernen Enterprise-Architekturen mit zentralen Identity Providern (IdP) wie **Microsoft Entra ID (Azure AD)**, **Okta**, **PingIdentity** oder **OneLogin** fordern Sicherheitsrichtlinien (z. B. BSI IT-Grundschutz, ISO 27001) jedoch:
1. **Echtzeit-Deprovisionierung bei Mitarbeiteraustritt:** Scheidet ein Mitarbeiter aus dem Unternehmen aus, muss dessen Konto im ITSM-System sofort und ohne Verzögerung durch den IdP gesperrt (`is_active = 0`) werden, um unberechtigten Zugriff zu unterbinden.
2. **Standardisiertes Inbound-Push (SCIM 2.0):** Anstatt dass die Zielanwendung die Identitäten per Polling abfragt, pusht der Identity Provider Benutzer-, Attribut- und Gruppenänderungen direkt per REST über den IETF-Standard **SCIM 2.0 (RFC 7643 & RFC 7644)**.
3. **Automatisierte Service-Center- & Rollenzuweisung:** Gruppenmitgliedschaften im IdP werden über konfigurierbare Mapping-Regeln automatisch in ITIL-Rollen (`roles`) und Service-Center-Mitgliedschaften übersetzt.
4. **Optionale Modul-Steuerung:** Für On-Premises-Kunden ohne Cloud-IdP muss die SCIM-Schnittstelle in den Systemeinstellungen optional aktivierbar oder deaktivierbar sein (`SystemModule::SCIM`).

```mermaid
flowchart TD
    IdP["Enterprise Cloud IdP\n(Microsoft Entra ID / Okta)"] -->|"POST /api/scim/v2/Users (Neuanlage)"| ScimApi["SCIM 2.0 REST Controller\n(Bearer Token Auth)"]
    IdP -->|"PATCH /api/scim/v2/Users/{id} (Deaktivierung)"| ScimApi
    IdP -->|"PUT /api/scim/v2/Groups/{id} (Gruppen-Sync)"| ScimApi

    ScimApi --> ScimSvc["ScimProvisioningService"]
    ScimSvc --> UserSvc["UserService & IrmService"]
    UserSvc --> DB[(ServiceAnker DB\nusers, roles, service_center_agents)]
    ScimSvc --> Audit["Append-Only Audit-Trail\n(Aktion: scim_user_created / disabled)"]
```

### User Stories
* **Als Chief Information Security Officer (CISO)** möchte ich, dass Benutzerkonten bei Entzug der Berechtigung im zentralen IdP via SCIM in Sekundenschnelle im ServiceAnker gesperrt werden.
* **Als Administrator** möchte ich im Admin-Bereich langlebige SCIM-Bearer-Tokens generieren, mit Ablaufdaten versehen und bei Bedarf widerrufen können.
* **Als Administrator** möchte ich Attribut- und Gruppen-Mappings zwischen SCIM-Attributen und ServiceAnker-Rollen bzw. Service-Centern über die WebGUI konfigurieren.
* **Als Administrator** möchte ich das SCIM-Modul in den Systemeinstellungen über das Vier-Augen-Prinzip aktivieren oder deaktivieren können.
* **Als Revisor** möchte ich jede über die SCIM-Schnittstelle durchgeführte Benutzer- und Gruppenmodifikation revisionssicher im Audit-Log nachvollziehen können.

---

## 2. Modul-Steuerung & Feature-Toggle (Systemeinstellungen)

* **Enum-Erweiterung:** `App\Enums\SystemModule::SCIM = 'scim'`
* **Konfigurations-Key (`system_settings`):** `module.scim.enabled` (Standard: `0` / opt-in)
* **Umgebungsvariable (`.env`):** `MODULE_SCIM_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Aktivierung oder Deaktivierung unter `/admin/modules` unterliegt dem Vier-Augen-Prinzip.
* **Verhalten bei Deaktivierung (`isEnabled() === false`):**
  * Alle API-Aufrufe an `/api/scim/v2/*` antworten mit HTTP 503 Service Unavailable bzw. dem standardisierten SCIM-Fehler-Payload (`scimType: "module_disabled"`).
  * Der Administrationsmenüpunkt **„SCIM 2.0 Provisioning“** (`/admin/scim`) wird in den Systemeinstellungen ausgeblendet.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modul-Aktivierung, Erzeugung & Widerruf von SCIM-Tokens, Mapping-Verwaltung. | `scim.manage`, `module.manage` |
| **Revisor** | Lesender Zugriff auf SCIM-Konfigurationen, Token-Status und Audit-Logs. | `scim.view`, `audit.view` |
| **Alle anderen** | Kein Zugriff auf SCIM-Endpunkte oder Konfigurationen (reine M2M-Schnittstelle). | – |

---

## 4. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/042_create_scim_provisioning.sql`:

```sql
-- 1. Tabelle für SCIM API-Tokens
CREATE TABLE IF NOT EXISTS `scim_api_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'z. B. Entra ID Provisioning Agent',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 Hash des Bearer Tokens',
    `token_prefix` VARCHAR(16) NOT NULL COMMENT 'Sichtbare Anfangszeichen für Erkennung',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` TIMESTAMP NULL,
    `last_used_at` TIMESTAMP NULL,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_scim_token_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für SCIM Gruppen- und Rollen-Mappings
CREATE TABLE IF NOT EXISTS `scim_group_mappings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `scim_group_name` VARCHAR(150) NOT NULL UNIQUE COMMENT 'Name der Gruppe im IdP',
    `target_role_id` INT UNSIGNED NOT NULL,
    `target_service_center_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_scim_map_role` FOREIGN KEY (`target_role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_scim_map_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Erweiterung der users-Tabelle um SCIM External ID
ALTER TABLE `users`
    ADD COLUMN `scim_external_id` VARCHAR(191) NULL UNIQUE AFTER `oidc_sub`;
```

---

## 5. Domänen-Schicht & Architekturmuster

* **Models (`App\Models\*`):**
  * `ScimApiToken`: Entität für Token-Metadaten und Ablaufprüfung.
  * `ScimGroupMapping`: Zuordnung zwischen IdP-Gruppen und ServiceAnker-Rollen.
* **DTOs (`App\DTOs\Scim\*`, `readonly class`):**
  * `ScimUserDto`, `ScimGroupDto`, `ScimPatchOperationDto`, `CreateScimTokenDto`.
* **Repositories (`App\Repositories\*`):**
  * `ScimTokenRepository`: Validierung eingehender Bearer-Tokens gegen SHA-256 Hashes.
  * `ScimMappingRepository`: Zuordnung von Gruppen zu Rollen.
* **Services (`App\Services\*`):**
  * `ScimProvisioningService`: Transformation zwischen SCIM JSON-Schemas und ServiceAnker-Benutzerdaten, Abwicklung von `PATCH`-Operationen (Attribut-Updates, Kontensperrungen), automatische Ticket-Neuallokation bei Deaktivierung sowie lückenloses Schreiben in den `AuditLogRepository`.

---

## 6. Controller, Views & Schnittstellen

* **Admin-Controller (`App\Controllers\Admin\ScimAdminController`):**
  * `GET /admin/scim`: Übersicht aktiver Tokens, Mapping-Tabelle und Sync-Status.
  * `POST /admin/scim/tokens`: Erzeugen eines neuen Tokens (Klartext wird nur einmalig angezeigt).
  * `POST /admin/scim/tokens/{id}/revoke`: Widerruf eines Tokens.
  * `POST /admin/scim/mappings`: Erstellen/Aktualisieren von Gruppen-Mappings.
* **SCIM API-Controller (`App\Controllers\Api\ScimApiController`):**
  * `GET /api/scim/v2/Users`: Benutzerliste gemäß RFC 7644 (Filterung & Paging).
  * `POST /api/scim/v2/Users`: Anlegen eines neuen Benutzers.
  * `GET /api/scim/v2/Users/{id}`: Benutzerdetails.
  * `PUT /api/scim/v2/Users/{id}`: Vollständige Aktualisierung.
  * `PATCH /api/scim/v2/Users/{id}`: Partielle Aktualisierung (insb. `active: false`).
  * `DELETE /api/scim/v2/Users/{id}`: Deaktivierung (Soft-Delete).
  * `GET /api/scim/v2/Groups`: Gruppenabfrage.
  * `GET /api/scim/v2/ServiceProviderConfig`, `Schemas`, `ResourceTypes`: Standardisierte Metadaten für IdPs.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Modul kann in den Systemeinstellungen über das Vier-Augen-Prinzip deaktiviert und reaktiviert werden.
- [ ] Bei deaktiviertem Modul liefern alle SCIM-Routen standardkonform HTTP 503 / Modulfehler.
- [ ] Vollständige Einhaltung von RFC 7643 und RFC 7644 (Schemas, Content-Type `application/scim+json`).
- [ ] Ein `PATCH`-Befehl mit `active: false` sperrt das Konto sofort und vermerkt die Aktion atomar im Audit-Log.
- [ ] SCIM-Tokens werden ausschließlich als SHA-256 Hash persistiert; sichere Timing-Safe-Vergleiche (`hash_equals`).
- [ ] Unit- und Integrationstests unter `tests/Unit/ScimProvisioningTest.php` bestehen fehlerfrei.
