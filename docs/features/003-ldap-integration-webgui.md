# [F-003] LDAP/LDAPS-Integration: Authentifizierung, Benutzer- & Gruppen-Synchronisation über die Web-GUI

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Workforce & Talent Management, Information Security Management
* **Verwandte Features:** [`F-004 (Benutzer- & Rollenverwaltung)`](004-user-role-permission-management.md), [`F-001 (Vorlagen-Verwaltung)`](001-ticket-templates-webgui.md), [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In professionellen Unternehmens- und Behördenumgebungen werden Benutzerkonten, Organisationseinheiten und Abteilungszugehörigkeiten zentral in einem Verzeichnisdienst wie **Microsoft Active Directory (AD)**, **OpenLDAP** oder **FreeIPA** verwaltet.
Aktuell unterstützt ServiceAnker ausschließlich eine lokale Benutzerverwaltung (`users`-Tabelle mit Passwort-Hashes). Dies führt bei wachsender Organisationsgröße zu signifikantem Mehraufwand:
1. **Passwort-Müdigkeit:** Anwender müssen ein separates Kennwort für das ITSM-Portal pflegen.
2. **Administrativer Pflegeaufwand:** Neue Mitarbeiter, Abteilungswechsel und ausgeschiedene Kollegen müssen manuell im ServiceAnker nachgepflegt werden.
3. **Sicherheits- & Compliance-Risiken:** Wird ein Mitarbeiter im zentralen Active Directory deaktiviert, bleibt sein lokaler ServiceAnker-Zugang aktiv, bis ein Administrator diesen manuell sperrt.

Mit **F-003** erhält ServiceAnker eine vollständig **über die WebGUI administrierbare LDAP(S)-Integration**:
* **Sichere Authentifizierung (Authentication & SSO-Vorbereitung):** Direkte Authentifizierung von Anwendern gegen LDAP/LDAPS (TLS 1.2/1.3, StartTLS, eigene CA-Zertifikate) mit automatischem Just-in-Time-Provisioning (JIT) bei Erst-Anmeldung.
* **Dual-Stack / Notfall-Fallback:** Lokale Notfall-Administratorkonten (`auth_source = 'local'`) bleiben funktionsfähig, falls das Active Directory oder die Netzwerkverbindung zum Domain Controller ausfällt.
* **Benutzer- & Attribut-Synchronisation:** Automatisches Auslesen und periodisches Aktualisieren von Stammdaten (Name, E-Mail, Abteilung, Telefonnummer, GUID) aus dem Verzeichnisdienst.
* **Gruppen-zu-Rollen & Service-Center-Mapping:** Zuweisung von ITIL-Systemrollen (`Requester`, `Agent`, `Teamlead`, `Approver`, `Revisor`, `Admin`) und Service-Centern (aus **F-002**) basierend auf LDAP-Sicherheitsgruppen (z. B. `SG_IT_Support` $\rightarrow$ Rolle *Agent* in Service-Center *IT*).
* **Komfortable WebGUI-Administration:** Konfiguration von Host, Port, Bind-User, Filtern und Mappings inklusive interaktiver Testwerkzeuge (*Verbindung testen*, *Bind testen*, *Suchfilter testen*, *Gruppen auflösen*, *Manueller Sync-Trigger*) direkt im Admin-Bereich.

```mermaid
flowchart TD
    subgraph Active Directory / OpenLDAP
        DC["LDAP(S) Server<br/>(Port 389 / 636)"]
        UG["LDAP-Gruppen<br/>(z. B. SG_Helpdesk, SG_HR_Support)"]
        DC --- UG
    end

    subgraph ServiceAnker WebGUI & Backend
        AdminUI["Admin-WebGUI (/admin/ldap)<br/>- Verbindungs- & Bind-Test<br/>- Filter- & Attribut-Mapping<br/>- Gruppen-zu-Rollen-Editor"]
        LdapService["LdapService & LdapAuthService"]
        Worker["CLI-Worker: cli/ldap_sync.php<br/>(Periodischer Abgleich & Locking)"]
        DB[(MySQL 8 Database<br/>users, ldap_configs, ldap_group_mappings, audit_logs)]
    end

    AdminUI -->|"Konfiguration & Tests (API)"| LdapService
    LdapService <-->|"LDAP(S) Query / Bind / Search"| DC
    Worker -->|"Zyklischer Sync (Cron)"| LdapService
    LdapService -->|"Atomare Speicherung & Audit-Trail"| DB
    
    User["Anwender (Login-Maske)"] -->|"Anmeldedaten"| LdapService
    LdapService -->|"JIT-Provisioning / Session"| DB
```

### User Stories
* **Als Administrator** möchte ich die Verbindung zum LDAP/LDAPS-Server (Host, Port, Verschlüsselung, Bind-DN, Zertifikate) direkt in der WebGUI konfigurieren und per Klick auf *„Verbindung testen“* verifizieren können, ohne Konfigurationsdateien auf dem Server bearbeiten zu müssen.
* **Als Administrator** möchte ich LDAP-Sicherheitsgruppen flexibel auf ServiceAnker-Rollen und Service-Center (F-002) mappen können, sodass neue Support-Mitarbeiter nach Aufnahme in die AD-Gruppe automatisch die passenden Bearbeiter-Rechte erhalten.
* **Als Administrator** möchte ich vor dem Produktivbetrieb eine Testabfrage mit einem beliebigen Benutzernamen in der WebGUI ausführen, um das Attribut-Mapping (Vorname, Nachname, E-Mail, Abteilung, Telefon) in einer Echtzeit-Vorschau zu prüfen.
* **Als Administrator** möchte ich einen manuellen Synchronisationslauf direkt aus der WebGUI anstoßen und den Fortschritt sowie eventuelle Warnungen (z. B. fehlende E-Mail-Adresse im AD) in einem Ausführungs-Protokoll einsehen können.
* **Als Requester / Agent / Teamlead** möchte ich mich mit meinem gewohnten Windows- bzw. Domänen-Benutzernamen und Kennwort im ServiceAnker anmelden können.
* **Als Administrator (Notfall-Zugang)** möchte ich mich mit einem lokalen Notfall-Konto weiterhin anmelden können, selbst wenn der LDAP-Server offline ist.
* **Als Revisor** möchte ich im Audit-Trail lückenlos einsehen können, wer welche LDAP-Konfigurationsänderungen vorgenommen hat und welche Konten durch den LDAP-Sync erstellt, aktualisiert oder deaktiviert wurden.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Administration der Verzeichnisdienst-Integration ist eine hochgradig sicherheitsrelevante Funktion und erfordert feingranulare Berechtigungen:

| Rolle | Berechtigung / Sichtbarkeit | Neuer Permission-Slug |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration bearbeiten, Passwörter aktualisieren, Gruppen-Mappings verwalten, Verbindungstests ausführen und manuelle Synchronisation starten. | `ldap.manage`, `ldap.sync` |
| **Teamlead** | Kein Zugriff auf technische LDAP-Einstellungen; sieht im Benutzerprofil die Herkunftskennzeichnung (`auth_source: ldap`). | – |
| **Agent** | Kein Zugriff auf LDAP-Einstellungen; nutzt die transparente Domänen-Anmeldung. | – |
| **Approver** | Kein Zugriff auf LDAP-Einstellungen; nutzt die transparente Domänen-Anmeldung. | – |
| **Requester** | Kein Zugriff auf LDAP-Einstellungen; nutzt die transparente Domänen-Anmeldung. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf LDAP-Konfiguration (ohne Einsicht in Bind-Passwörter!), Gruppen-Mappings und Sync-Audit-Historie. | `ldap.view` |

---

## 3. Datenbank-Design & Migrationen

Gemäß **Architekturregel 5 & 6** (3NF, InnoDB, `utf8mb4_unicode_ci`, strikte Foreign Keys, UTC-Zeitstempel).
Die Bind-Zugangsdaten werden über einen kryptografischen App-Key (AES-256-GCM) verschlüsselt in der Datenbank abgelegt und dürfen niemals im Klartext erscheinen.

```sql
-- ============================================================================
-- Geplante Migration: database/migrations/008_create_ldap_configuration.sql
-- Beschreibung: Tabellen für LDAP(S)-Konfiguration, Gruppen-Mappings und Sync-Status
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ldap_configs (Zentrale LDAP/AD-Verbindungskonfiguration)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ldap_configs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = LDAP-Authentifizierung aktiv, 0 = Inaktiv',
    `server_name` VARCHAR(100) NOT NULL DEFAULT 'Primary Domain Controller',
    `host` VARCHAR(191) NOT NULL COMMENT 'Hostname oder IP, z.B. ldaps.corp.example.com',
    `port` INT UNSIGNED NOT NULL DEFAULT 636 COMMENT 'Standard: 389 (Plain/StartTLS), 636 (LDAPS)',
    `encryption` VARCHAR(20) NOT NULL DEFAULT 'ldaps' COMMENT 'Backed Enum LdapEncryption: none, starttls, ldaps',
    `verify_cert` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = SSL/TLS-Zertifikatskette validieren, 0 = Self-Signed erlauben',
    `ca_cert_path` VARCHAR(255) NULL COMMENT 'Pfad zu einer benutzerdefinierten Unternehmens-Root-CA (falls vorhanden)',
    `bind_dn` VARCHAR(255) NULL COMMENT 'Distinguished Name des Service-Accounts, z.B. CN=svc_serviceanker,OU=Services,DC=corp,DC=lan',
    `bind_password_encrypted` TEXT NULL COMMENT 'AES-256-GCM verschlüsseltes Kennwort des Service-Accounts',
    `base_dn` VARCHAR(255) NOT NULL COMMENT 'Basis-Suchpfad für Benutzer, z.B. OU=Users,DC=corp,DC=lan',
    `user_search_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(sAMAccountName={username}))' 
        COMMENT 'Suchfilter für Authentifizierung. Platzhalter: {username}',
    `user_sync_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))'
        COMMENT 'Filter für Hintergrund-Sync (ignoriert standardmäßig deaktivierte AD-Konten)',
    `group_base_dn` VARCHAR(255) NULL COMMENT 'Basis-Suchpfad für Gruppen, z.B. OU=Groups,DC=corp,DC=lan',
    `group_search_filter` VARCHAR(255) NOT NULL DEFAULT '(&(objectClass=group)(cn=*))'
        COMMENT 'Suchfilter zum Auffinden synchronisierbarer Verzeichnisgruppen',
    `group_member_attribute` VARCHAR(50) NOT NULL DEFAULT 'member'
        COMMENT 'Attribut für Gruppenmitglieder: member (AD) oder memberUid (OpenLDAP/RFC2307)',
    `attribute_mapping` JSON NOT NULL COMMENT 'JSON-Zuordnung: username, email, first_name, last_name, department, phone, guid',
    `default_role_id` INT UNSIGNED NOT NULL COMMENT 'Standardrolle für neu importierte Benutzer ohne spezifisches Gruppen-Mapping',
    `jit_provisioning` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Benutzerkonto bei erfolgreichem Erstlogin automatisch anlegen',
    `sync_on_login` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Attribute & Gruppen bei jedem Benutzer-Login synchronisieren',
    `deactivate_missing_users` TINYINT(1) NOT NULL DEFAULT 1 
        COMMENT '1 = Lokale Benutzer deaktivieren (is_active=0), wenn sie im LDAP entfallen sind (kein Hard-Delete!)',
    `last_sync_at` TIMESTAMP NULL DEFAULT NULL,
    `last_sync_status` VARCHAR(30) NULL COMMENT 'success, warning, failed',
    `last_sync_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ldap_default_role` FOREIGN KEY (`default_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ldap_group_mappings (Zuordnung LDAP-Gruppe <-> ServiceAnker-Rolle & Service-Center)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ldap_group_mappings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ldap_config_id` INT UNSIGNED NOT NULL,
    `group_dn` VARCHAR(255) NOT NULL COMMENT 'Vollständiger DN oder Gruppenname im Verzeichnis',
    `group_name` VARCHAR(100) NOT NULL COMMENT 'Lesbare Gruppenbezeichnung, z.B. SG_ITSM_Agents',
    `target_role_id` INT UNSIGNED NOT NULL COMMENT 'Zuzuweisende ITIL-Rolle',
    `target_service_center_id` INT UNSIGNED NULL COMMENT 'Optional: Zuweisung zu Service-Center (F-002 ESM)',
    `priority` INT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Priorität bei Mehrfachmitgliedschaft (höhere Zahl gewinnt)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ldap_mapping_group` (`group_dn`),
    CONSTRAINT `fk_lgm_config` FOREIGN KEY (`ldap_config_id`) REFERENCES `ldap_configs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lgm_role` FOREIGN KEY (`target_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: users (Kennzeichnung von LDAP-Benutzern & eindeutige GUID)
-- ----------------------------------------------------------------------------
ALTER TABLE `users`
    ADD COLUMN `auth_source` VARCHAR(20) NOT NULL DEFAULT 'local'
        COMMENT 'Backed Enum AuthSource: local, ldap' AFTER `role_id`,
    ADD COLUMN `ldap_guid` VARCHAR(100) NULL UNIQUE
        COMMENT 'Eindeutige binäre/hexadezimale ObjectGUID bzw. entryUUID zur sicheren Zuordnung' AFTER `auth_source`,
    ADD COLUMN `ldap_dn` VARCHAR(255) NULL
        COMMENT 'Aktueller Distinguished Name im Verzeichnisdienst' AFTER `ldap_guid`,
    ADD COLUMN `ldap_synced_at` TIMESTAMP NULL DEFAULT NULL
        COMMENT 'Zeitstempel der letzten erfolgreichen Synchronisation' AFTER `ldap_dn`,
    ADD INDEX `idx_users_auth_source` (`auth_source`);

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`strict_types=1`, keine untypisierten Arrays, reine Models ohne SQL-Abhängigkeiten):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\LdapEncryption`:
    * `NONE = 'none'` (Port 389 unverschlüsselt – mit Warnhinweis in GUI)
    * `STARTTLS = 'starttls'` (Port 389 mit dynamischem TLS-Upgrade)
    * `LDAPS = 'ldaps'` (Port 636 SSL/TLS – Empfohlener Standard)
  * `App\Enums\AuthSource`:
    * `LOCAL = 'local'` (Standardmäßige lokale Authentifizierung über `password_hash`)
    * `LDAP = 'ldap'` (Authentifizierung ausschließlich über Verzeichnisdienst)
  * `App\Enums\LdapSyncStatus`:
    * `SUCCESS = 'success'`, `WARNING = 'warning'`, `FAILED = 'failed'`

* **Models (`App\Models\*`):**
  * `App\Models\LdapConfig`: Reines immutable Model mit allen Serverparametern, Attribut-Mappings und Sync-Schaltern.
  * `App\Models\LdapGroupMapping`: Bildet die Zuordnung von `group_dn` zu `role_id` und `service_center_id` ab.
  * `App\Models\LdapUserRecord`: Fachliches Repräsentations-Objekt für einen aus dem LDAP gelesenen Datensatz (GUID, DN, Username, E-Mail, Vorname, Nachname, Abteilung, Telefon, Gruppen-DNs).

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveLdapConfigDto`: Kapselt die via WebGUI eingereichten Server- und Verbindungseinstellungen inkl. Validierungsregeln.
  * `TestLdapConnectionDto`: Parameter für den asynchronen Socket- & TLS-Handshake-Test.
  * `TestLdapQueryDto`: Enthält Test-Benutzernamen zum Verifizieren des Filters und Mappings.
  * `SaveLdapGroupMappingDto`: Erstellen oder Aktualisieren einer Gruppen-zu-Rollen-Zuordnung.
  * `LdapSyncResultDto`: Typisiertes Ergebnis eines Synchronisationslaufs (`usersImported`, `usersUpdated`, `usersDeactivated`, `errors`, `durationSeconds`).

* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\LdapConfigRepository`:
    * `getActiveConfig(): ?LdapConfig`
    * `find(): ?LdapConfig`
    * `save(LdapConfig $config): void`
    * `updateSyncStatus(int $id, LdapSyncStatus $status, string $message, DateTimeImmutable $syncedAt): void`
  * `App\Repositories\LdapGroupMappingRepository`:
    * `findAllByConfigId(int $configId): list<LdapGroupMapping>`
    * `insert(LdapGroupMapping $mapping): int`
    * `update(LdapGroupMapping $mapping): void`
    * `delete(int $mappingId): void`
  * Erweiterung `App\Repositories\UserRepository`:
    * `findByLdapGuid(string $guid): ?User`
    * `findByLdapDn(string $dn): ?User`
    * `updateLdapUserData(int $userId, string $email, string $firstName, string $lastName, ?string $department, ?string $phone, int $roleId, DateTimeImmutable $nowUtc): void`
    * `deactivateUser(int $userId, DateTimeImmutable $nowUtc): void`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 1. Services
* **`App\Services\LdapClientService`:**
  * Kapselt die native PHP LDAP-Erweiterung (`ext-ldap`).
  * Bietet Low-Level-Methoden mit klarem Exception-Handling: `connect()`, `startTls()`, `bind()`, `searchUsers()`, `searchGroups()`, `getUserByUsername()`.
  * Verarbeitet Paging (`ldap_control_paged_result_response`) bei großen Benutzerverzeichnissen (> 1000 Objekte) und konvertiert binäre Active-Directory-`objectGUID`s zuverlässig in RFC-4122-kompatible UUID-Strings.
* **`App\Services\LdapAuthService`:**
  * Ergänzt den bestehenden `AuthService`: Bei einem Login-Versuch prüft der Service, ob der Benutzer `auth_source = 'local'` besitzt (z. B. lokaler Notfall-Admin) oder ob eine aktive LDAP-Konfiguration vorliegt.
  * Bei LDAP-Authentifizierung:
    1. Bind mit Service-Account zur Suche des Benutzer-DNs über den konfigurierten `user_search_filter`.
    2. Zweiter Bind mit den vom Benutzer eingegebenen Zugangsdaten zur Kennwort-Prüfung.
    3. Bei Erfolg: Auslesen der Gruppenmitgliedschaften und Attribute.
    4. JIT-Provisioning: Existiert der Benutzer noch nicht lokal und ist `jit_provisioning = true`, wird er atomar angelegt.
    5. Rollen-Ermittlung über die `ldap_group_mappings` (höchste Priorität gewinnt).
* **`App\Services\LdapSyncService`:**
  * Führt den Vollabgleich aller Benutzer und Gruppen aus (aufgerufen über die WebGUI oder den CLI-Worker `cli/ldap_sync.php`).
  * Gleicht Konten anhand der unveränderlichen `ldap_guid` ab, um Umbenennungen (z. B. nach Heirat oder UPN-Änderung) sauber zu erfassen, ohne Duplikate anzulegen.
  * **DSGVO & Audit-Schutz:** Entfallene Konten werden **niemals gelöscht**, sondern auf `is_active = 0` gesetzt (`deactivate_missing_users = true`), um verknüpfte Ticket- und Revisionshistorien nicht zu beschädigen.

### 2. Transaktionsgrenzen & Revisionssicherheit (Audit-Trail)
* **Keine Passwörter im Audit-Log:** Weder Bind-Passwörter noch Benutzerkennwörter dürfen jemals in `audit_logs.old_values` oder `audit_logs.new_values` protokolliert werden (Maskierung mit `********`).
* **Atomare Ausführung:**
  * Änderungen an der LDAP-Serverkonfiguration erzeugen einen Audit-Eintrag mit `entity_type = 'ldap_config'`.
  * Das Erstellen, Bearbeiten oder Löschen von Gruppen-Mappings wird als `entity_type = 'ldap_group_mapping'` dokumentiert.
  * Benutzer-Aktualisierungen durch den Sync werden in derselben Transaktion mit `entity_type = 'user'`, `action = 'ldap_synced'` protokolliert.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (strikte Trennung von Web- und API-Controllern, einheitliches JSON-Envelope `{success, data, error}`, konsequentes XSS-Escaping über `e()`):

### 1. Web-Controller & Administration-Views
* **Controller:** `App\Controllers\Admin\LdapController`
  * `GET /admin/ldap` – Zentrale Konfigurationsoberfläche (strukturierte Tabs / Accordions):
    1. **Verbindung & Verschlüsselung:** Host, Port, Verschlüsselung (`LDAPS`, `StartTLS`, `None`), Zertifikatsvalidierung, CA-Zertifikatspfad.
    2. **Service-Account & Pfade:** Bind-DN, Bind-Kennwort, Base-DN für Benutzer und Gruppen.
    3. **Filter & Attribut-Mapping:** Suchfilter-Eingaben, Feldzuordnung (Username, E-Mail, Vorname, Nachname, Abteilung, Telefon).
    4. **Gruppen-zu-Rollen-Mapping:** Tabellarische Zuordnung von AD-Gruppen zu ITIL-Rollen und Ziel-Service-Centern.
    5. **Synchronisation & Status:** JIT-Provisioning Schalter, Deaktivierungs-Option, Sync-Intervall-Info, letzter Sync-Status mit Historie.
  * `POST /admin/ldap` – Speichern der Gesamtkonfiguration (CSRF-geschützt, Validierung via DTO, PRG-Redirect mit Flash-Meldung).
  * `POST /admin/ldap/mappings` – Hinzufügen / Bearbeiten einer Gruppen-Zuordnung.
  * `POST /admin/ldap/mappings/{id}/delete` – Löschen einer Gruppen-Zuordnung.

### 2. API-Controller für interaktive WebGUI-Tools (Fetch API)
* **Controller:** `App\Controllers\Api\LdapApiController` (Gibt immer JSON im Standard-Envelope zurück):
  * `POST /api/ldap/test-connection` – Führt einen Socket- und TLS-Handshake-Check durch und liefert Latenz sowie Zertifikats-Informationen zurück.
  * `POST /api/ldap/test-bind` – Prüft die Bind-Zugangsdaten des Service-Accounts am Server.
  * `POST /api/ldap/test-query` – Führt eine Testsuche nach einem Benutzernamen durch und liefert die aufgelösten LDAP-Attribute als JSON-Vorschau für den Admin.
  * `GET /api/ldap/browse-groups` – Liest Gruppen aus dem Verzeichnisdienst für eine Autovervollständigung im Gruppen-Mapping-Formular aus.
  * `POST /api/ldap/sync-now` – Startet einen manuellen Synchronisationslauf direkt aus dem Browser.

---

## 7. CLI-Worker (Periodischer Abgleich & Cronjob)

Gemäß **Architekturregel 9** (Idempotenz & Überlappungsschutz):

* **Skript:** `cli/ldap_sync.php`
* **Aufruf via Cron:** `0 * * * * php /var/www/serviceanker/cli/ldap_sync.php >> /var/log/serviceanker/ldap_sync.log 2>&1`
* **Merkmale:**
  * Nutzt einen exklusiven Advisory Lock (`flock` auf `storage/locks/ldap_sync.lock`), um überlappende Synchronisationsläufe bei großen Benutzerverzeichnissen zuverlässig zu verhindern.
  * Ist vollständig idempotent: Kann beliebig oft ausgeführt werden, ohne Duplikate oder inkonsistente Zustände zu erzeugen.
  * Reicht alle Ausführungsergebnisse und Fehlerdetails an den `LdapSyncService` weiter, damit der Status auch in der WebGUI (`last_sync_at`, `last_sync_status`) transparent sichtbar ist.

---

## 8. Abnahmekriterien & Testfälle

- [x] **Strikte Typisierung & Architektur:** Jede neue PHP-Datei deklariert `declare(strict_types=1);`. Keine Superglobals außerhalb von `Request.php` / Controllern.
- [x] **Sichere Authentifizierung:** Erfolgreiche Anmeldung via LDAP/LDAPS mit automatischer Session-Erstellung und Rollen-Zuweisung.
- [x] **Dual-Stack & Notfall-Schutz:** Lokale Notfall-Administratoren (`auth_source = 'local'`) können sich auch bei nicht erreichbarem LDAP-Server problemlos anmelden.
- [x] **JIT-Provisioning:** Bislang unbekannte Domänen-Benutzer werden beim Erst-Login mit allen gemappten Attributen und der passenden Rolle angelegt.
- [x] **Interaktive GUI-Diagnose:** Verbindungs-Test, Bind-Test und Attribut-Vorschau funktionieren in der WebGUI via Fetch-API mit klarem visuellem Feedback (Erfolg/Fehlercode).
- [x] **Revisionssicherheit & Datenschutz:**
  * Bind-Kennwörter werden verschlüsselt gespeichert und weder im Klartext noch in Audit-Logs ausgegeben.
  * Entfallene LDAP-Benutzer werden revisionssicher deaktiviert (`is_active = 0`), niemals physisch gelöscht.
  * Jede Konfigurationsänderung und jeder Sync erzeugt lückenlose `audit_logs`-Einträge.
- [x] **CLI-Worker:** `cli/ldap_sync.php` ist durch `flock()` gegen parallele Läufe geschützt und führt den Abgleich idempotent aus.
