# [F-058] Modulunabhängige Pflege organisatorischer Stellen in den Systemeinstellungen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Workforce & Talent Management, Service Configuration Management (CMDB), Service Request Management, Architecture Management
* **Verwandte Features:** F-014, F-019, F-039, F-046, F-056

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Organisatorische Stellen (`org_positions`) und deren Stellenbesetzung (`user_positions`) wurden mit Feature `F-014` als Bestandteil des Moduls *Identity & Rights Management (IRM)* eingeführt. Inzwischen werden organisatorische Stellen jedoch modulübergreifend genutzt:
- **CMDB (`F-004` / `F-014`):** Fachverantwortliche (`business_owner_position_id`), Technische Verantwortliche (`technical_owner_position_id`) und Berechtigungsmanager (`access_manager_position_id`).
- **Ticket-Vorlagen & Freigabe-Workflows (`F-015` / `F-039`):** Genehmigungsschritte durch organisatorische Stellen oder den disziplinarischen Vorgesetzten (`supervisor_position_id`).
- **Anwendungsbeschaffung (`F-046` / `F-056`):** Governance-Zuständigkeiten (`business_owner`, `functional_admin`, `technical_owner`) sowie Fachprüfungs-Gates auf Basis organisatorischer Stellen.

Wird das optionale IRM-Modul (`SystemModule::IRM`) gemäß `F-019` abgeschaltet, war die Verwaltung der organisatorischen Stellen (`/irm/positions`) bisher durch die Modul-Middleware blockiert und in der Navigation ausgeblendet. Zudem wurden beim Anlegen und Bearbeiten von Beschaffungsanträgen (`AppProcurementController`) die aktiven Stellen bei deaktiviertem IRM nicht geladen.

### User Stories
* **Als Systemadministrator (`system.settings`)** möchte ich bei deaktiviertem IRM-Modul die organisatorischen Stellen inkl. Vorgesetzten-Hierarchie und Mitarbeiter-Zuweisung direkt in den Systemeinstellungen (`/admin/settings?tab=positions`) pflegen können, damit CMDB, Ticket-Genehmigungen und Anwendungsbeschaffung weiterhin auf aktuelle Organisationsstrukturen zugreifen können.
* **Als Systemadministrator** möchte ich, dass bei deaktiviertem IRM-Modul sämtliche IRM-spezifischen Sollkonzept-Funktionen (Standard-Berechtigungen an CIs, Einreihung in die Provisionierungs-Queue) ausgeblendet bzw. übersprungen werden, während bei aktiviertem IRM-Modul die Verwaltung nahtlos an gewohnter Stelle unter `/irm/positions` verbleibt.
* **Als Antragsteller in der Anwendungsbeschaffung** möchte ich auch bei deaktiviertem IRM-Modul aktive organisatorische Stellen für Governance-Rollen und Fragebögen auswählen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Stellen-Stammdaten & Stellenbesetzung (im IRM-Modul und in den Systemeinstellungen) | `system.settings`, `irm.positions.manage` |
| **Teamlead / Agent** | Zugriff auf Stellenverwaltung, sofern mit `system.settings` oder `irm.positions.manage` ausgestattet | `system.settings`, `irm.positions.manage` |
| **Revisor** | Lesezugriff auf Stellen und Stellenbesetzung | `irm.audit.view`, `system.settings` |

---

## 3. Datenbank-Design & Migrationen

Es sind keine Schema-Änderungen erforderlich. Die bestehenden Tabellen `org_positions` und `user_positions` aus [`database/migrations/012_create_irm_tables.sql`](../../database/migrations/012_create_irm_tables.sql) werden unverändert als zentrale Organisations-Stammdaten genutzt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\SystemModule::IRM` (Steuerung der Verortung und des Funktionsumfangs zwischen `/irm/positions` und `/admin/settings?tab=positions`)
* **Models (`App\Models\*`):**
  * `App\Models\OrgPosition`
  * `App\Models\UserPosition`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\CreateOrgPositionDto`
  * `App\DTOs\UpdateOrgPositionDto`
  * `App\DTOs\AssignUserPositionDto`
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\IrmRepository` (`findAllPositions`, `findPositionById`, `insertPosition`, `updatePosition`, `deletePosition`, `findUsersByPosition`, `assignUserToPosition`, `findSupervisorUserForPosition`)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene Services (`App\Services\*`):**
  * `App\Services\IrmService`:
    * `createPosition()`, `updatePosition()`, `deletePosition()` arbeiten modulunabhängig mit atomarer Audit-Protokollierung.
    * `assignUserToPosition()` prüft über ` evaluateSollEntitlements` (bzw. den Status von `SystemModule::IRM`), ob das IRM-Sollkonzept ausgewertet und in `irm_provisioning_queue` eingereiht werden soll. Ist IRM deaktiviert (`evaluateSollEntitlements: false`), wird ausschließlich die Zuordnung in `user_positions` samt Audit-Log-Eintrag (`user_assigned_to_position`) atomar gespeichert.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `org_position_created`, `org_position_updated`, `org_position_deleted` (`entity_type = 'org_position'`)
  * `user_assigned_to_position` (`entity_type = 'user_position'`)

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`):

* **Web-Controller (`App\Controllers\*`) & Views (`views/*`):**
  * `App\Controllers\Admin\SystemSettingsController`:
    * Lädt bei deaktiviertem IRM-Modul alle organisatorischen Stellen (`positions`) für den Reiter `positions` (`GET /admin/settings?tab=positions`).
    * Leitet `GET /admin/settings?tab=positions` automatisch auf `/irm/positions` weiter, sofern das IRM-Modul aktiv ist.
  * `App\Controllers\Irm\PositionController`:
    * Unterstützt sowohl den Betrieb im IRM-Kontext (`/irm/positions*`) als auch im Systemeinstellungs-Kontext (`/admin/settings/positions*`).
    * Automatische Weiterleitung für GET-Routen:
      * Ist `SystemModule::IRM` **inaktiv**, leitet `GET /irm/positions` auf `/admin/settings?tab=positions` und `GET /irm/positions/{id}` auf `/admin/settings/positions/{id}` weiter.
      * Ist `SystemModule::IRM` **aktiv**, leitet `GET /admin/settings/positions/{id}` auf `/irm/positions/{id}` weiter.
    * Schreibende Aktionen (`POST /admin/settings/positions`, `POST /admin/settings/positions/{id}`, `POST /admin/settings/positions/{id}/delete`, `POST /admin/settings/positions/{id}/assign`) stehen mit Berechtigung `system.settings` oder `irm.positions.manage` zur Verfügung.
  * `App\Controllers\AppProcurementController`:
    * `create()` und `edit()` laden aktive organisatorische Stellen (`$this->irmRepository->findAllPositions(true)`) unabhängig vom Aktivierungsstatus des IRM-Moduls.
  * Views:
    * `views/admin/settings/index.php`: Neuer Reiter „Organisatorische Stellen“ (`data-tab="tab-positions"`), der nur bei deaktiviertem IRM-Modul gerendert wird.
    * `views/irm/positions_index.php` & `views/irm/positions_show.php`: Kontextbewusste Darstellung (Ausblendung der IRM-Sollkonzept-Karten und IRM-Buttons sowie Anpassung der Rücksprung- und Formular-URLs bei deaktiviertem IRM-Modul).

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede schreibende Änderung erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Bei deaktiviertem IRM-Modul erscheint der Reiter „Organisatorische Stellen“ in `/admin/settings?tab=positions` und `/irm/positions` leitet dorthin weiter.
- [x] Bei aktiviertem IRM-Modul wird der Reiter in den Systemeinstellungen ausgeblendet und `/admin/settings?tab=positions` leitet auf `/irm/positions` weiter.
- [x] Unit-/Integrationstests unter `tests/` erfolgreich und `php bin/verify_docs.php` besteht alle 11 Prüfungen.
