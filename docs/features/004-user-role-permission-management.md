# [F-004] Erweiterte Benutzer-, Rollen- & Berechtigungsverwaltung (RBAC-Administration)

* **Status:** ✅ Umgesetzt
* **ITIL v4 Practice:** Workforce & Talent Management, Information Security Management, Service Desk
* **Verwandte Features:** [`F-003 (LDAP/LDAPS-Integration)`](003-ldap-integration-webgui.md), [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-001 (Vorlagen-Verwaltung)`](001-ticket-templates-webgui.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell verfügt ServiceAnker über ein solides, aber statisches Fundament für Benutzer und Rollen (Meilenstein 1):
1. **Benutzerverwaltung:** Administratoren können über `/admin/users` neue Konten anlegen. Eine nachträgliche **Bearbeitung** registrierter Benutzer (z. B. Namensänderungen nach Heirat, Korrektur von E-Mail/Abteilung/Telefon, Kennwort-Reset oder Rollenwechsel) ist in der WebGUI bislang nicht möglich.
2. **Benutzer-Deaktivierung & Lifecycle:** Benutzerkonten können nicht über die WebGUI deaktiviert oder reaktiviert werden. Scheidet ein Mitarbeiter aus oder wechselt die Abteilung, kann sein Zugang nicht per Mausklick gesperrt werden. Zudem fehlt eine definierte Übergabelogik für offene, dem Mitarbeiter zugewiesene Tickets. (Ein Hard-Delete ist aus Revisions- und Foreign-Key-Gründen strikt verboten).
3. **Rollen- & Berechtigungsverwaltung:** Die 6 ITIL-Systemrollen (`requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin`) und ihre Berechtigungszuweisungen sind statisch im System definiert. Fachbereiche benötigen jedoch die Flexibilität, **neue Custom-Rollen** anzulegen (z. B. *„Facility Manager“*, *„HR-Sachbearbeiter“*, *„First-Level-Agent“* oder *„ReadOnly-Bereichsleiter“*), bestehende Rollen anzupassen und Berechtigungen modular über eine interaktive Matrix zu erteilen oder zu entziehen.

---

### Architektur-Bewertung: Verhältnis & Abhängigkeit zu Feature 003 (LDAP/LDAPS)

Die Anforderung berührt zentrale Schnittstellen mit **Feature 003 (LDAP/LDAPS-Integration)**. Beide Features adressieren den Gesamtkomplex **Identity & Access Management (IAM)**.

#### 1. Die Schnittstellen zwischen F-004 und F-003
* **Benutzerherkunft (`auth_source`):**
  * Lokale Konten (`auth_source = 'local'`): Volle Bearbeitbarkeit inklusive Kennwort-Reset und lokaler Authentifizierung.
  * LDAP-Konten (`auth_source = 'ldap'` aus F-003): Kennwortänderungen müssen in der WebGUI gesperrt sein, da die Authentifizierung autoritativ gegen das Active Directory / OpenLDAP erfolgt. Stammdaten (Name, E-Mail, Abteilung) werden als „über Verzeichnisdienst synchronisiert“ gekennzeichnet.
* **Dynamische Rollen im LDAP-Gruppenmapping:**
  * In F-003 werden LDAP-Sicherheitsgruppen (`ldap_group_mappings`) einer Ziel-Rolle (`target_role_id`) zugewiesen.
  * Wenn Administratoren in F-004 flexible Custom-Rollen anlegen können, profitiert F-003 unmittelbar davon: LDAP-Gruppen können zielgenau auf spezialisierte Rollen (z. B. `SG_Facility_Team` $\rightarrow$ Rolle *Facility Manager*) gemappt werden.
* **Idempotente Deaktivierungs- & Lifecycle-Logik:**
  * F-003 enthält einen Hintergrund-Sync mit der Option `deactivate_missing_users` (automatisches Deaktivieren im AD gelöschter Benutzer).
  * Durch F-004 wird die fachliche Service-Methode `UserService::deactivateUser()` (inklusive Ticket-Entlastung, Session-Invalidierung und Audit-Trail) zentral bereitgestellt. F-003 nutzt exakt diese Methode wieder, anstatt eigene Deaktivierungslogik zu duplizieren.

#### 2. Empfohlene Umsetzungsstrategie (Architektur-Meinung)
* **Kein monolithischer „Big-Bang“:** Eine gemeinsame Implementierung von F-003 und F-004 in einem einzigen Riesen-Commit/Pull-Request ist **nicht ratsam**, da F-003 durch TLS-Zertifikate, Socket-Timeouts, Paging und Bind-Authentifizierung eine eigenständige technische Komplexität besitzt.
* **Empfehlung – Modulare Phasenteilung in 2 Schritten:**
  1. **Schritt 1 (F-004 als Fundament):** Implementierung der erweiterten Benutzer- und Rollenverwaltung, der CRUD-Operationen für Custom-Rollen, der Berechtigungs-Matrix sowie der Deaktivierungs- und Ticket-Übergabelogik. Die Spalte `auth_source` wird bereits abwärtskompatibel vorbereitet (Standard: `local`).
  2. **Schritt 2 (F-003 als Enterprise-Erweiterung):** Andocken von LDAP/LDAPS. Der LDAP-Synchronisations-Worker und das JIT-Provisioning greifen direkt auf die in F-004 etablierten Services (`UserService`, `RoleService`) zu.

```mermaid
flowchart TD
    subgraph F004["F-004: Lokale Benutzer- & Rollenverwaltung (Fundament)"]
        UR["RoleRepository & RoleService<br/>- System- vs. Custom-Rollen<br/>- Modulare Berechtigungs-Matrix"]
        US["UserService & UserRepository<br/>- Benutzer bearbeiten & Kennwort-Reset<br/>- Deaktivierung & Ticket-Transfer<br/>- Letzter-Admin-Schutz"]
        Audit["AuditLoggerService & Transaktionen"]
        UR --> Audit
        US --> Audit
    end

    subgraph F003["F-003: LDAP/LDAPS-Integration (Enterprise-Aufbau)"]
        LdapAuth["LdapAuthService (JIT Login)"]
        LdapSync["LdapSyncWorker (CLI Cron)"]
        LdapMap["LDAP-Gruppen zu Rollen-Mapping"]
    end

    LdapMap -->|"Zuweisung auf Custom- & System-Rollen"| UR
    LdapAuth -->|"Erstellt/Aktualisiert User"| US
    LdapSync -->|"Deaktiviert entfallene Konten via"| US
```

---

### User Stories
* **Als Administrator** möchte ich bestehende Benutzerkonten bearbeiten können (Vorname, Nachname, E-Mail, Abteilung, Telefon, Rolle), um Stammdaten zu korrigieren oder Rollenwechsel durchzuführen.
* **Als Administrator** möchte ich für lokale Benutzerkonten ein neues temporäres Kennwort vergeben oder einen Kennwort-Reset anstoßen können, wenn ein Anwender seine Zugangsdaten vergessen hat.
* **Als Administrator** möchte ich ausscheidende Mitarbeiter per Klick **deaktivieren** können, sodass sofort alle aktiven Sessions beendet werden und eine Neuanmeldung unmöglich ist.
* **Als Administrator** möchte ich beim Deaktivieren eines Agents entscheiden können, was mit dessen aktuell offenen zugewiesenen Tickets geschieht (z. B. Zuweisung aufheben oder an einen anderen Agenten übertragen).
* **Als Administrator** möchte ich neue **Custom-Rollen** definieren und ihnen über eine übersichtliche Matrix feingranulare Berechtigungen zuweisen oder entziehen können.
* **Als Administrator** möchte ich nicht-benötigte Custom-Rollen löschen können, sofern ihnen keine Benutzer mehr zugeordnet sind.
* **Als System** muss verhindert werden, dass der letzte aktive Systemadministrator deaktiviert, gelöscht oder degradiert wird (Schutz vor administrativem Lockout).
* **Als Revisor** möchte ich jede Benutzer- und Rollenänderung lückenlos mit vorherigem und neuem Zustand im revisionssicheren Audit-Log nachvollziehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Benutzer bearbeiten/deaktivieren, Rollen erstellen/bearbeiten/löschen, Berechtigungs-Matrix editieren. | `user.manage`, `role.manage`, `user.view` |
| **Teamlead** | Kann Benutzer seines Service-Centers einsehen; keine Rechte zur Rollen- oder Berechtigungsänderung. | `user.view` |
| **Agent / Requester / Approver** | Kein Zugriff auf Benutzer- und Rollenadministration. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf Benutzer, Rollen, Berechtigungs-Matrix und den lückenlosen Audit-Trail. | `user.view`, `audit.view` |

*Neue Permission-Slugs:*
* `role.manage`: Erlaubt das Erstellen, Ändern und Löschen von Rollen sowie das Modifizieren der Berechtigungs-Matrix (`role_permissions`).

---

## 3. Datenbank-Design & Migrationen

Gemäß **Architekturregel 5 & 6** (3NF, InnoDB, `utf8mb4_unicode_ci`, strikte Foreign Keys, UTC-Zeitstempel).

```sql
-- ============================================================================
-- Geplante Migration: database/migrations/009_extend_rbac_and_user_management.sql
-- Beschreibung: Erweiterung der Rollen-Tabelle um Custom-Role-Flags & Basistyp
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Erweiterung: roles (Schutz von Systemrollen & ITIL-Basistyp)
-- ----------------------------------------------------------------------------
ALTER TABLE `roles`
    ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Feste ITIL-Systemrolle (nicht löschbar), 0 = Benutzerdefinierte Custom-Rolle' AFTER `description`,
    ADD COLUMN `base_role` VARCHAR(50) NOT NULL DEFAULT 'requester'
        COMMENT 'ITIL-Basistyp (UserRole Enum): steuert systemische Verhaltensweisen wie isStaff(), isReadOnly()' AFTER `is_system`,
    ADD INDEX `idx_roles_system` (`is_system`);

-- Bestehende 6 Standardrollen als geschützte Systemrollen markieren
UPDATE `roles` SET `is_system` = 1, `base_role` = `slug` WHERE `slug` IN ('requester', 'agent', 'teamlead', 'approver', 'revisor', 'admin');

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: users (Vorbereitung auth_source für F-003 & Deaktivierungs-Metadaten)
-- ----------------------------------------------------------------------------
ALTER TABLE `users`
    ADD COLUMN `auth_source` VARCHAR(20) NOT NULL DEFAULT 'local'
        COMMENT 'local = Lokales Passwort, ldap = Active Directory / OpenLDAP' AFTER `role_id`,
    ADD COLUMN `deactivated_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_active`,
    ADD COLUMN `deactivated_by_user_id` INT UNSIGNED NULL AFTER `deactivated_at`,
    ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = Benutzer muss beim nächsten Login sein Passwort ändern' AFTER `locked_until`,
    ADD CONSTRAINT `fk_users_deactivated_by` FOREIGN KEY (`deactivated_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT;

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs & Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`strict_types=1`, typisierte readonly DTOs, reine Models ohne SQL):

### Models (`App\Models\*`)
* **`App\Models\Role`**:
  * Properties: `int $id`, `string $slug`, `string $name`, `?string $description`, `bool $isSystem`, `UserRole $baseRole`, `DateTimeImmutable $createdAt`, `list<string> $permissionSlugs = []`.
  * Methoden: `isDeletable(): bool` (nur wenn `!$isSystem` und keine Benutzer zugeordnet sind).
* **`App\Models\Permission`**:
  * Properties: `int $id`, `string $slug`, `string $module`, `string $description`, `DateTimeImmutable $createdAt`.
* **Erweiterung `App\Models\User`**:
  * Neue Properties: `string $authSource`, `bool $mustChangePassword`, `?DateTimeImmutable $deactivatedAt`, `?int $deactivatedByUserId`.
  * Methode: `isManagedExternally(): bool` (liefert `true` wenn `$authSource === 'ldap'`).

### Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* **`UpdateUserDto`**:
  * Felder: `int $userId`, `string $username`, `string $email`, `string $firstName`, `string $lastName`, `int $roleId`, `?string $department`, `?string $phone`, `?string $newPassword`, `bool $mustChangePassword`, `int $actorUserId`, `string $ipAddress`, `string $userAgent`.
* **`DeactivateUserDto`**:
  * Felder: `int $userId`, `bool $deactivate`, `?int $reassignTicketsToUserId`, `int $actorUserId`, `string $ipAddress`, `string $userAgent`.
* **`CreateRoleDto`**:
  * Felder: `string $slug`, `string $name`, `?string $description`, `UserRole $baseRole`, `list<string> $permissionSlugs`, `int $actorUserId`, `string $ipAddress`, `string $userAgent`.
* **`UpdateRoleDto`**:
  * Felder: `int $roleId`, `string $name`, `?string $description`, `UserRole $baseRole`, `int $actorUserId`, `string $ipAddress`, `string $userAgent`.
* **`UpdateRolePermissionsDto`**:
  * Felder: `int $roleId`, `list<string> $permissionSlugs`, `int $actorUserId`, `string $ipAddress`, `string $userAgent`.

### Repositories (`App\Repositories\*`)
* **`App\Repositories\RoleRepository`**:
  * `findAll(): list<Role>`
  * `findById(int $id): ?Role`
  * `findBySlug(string $slug): ?Role`
  * `countAssignedUsers(int $roleId): int`
  * `insert(string $slug, string $name, ?string $description, UserRole $baseRole, bool $isSystem): int`
  * `update(int $id, string $name, ?string $description, UserRole $baseRole): void`
  * `delete(int $id): void`
  * `syncPermissions(int $roleId, list<int> $permissionIds): void`
* **`App\Repositories\PermissionRepository`**:
  * `findAllGroupedByModule(): array<string, list<Permission>>`
  * `findAll(): list<Permission>`
  * `findIdsBySlugs(list<string> $slugs): list<int>`
* **Erweiterung `App\Repositories\UserRepository`**:
  * `updateProfileAndRole(int $userId, string $username, string $email, string $firstName, string $lastName, int $roleId, ?string $department, ?string $phone, ?string $passwordHash, bool $mustChangePassword, DateTimeImmutable $nowUtc): void`
  * `setUserActiveStatus(int $userId, bool $isActive, ?int $actorUserId, DateTimeImmutable $nowUtc): void`
  * `countActiveAdmins(): int` (Zählt Benutzer mit Administrator-Berechtigung zur Lockout-Vermeidung).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 1. `App\Services\UserService`
* Kapselt Benutzeränderungen und den Benutzer-Lifecycle:
  * **`updateUser(UpdateUserDto $dto): User`**:
    * Prüft Eindeutigkeit von `username` und `email`.
    * Validiert, dass bei `auth_source === 'ldap'` kein lokales Kennwort gesetzt werden kann.
    * Prüft Lockout-Schutz: Wenn der Benutzer der letzte aktive Admin ist, darf weder seine Rolle geändert noch sein Konto deaktiviert werden.
    * Führt Datenbank-Update und Audit-Log-Eintrag (`entity_type: 'user'`, `action: 'updated'`) atomar in einer Transaktion aus.
  * **`toggleUserActive(DeactivateUserDto $dto): void`**:
    * Verhindert Selbst-Deaktivierung des letzten aktiven Administrators.
    * Wenn `$deactivate === true`:
      * Setzt `is_active = 0`, `deactivated_at = now()`, `deactivated_by_user_id = actorUserId`.
      * **Ticket-Übergabe:** Falls `$reassignTicketsToUserId` angegeben ist, werden alle offenen Tickets des Benutzers auf den Ziel-Agenten umgeschrieben. Andernfalls wird die Zuweisung gelöst (`assigned_agent_id = NULL`), damit die Tickets wieder im Gruppen-Pool landen.
    * Schreibt atomar `audit_logs` (`action: 'deactivated'` bzw. `'reactivated'`).
  * **`resetFailedLoginAttempts(ResetFailedLoginAttemptsDto $dto): User`**:
    * Setzt den Fehlbedienungszähler (`failed_login_attempts = 0`) sowie eine ggf. aktive temporäre Kontosperre (`locked_until = NULL`) atomar in einer Transaktion zurück (`POST /admin/users/{id}/reset-failed-logins`).
    * Arbeitet idempotent (kein Update/Audit-Eintrag, wenn Zähler bereits `0` und keine Sperre gesetzt ist) und schreibt atomar `audit_logs` (`entity_type: 'user'`, `action: 'failed_logins_reset'`).

### 2. `App\Services\RoleService`
* Kapselt Rollen- und Berechtigungs-Workflows:
  * **`createRole(CreateRoleDto $dto): Role`**:
    * Validiert Slug-Format (z. B. `^[a-z0-9_-]+$`) und Eindeutigkeit.
    * Erstellt Rolle mit `is_system = 0` und verknüpft initiale Permissions.
    * Protokolliert `entity_type: 'role'`, `action: 'created'`.
  * **`updateRole(UpdateRoleDto $dto): Role`**:
    * Aktualisiert Name und Beschreibung (System-Slugs dürfen nicht umbenannt werden).
    * Protokolliert Änderungen im Audit-Log.
  * **`updatePermissions(UpdateRolePermissionsDto $dto): void`**:
    * Verhindert das Entfernen von Kernberechtigungen der Admin-Rolle (`user.manage`, `role.manage`, `system.settings`), um einen administrativen Totalschaden zu verhüten.
    * Synchronisiert `role_permissions` und protokolliert alte vs. neue Berechtigungs-Slugs.
  * **`deleteRole(int $roleId, int $actorUserId, string $ip, string $ua): void`**:
    * Wirft `ValidationException`, wenn `is_system === 1`.
    * Wirft `ValidationException`, wenn der Rolle noch Benutzer zugeordnet sind (`countAssignedUsers > 0`).
    * Löscht die Rolle und schreibt `action: 'deleted'` ins Audit-Log.

---

## 6. Controller, Views & WebGUI-Konzepte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, CSRF, Output-Escaping):

### Web-Routen (`app/Config/routes.php`)
* **Benutzerverwaltung:**
  * `GET  /admin/users` $\rightarrow$ Übersicht aller Benutzer inkl. Filter (Aktiv/Inaktiv/Rolle/AuthSource).
  * `GET  /admin/users/{id}/edit` $\rightarrow$ Bearbeitungsformular für Benutzer.
  * `POST /admin/users/{id}/edit` $\rightarrow$ Speichern der Stammdaten, Rolle & Kennwort.
  * `POST /admin/users/{id}/toggle-active` $\rightarrow$ Deaktivieren / Reaktivieren (inkl. Ticket-Übergabe-Option).
* **Rollen- & Berechtigungsverwaltung:**
  * `GET  /admin/roles` $\rightarrow$ Liste aller Rollen (System & Custom) mit Anzahl zugeordneter Benutzer.
  * `POST /admin/roles` $\rightarrow$ Neue Custom-Rolle anlegen.
  * `GET  /admin/roles/{id}/permissions` $\rightarrow$ Berechtigungs-Matrix (Checkbox-Grid nach Modulen).
  * `POST /admin/roles/{id}/permissions` $\rightarrow$ Berechtigungen speichern.
  * `POST /admin/roles/{id}/delete` $\rightarrow$ Custom-Rolle löschen (mit Bestätigung).

### UI/UX-Gestaltung
1. **Benutzer-Bearbeitungsmaske:**
   * Übersichtliche Tabs oder Abschnitte: *Stammdaten*, *Rollen- & Berechtigungszuweisung*, *Sicherheit & Kennwort*.
   * Visuelle Kennzeichnung der Authentifizierungsquelle (Badge: `Lokal` vs. `LDAP`).
   * Bei LDAP-Konten: Hinweistext *„Passwort wird über Active Directory verwaltet“* mit ausgegrautem Kennwortfeld.
2. **Deaktivierungs-Dialog:**
   * Modal mit Warnung und Auswahl: *„Offene Tickets freigeben (zurück in den Pool)“* oder *„Offene Tickets übertragen an [Agent-Auswahl]“*.
3. **Berechtigungs-Matrix:**
   * Tabelle gruppiert nach ITIL-Modulen (*Ticket*, *Approval*, *CMDB*, *Wissensdatenbank*, *SLA & Reporting*, *Administration & DSGVO*).
   * Checkboxen mit Tooltips für jede Permission-Beschreibung.
   * Umschalter für *„Alle auswählen“* je Modul.

---

## 7. Abnahmekriterien & Testfälle

- [x] **Strikte Typisierung:** Alle neuen Klassen und DTOs nutzen `declare(strict_types=1);` und `readonly class`.
- [x] **Revisionssicherheit:** Jede Änderung an Benutzern, Rollen oder Berechtigungen erzeugt atomar in derselben Transaktion einen `audit_logs`-Eintrag mit `old_values` und `new_values`.
- [x] **Kein Hard-Delete:** Benutzer können ausschließlich deaktiviert werden (`is_active = 0`); Foreign-Key-Beziehungen bleiben vollständig gewahrt.
- [x] **Lockout-Schutz:** Der letzte aktive Systemadministrator kann sich weder selbst deaktivieren noch seine Admin-Rolle entziehen.
- [x] **Systemrollen-Schutz:** Die 6 Systemrollen können weder gelöscht noch in ihrem Slug umbenannt werden.
- [x] **Custom-Rollen Löschschutz:** Eine Rolle kann nur gelöscht werden, wenn keine Benutzer mehr mit ihr verknüpft sind.
- [x] **LDAP-Kompatibilität (F-003):** Für `auth_source === 'ldap'` ist die Kennwortbearbeitung gesperrt; Service-Methoden (`UserService::deactivateUser()`) sind für den LDAP-Sync wiederverwendbar.
- [x] **Unit- & Integrationstests:** Tests für `UserService`, `RoleService`, Lockout-Schutz und Ticket-Reassignment erfolgreich.
