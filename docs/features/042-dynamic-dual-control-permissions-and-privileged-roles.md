# [F-042] Dynamische 4-Augen-Prinzip-Verwaltung (4AP) für Berechtigungen und privilegierte Rollen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Continual Improvement, Service Desk
* **Verwandte Features:** F-001 (Core RBAC), F-009 (Erweitertes RBAC & User Management), F-029 (Revisions-Audit-IP & 4-Augen-Prinzip)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang war das technische Vier-Augen-Prinzip (4AP / Dual Control) in ServiceAnker statisch auf eine einzige fest verdrahtete Berechtigung (`audit.view_ip` in `RoleService::DUAL_CONTROL_PERMISSIONS`) beschränkt. Administratoren hatten keine Möglichkeit, im Administrationsbereich festzulegen, welche weiteren sensiblen Berechtigungen (z. B. `role.manage`, `system.settings`, `data.export`, `user.manage` oder `irm.admin`) ebenfalls eine Zweitprüfung durch einen zweiten Administrator erfordern sollen.

Zudem existierte ein gravierender Governance- und Privilege-Escalation-Bypass: Wenn eine Rolle (z. B. eine Revisions- oder Sicherheitsrolle) mit einer 4AP-geschützten Berechtigung ausgestattet war, konnte ein Administrator in der Benutzerverwaltung (`/admin/users`) jeden beliebigen Benutzer – oder sich selbst – dieser Rolle zuweisen, **ohne** dass hierfür ein 4-Augen-Verfahren griff. Das 4-Augen-Prinzip für Berechtigungen konnte somit über die Benutzerzuweisung umgangen werden.

Mit Feature F-042 wird das Vier-Augen-Prinzip zu einem vollwertigen, dynamischen Privileged Access Management (PAM) ausgebaut:
1. **Dynamische Konfiguration:** Berechtigungen können im Admin-Bereich einzeln für das 4-Augen-Prinzip aktiviert und deaktiviert werden (`permissions.requires_dual_control`).
2. **Kaskadierender Schutz für privilegierte Rollen (Inherited Dual Control):** Rollen, die mindestens eine 4AP-pflichtige Berechtigung enthalten, werden automatisch als privilegierte Rollen eingestuft. Änderungen an der Rollen-Matrix sowie Zuweisungen von Benutzern zu solchen Rollen unterliegen zwingend dem 4-Augen-Prinzip.

### User Stories
* **Als Administrator** möchte ich im Administrationsbereich flexibel konfigurieren können, welche Berechtigungen dem Vier-Augen-Prinzip unterliegen, damit kritische Befugnisse nach den Compliance-Vorgaben unseres Unternehmens geschützt sind.
* **Als Revisor / Sicherheitsbeauftragter** möchte ich sicherstellen, dass die Zuweisung eines Benutzers zu einer Rolle mit 4AP-Berechtigungen nicht heimlich durch einen einzelnen Administrator erfolgen kann, sondern als Freigabeantrag durch eine zweite berechtigte Person genehmigt werden muss.
* **Als Zweitprüfer** möchte ich im Vier-Augen-Cockpit sowohl Rechtefreigaben als auch privilegierte Rollenzuweisungen mit Begründung einsehen, prüfen und revisionssicher genehmigen oder ablehnen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungsschlüssel |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration von 4AP auf Berechtigungen, Stellen von Anträgen, Zweitprüfung fremder Anträge | `role.manage`, `user.manage` |
| **Teamlead** | Kein Zugriff auf 4AP-Konfiguration | – |
| **Agent** | Kein Zugriff | – |
| **Approver** | Kein administrativer Zugriff (separater ITIL-Freigabeprozess) | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Lesender Einblick in 4AP-Konfiguration, Status der Anträge und den revisionssicheren Audit-Trail | `can:user.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue SQL-Migration `database/migrations/049_create_dynamic_dual_control_and_privileged_roles.sql`:

```sql
-- 1. Spalte requires_dual_control in Tabelle permissions ergänzen
ALTER TABLE `permissions`
    ADD COLUMN `requires_dual_control` TINYINT(1) NOT NULL DEFAULT 0
    AFTER `description`;

-- Bestehenden Standard für audit.view_ip initialisieren
UPDATE `permissions` SET `requires_dual_control` = 1 WHERE `slug` = 'audit.view_ip';

-- 2. Tabelle permission_grant_requests für privilegierte Rollenzuweisungen erweitern
ALTER TABLE `permission_grant_requests`
    ADD COLUMN `grant_type` VARCHAR(30) NOT NULL DEFAULT 'permission' COMMENT 'permission, role_assignment' AFTER `id`,
    ADD COLUMN `target_user_id` INT UNSIGNED NULL COMMENT 'Betroffener Benutzer bei Rollenzuweisung' AFTER `role_id`,
    MODIFY COLUMN `permission_slug` VARCHAR(100) NULL COMMENT 'z. B. audit.view_ip (NULL bei reiner Rollenzuweisung)';

ALTER TABLE `permission_grant_requests`
    ADD CONSTRAINT `fk_pgr_target_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `permission_grant_requests`
    ADD INDEX `idx_pgr_type_status` (`grant_type`, `status`);
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Enums (`App\Enums\*`):**
  * `App\Enums\PermissionGrantType`: `PERMISSION = 'permission'`, `ROLE_ASSIGNMENT = 'role_assignment'`.
* **Models (`App\Models\*`):**
  * `App\Models\Permission`: Ergänzt um `public bool $requiresDualControl = false`.
  * `App\Models\Role`: Ergänzt um `public function isPrivileged(array $dualControlSlugs): bool`.
  * `App\Models\PermissionGrantRequest`: Ergänzt um `grantType: PermissionGrantType`, `targetUserId: ?int`, `targetUserName: ?string`.
* **DTOs (`App\DTOs\*`):**
  * `App\DTOs\RequestRoleAssignmentGrantDto`: Für die Beantragung einer privilegierten Benutzer-zu-Rolle-Zuweisung.
  * `App\DTOs\UpdateDualControlPermissionsDto`: Für das Speichern der 4AP-Schalter pro Berechtigung.
* **Repositories (`App\Repositories\*`):**
  * `PermissionRepository`: Methoden `findDualControlSlugs(): array`, `updateDualControlSettings(array $slugsWithDualControl): void`.
  * `PermissionGrantRequestRepository`: Unterstützung für `grant_type`, `target_user_id` und Abfrage offener Rollenzuweisungen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`RoleService`:**
  * Dynamische Prüfung statt statischem `DUAL_CONTROL_PERMISSIONS`-Array über `permissionRepository->findDualControlSlugs()`.
  * Rollen-Berechtigungs-Update: Wenn eine Rolle privilegierte Rechte besitzt oder neue 4AP-Rechte erhält, wird die Freigabe erzwungen.
  * Methode `updateDualControlPermissions(UpdateDualControlPermissionsDto $dto): void` mit atomarer Transaktion und Audit-Log.
  * Methode `decidePermissionGrant(...)`: Verarbeitet sowohl Rechtefreigaben (`permission`) als auch Rollenzuweisungen (`role_assignment`). Bei Genehmigung einer Rollenzuweisung wird die Benutzerrolle atomar in `users` aktualisiert.
* **`UserService`:**
  * Erkennt Zuweisungen zu privilegierten 4AP-Rollen in `updateUser()` und `createUser()`.
  * Erzeugt bei Zuweisung einer privilegierten Rolle automatisch einen 4AP-Freigabeantrag (`grant_type = 'role_assignment'`), während der Benutzer bis zur Zweitfreigabe seine bisherige Rolle behält.
* **Audit-Logging (`AuditLoggerService`):**
  * `dual_control_permissions_updated`: Protokolliert aktivierte/deaktivierte 4AP-Berechtigungen mit Vorher-/Nachher-Werten.
  * `role_assignment_requested`: Protokolliert Zuweisungsanträge für privilegierte Rollen.
  * `role_assignment_approved` / `role_assignment_rejected`: Protokolliert die Entscheidung des Zweitprüfers.

---

## 6. Controller, Views & API-Endpunkte

* **Routen (`app/Config/routes.php`):**
  * `GET /admin/roles/dual-control`: Übersicht & Konfigurationsseite aller Berechtigungen mit 4AP-Umschaltern.
  * `POST /admin/roles/dual-control`: Speichern der 4AP-Konfiguration (`can:role.manage`).
  * `POST /admin/roles/permission-grants/{id}/approve`: Bestehender Endpunkt, erweitert für `role_assignment`.
  * `POST /admin/roles/permission-grants/{id}/reject`: Bestehender Endpunkt, erweitert für `role_assignment`.
* **Views (`views/admin/*`):**
  * `views/admin/roles.php`: Badges für privilegierte 4AP-Rollen, Tab/Button zur 4AP-Konfiguration sowie erweiterte Tabelle für offene Freigaben (inkl. Rollenzuweisungsanträge).
  * `views/admin/role_permissions.php`: Dynamische Badges und Hinweise für 4AP-Berechtigungen basierend auf `requires_dual_control`.
  * `views/admin/role_dual_control.php`: Neue Konfigurationsansicht mit ein-/ausklappbaren Modulen und 4AP-Schaltern pro Berechtigung.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen PHP-Dateien.
- [x] Migration `049_create_dynamic_dual_control_and_privileged_roles.sql` läuft fehlerfrei durch.
- [x] Einzelne Berechtigungen können im Admin-Bereich für 4AP aktiviert und deaktiviert werden.
- [x] Rollen mit 4AP-Rechten sind als privilegiert gekennzeichnet.
- [x] Zuweisung von Benutzern zu privilegierten Rollen erfordert eine 4-Augen-Freigabe.
- [x] Antragsteller kann seinen eigenen Freigabeantrag niemals selbst genehmigen (Self-Approval Prevention).
- [x] Alle Aktionen erzeugen atomare Audit-Logs im Revisionsprotokoll.
- [x] Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `ADMIN_MANUAL.md`, `FolderTree.md`) aktualisiert.
- [x] `php bin/verify_docs.php` schließt mit `[ERFOLG]` ab.
