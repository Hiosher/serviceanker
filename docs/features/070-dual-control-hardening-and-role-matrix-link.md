# [F-070] Härtung des 4-Augen-Prinzips (Admin-Standardrechte, 4AP-geschützte Aufhebung & Rollen-Matrix-Direktlink)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Continual Improvement, Service Desk
* **Verwandte Features:** F-004 (Erweiterte Benutzer-, Rollen- & Berechtigungsverwaltung), F-042 (Dynamische 4-Augen-Prinzip-Verwaltung)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Obwohl ServiceAnker mit F-042 bereits eine dynamische 4-Augen-Prinzip-Verwaltung (`/admin/roles/dual-control`) bietet, bestanden im administrativen Alltag drei Governance- und Ergonomie-Lücken:
1. **Unzureichende Standard-Vorbelegung:** Ab Werk war ausschließlich `audit.view_ip` mit `requires_dual_control = 1` vorbelegt. Kritische Administrationsrechte (`user.manage`, `role.manage`, `system.settings`) konnten daher standardmäßig im 2-Augen-Prinzip an andere Rollen vergeben werden.
2. **Aufhebung der 4AP-Pflicht im 2-Augen-Prinzip:** Unter `/admin/roles/dual-control` konnte ein einzelner Administrator eine bestehende 4AP-Pflicht für Berechtigungen sofort und ohne Zweitprüfung deaktivieren – wodurch sich der 4AP-Schutz im 2-Augen-Prinzip aushebeln ließ.
3. **Fehlender Direkteinstieg aus Rollensicht:** Beim Bearbeiten der Berechtigungs-Matrix einer Rolle (`/admin/roles/{id}/permissions`) fehlte ein direkter Link zur zentralen 4-Augen-Konfiguration (`/admin/roles/dual-control`).

### User Stories
* **Als Administrator** möchte ich direkt aus der Berechtigungs-Matrix einer Rolle (`/admin/roles/{id}/permissions`) zur zentralen 4-Augen-Konfiguration (`/admin/roles/dual-control`) springen können, damit ich 4AP-Regeln ohne Umweg verwalten kann.
* **Als Sicherheitsbeauftragter / Revisor** möchte ich, dass kritische Administrationsrechte (`user.manage`, `role.manage`, `system.settings`) standardmäßig mit 4AP vorbelegt sind, damit keine privilegierte Rechteausweitung im 2-Augen-Prinzip möglich ist.
* **Als Revisor** möchte ich, dass das Aktivieren zusätzlicher 4AP-Schutzregeln sofort greift, das **Entfernen** einer 4AP-Pflicht jedoch zwingend eine Zweitprüfung durch einen zweiten Administrator erfordert.
* **Als Systemadministrator** möchte ich, dass beim Seeding automatisch zwei Admin-Konten (`admin`, `admin2`) angelegt werden und das System stets mindestens zwei aktive Administratoren (`UserService::MIN_ACTIVE_ADMINS = 2`) erzwingt, damit das Vier-Augen-Prinzip niemals in einen Deadlock läuft.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Permission-Slugs erforderlich. Bestehende Berechtigungen:

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungsschlüssel |
| :--- | :--- | :--- |
| **Admin** | Direkter Einstieg aus `/admin/roles/{id}/permissions`, Aktivierung neuer 4AP-Rechte (sofort), Beantragung & Zweitprüfung der Aufhebung bestehender 4AP-Rechte | `role.manage` |
| **Teamlead** | Kein Zugriff | – |
| **Agent** | Kein Zugriff | – |
| **Approver** | Kein Zugriff | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Lesender Einblick in 4AP-Konfiguration, offene Aufhebungsanträge und Audit-Trail | `user.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `067_harden_dual_control_defaults_and_removal.sql` (synchron unter `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/`):
1. Vorbelegung `requires_dual_control = 1` für `user.manage`, `role.manage` und `system.settings`.
2. Spalte `permission_grant_requests.role_id` auf `NULL`-fähig umstellen, damit globale 4AP-Aufhebungsanträge (`grant_type = 'dual_control_removal'`, `role_id = NULL`, `permission_slug = '<slug>'`) revisionssicher gespeichert werden können.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\PermissionGrantType`: Neuer Case `DUAL_CONTROL_REMOVAL = 'dual_control_removal'` (`Aufhebung 4-Augen-Prinzip`).
* **Models (`App\Models\*`):**
  * `App\Models\PermissionGrantRequest`: `public ?int $roleId` (nullable für globale 4AP-Konfigurationsanträge).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\RequestDualControlRemovalDto`: Typisierte Übergabe für 4AP-Aufhebungsanträge.
* **Repositories (`App\Repositories\*`):**
  * `PermissionRepository`: `setDualControlForSlug(string $slug, bool $requiresDualControl): void`.
  * `PermissionGrantRequestRepository`: `LEFT JOIN roles` in `baseSelect()`, `insertDualControlRemoval()`, `findPendingDualControlRemovalByPermission()`, `findPendingDualControlRemovals()`, `revokeDualControlRemoval()`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`RoleService::updateDualControlPermissions()`:**
  * Neu aktivierte 4AP-Rechte werden sofort atomar wirksam (`requires_dual_control = 1`).
  * Abgewählte 4AP-Rechte bleiben aktiv (`requires_dual_control = 1`) und erzeugen stattdessen einen `DUAL_CONTROL_REMOVAL`-Antrag (`permission_grant_requests`) samt Audit-Log (`dual_control_removal_requested`).
  * Werden Rechte mit offenem Aufhebungsantrag erneut ausgewählt, wird der offene Antrag automatisch widerrufen (`revoked`).
  * `audit.view_ip` bleibt weiterhin vollständig unentfernbar.
* **`RoleService::decidePermissionGrant()`:**
  * Verarbeitet `PermissionGrantType::DUAL_CONTROL_REMOVAL` unter strikter Selbstfreigabesperre (`reviewerUserId !== requestedByUserId`).
  * Bei Genehmigung wird `requires_dual_control = 0` atomar gesetzt und `dual_control_removal_approved` protokolliert; bei Ablehnung `dual_control_removal_rejected`.

---

## 6. Controller, Views & API-Endpunkte

* **`RoleController`:**
  * `dualControlSettings()`: Lädt `pendingRemovals` für die Anzeige offener Aufhebungsanträge.
  * `updateDualControlSettings()`: Wertet Rückgabewert von `RoleService::updateDualControlPermissions()` aus und gibt bei beantragten Aufhebungen eine klare Info-Meldung aus.
  * `approvePermissionGrant()` / `rejectPermissionGrant()`: Spezifische Rückmeldungen für `DUAL_CONTROL_REMOVAL`.
* **Views (`views/admin/*`):**
  * `views/admin/role_permissions.php`: Direkter Link-Button **„4-Augen-Prinzip verwalten“** (`/admin/roles/dual-control`) in der Toolbar.
  * `views/admin/role_dual_control.php`: Karte für ausstehende 4AP-Aufhebungen inkl. Zweitprüfungs-Aktionen sowie Pending-Hinweis an betroffenen Berechtigungskarten.
  * `views/admin/roles.php`: Korrekte Darstellung globaler `DUAL_CONTROL_REMOVAL`-Anträge im 4-Augen-Cockpit.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten/neuen PHP-Dateien.
- [x] Migration `067_harden_dual_control_defaults_and_removal.sql` für MySQL, PostgreSQL und SQL Server angelegt.
- [x] Direkter Link zu `/admin/roles/dual-control` in `/admin/roles/{id}/permissions` vorhanden.
- [x] `user.manage`, `role.manage` und `system.settings` per Migration standardmäßig mit `requires_dual_control = 1` vorbelegt.
- [x] Entfernen einer 4AP-Pflicht erzeugt einen 4AP-Antrag; Aktivieren greift sofort; Selbstfreigabe ist gesperrt; Zweitprüfer-Freigabe hebt 4AP atomar auf.
- [x] Alle schreibenden Aktionen erzeugen atomare Audit-Logs.
- [x] Unit-Tests (`DynamicDualControlAndPrivilegedRolesTest`) und `php bin/verify_docs.php && php bin/test.php` erfolgreich.
