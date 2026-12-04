# [F-071] Vollständige Herauslösung des Change Managements aus dem Ticketing

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Change Enablement, Release & Deployment Management, Service Configuration Management (CMDB), Architecture Management, Service Desk
* **Verwandte Features:** F-015, F-018, F-019, F-031, F-043, F-046, F-054, F-065

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher waren Changes technisch als Datensätze in der Tabelle `tickets` (`type = 'change'`) mit einer 1:1-Detailtabelle `change_request_details` abgebildet. Dadurch bestand eine direkte harte Abhängigkeit zwischen den Modulen **Change Management (`change_management`)** und **Ticketing (`ticketing`)**:
- Die Change-Detailansicht öffnete `/tickets/{id}`, Phasenwechsel liefen über `/tickets/{id}/change-phase`.
- CAB-Genehmigungen, DAG-Workflows, Vorlagen, Kommentare, Anhänge, Teilaufgaben, E-Mails und CMDB-Asset-Links hingen über Fremdschlüssel an `tickets.id`.
- Bei deaktiviertem Modul `ticketing` war ein eigenständiger Betrieb des Change Managements nicht sauber möglich.
- Changes trugen zwei konkurrierende Lebenszyklus-Felder (`TicketStatus` und `ChangePhase`), die dauerhaft synchronisiert werden mussten.

Durch die Herauslösung wird **Change Management** zu einer vollwertigen, eigenständigen Domäne (analog zu Problem Management und Anwendungsbeschaffung), die unabhängig vom Modul `ticketing` betrieben werden kann. Bestehende Daten werden im Sinne eines Clean Cuts nicht aus `tickets` migriert; stattdessen wird ein sauberes, konsistentes Schema über MySQL/MariaDB, PostgreSQL und MS SQL Server bereitgestellt.

### User Stories
* **Als Change Manager / Agent** möchte ich Changes vollständig über `/changes`, `/changes/create` und `/changes/{id}` planen, prüfen, durchführen und im PIR abschließen – auch wenn das Ticketing-Modul deaktiviert ist.
* **Als CAB-Mitglied / Genehmiger (`approver`)** möchte ich mehrstufige und parallele Change-Freigaben direkt auf `/changes/{id}` sowie in meiner Freigabeübersicht (inkl. `/orders`) entscheiden.
* **Als Endanwender (`requester`)** möchte ich über öffentlich freigegebene Change-Vorlagen (`is_public = 1`) eigene Änderungsanforderungen einreichen, öffentliche Kommentare schreiben und den Status meiner Anträge (inkl. `/orders`) verfolgen.
* **Als Administrator** möchte ich Change-Vorlagen getrennt vom Ticket-Servicekatalog unter `/admin/change-templates` pflegen und sämtliche Change-Rechte über `change.*`-Berechtigungen steuern.
* **Als Bearbeiter** möchte ich direkt aus einem Change heraus E-Mails senden, antworten und weiterleiten sowie eingehende Antworten auf `[CHG-...]` automatisch im Change-Verlauf sehen – auch bei deaktiviertem Ticketing-Modul.
* **Als Service-Desk-Mitarbeiter** möchte ich bei aktivem Ticketing optional Incidents/Service Requests lose mit einem Change verknüpfen (`change_ticket_links`) bzw. aus einem Incident heraus einen Change anlegen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Sämtliche Change-Routen nutzen ausschließlich `change.*`-Berechtigungen (keine `ticket.*`-Abhängigkeiten mehr).

| Rolle | Berechtigung / Sichtbarkeit | Neue / angepasste Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle Changes, Vorlagen, Ausbringungstypen, CAB-Freigaben und Konfiguration | `change.edit`, `change.approve` |
| **Teamlead** | Vollzugriff auf Changes, Planung, Durchführung, Freigabe und Vorlagen | `change.edit`, `change.approve` |
| **Agent** | Changes einsehen, anlegen, bearbeiten, kommentieren, E-Mails senden, durchführen & PIR abschließen | `change.edit` |
| **Approver** | Changes einsehen, CAB-Freigaben und Notfall-Eilfreigaben erteilen | `change.approve` |
| **Requester** | Eigene Changes über öffentliche Vorlagen (`is_public = 1`) einreichen, eigene Changes einsehen und öffentlich kommentieren | `change.create` (nur öffentliche Vorlagen / eigene Sicht über `requester_id`) |
| **Revisor** | Nur Lesezugriff auf alle Changes, Kalender, Verlauf und Audit-Trail | – (nutzt `change.view`) |

---

## 3. Datenbank-Design & Migrationen

Migration **`068_decouple_change_management.sql`** (synchron für `database/migrations/mysql/`, `pgsql/` und `sqlsrv/` sowie `DatabaseMigrationService::TRANSFER_ORDER`):

- **Neue Tabellen:**
  - `changes`: Eigenständige Hauptentität (`id`, `change_number` UNIQUE `CHG#YYYY-MM-DD-NNNN`, `template_id`, `service_center_id`, `requester_id`, `assigned_user_id`, `title`, `description`, `change_category`, `target_type`, `deployment_type_id`, `risk_level`, `impact`, `urgency`, `priority`, `change_phase` inkl. `draft`, `is_emergency_fast_track`, `emergency_justification`, `planned_start_at`, `planned_end_at`, `actual_start_at`, `actual_end_at`, `requires_downtime`, `estimated_downtime_minutes`, `implementation_plan`, `rollback_plan`, `test_plan`, `communication_plan`, `custom_fields`, `publish_maintenance_window`, `monitored_service_id`, `broadcast_id`, `related_problem_id`, `related_known_error_id`, `pir_summary`, `outcome`, `pir_completed_by_user_id`, `pir_completed_at`, `created_at`, `updated_at`).
  - `change_templates`: Eigenständige Change-Vorlagen (`id`, `name`, `slug`, `category`, `description`, `form_schema`, `workflow_definition`, `requires_approval`, `default_change_category`, `default_target_type`, `default_deployment_type_id`, `default_risk_level`, `default_impact`, `default_urgency`, `default_rollback_template`, `default_test_plan_template`, `is_public`, `is_active`, `created_at`, `updated_at`) inkl. Seed der 3 Standard-Change-Vorlagen.
  - `change_asset_links`: n:m-Verknüpfung `changes` ↔ `configuration_items`.
  - `change_ticket_links`: Optionale n:m-Verknüpfung `changes` ↔ `tickets` (nur genutzt, wenn `ticketing` aktiv).
  - `change_comments`: Öffentliche und interne (`is_internal`) Kommentare zu Changes.
  - `change_attachments`: Dateianhänge zu Changes (Speicherung außerhalb `public/` mit SHA-256-Prüfsumme).
  - `change_subtasks`: Umsetzungs-Checklisten und Workflow-Teilaufgaben.
  - `change_approvals`: CAB- und Fach-Genehmigungen mit Fremdschlüssel auf `changes.id`.
  - `change_workflow_steps`: DAG-Workflow-Schritte (inkl. `depends_on`, `is_visible_to_requester`, `approver_source`, Stellvertreter, Webhooks, Subtasks).
  - `change_emails`: Ausgehende und eingehende E-Mail-Korrespondenz zu einem Change (RFC-5322 Threading über `message_id`, `in_reply_to`, `references`).
- **Umgestellte Modul-Referenzen (Clean Cut):**
  - `problems.change_ticket_id` → `problems.change_id` (FK auf `changes.id`, `ON DELETE SET NULL`).
  - `app_procurement_requests.linked_change_ticket_id` → `app_procurement_requests.linked_change_id` (FK auf `changes.id`, `ON DELETE SET NULL`).
  - `ci_drifts.change_id` → FK umgestellt auf `changes.id` (`ON DELETE SET NULL`).
  - `ci_change_attributes.change_id` → FK umgestellt auf `changes.id` (`ON DELETE CASCADE`).
  - Bereinigung von `change_request_details` (Drop) sowie Bereinigung von `service_catalog_items` (`template_type = 'change'`).
- **Nachgelagerte Clean-Cut-Bereinigung (`070_cleanup_legacy_change_tickets.sql`):** Entfernt auf Bestandsinstallationen verbliebene Legacy-Datensätze mit `type = 'change'` aus `tickets` inkl. abhängiger Detailzeilen über alle drei Dialekte (`mysql/`, `pgsql/`, `sqlsrv/`), ohne `audit_logs` anzutasten. Zusätzlich filtert `TicketRepository` Abfragen defensiv auf gültige `TicketType`-Werte (`incident`, `service_request`, `problem`).
- **Neue Berechtigungen:** `change.edit` und `change.approve` inkl. Rollenzuweisung.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `ChangePhase`: Erweitert um `DRAFT = 'draft'`; `correspondingTicketStatus()` entfällt (Single Source of Truth).
  * `TicketType`: Case `CHANGE` wird entfernt (Ticketing umfasst künftig ausschließlich `INCIDENT`, `SERVICE_REQUEST`, `PROBLEM`).
* **Models (`App\Models\*`):**
  * `ChangeRequest` (ersetzt `ChangeRequestDetail` + Ticket-Wrapper)
  * `ChangeTemplate`
  * `ChangeComment`, `ChangeAttachment`, `ChangeSubtask`, `ChangeApproval`, `ChangeWorkflowStep`, `ChangeEmail`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `CreateChangeRequestDto`, `UpdateChangeRequestDto`, `AdvanceChangePhaseDto`, `SaveChangeTemplateDto`, `AddChangeCommentDto`, `CreateChangeSubtaskDto`, `DecideChangeApprovalDto`, `SendChangeEmailDto`
* **Repositories (`App\Repositories\*`):**
  * `ChangeManagementRepository` (vollständig auf `changes`, `change_asset_links`, `change_ticket_links`, `change_comments`, `change_attachments`, `change_subtasks` umgestellt)
  * `ChangeTemplateRepository`
  * `ChangeWorkflowRepository`
  * `ChangeEmailRepository`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene / Neue Services (`App\Services\*`):**
  * `ChangeManagementService`: Vollständiger Lebenszyklus auf `changes` (`CHG#...`), Entwurf/Einreichen, Bearbeiten, Phasenwechsel, Status-Page-Wartungsfenster, CMDB-Wartungsstatus, PIR, Kommentare, Anhänge, Subtasks, Asset- & Ticket-Links.
  * `ChangeWorkflowService`: Eigenständige DAG-Workflow- und CAB-Genehmigungs-Engine für Changes (Rollen, Benutzer, CI-Owner, IRM-Stellen, Custom-/LDAP-Gruppen, Stellvertreter, Webhooks, Subtasks; `SUB_REQUEST` nur bei aktivem `ticketing`).
  * `ChangeTemplateService`: CRUD für `change_templates` inkl. Form-Schema- und DAG-Validierung.
  * `ChangeEmailService`: Bidirektionales E-Mail-Senden, Antworten und Weiterleiten direkt aus `/changes/{id}` via `SmtpQueueService`.
  * `ImapIngestService`: Erkennt `[CHG#...]`-Antworten und ordnet sie direkt in `change_emails` + `change_comments` zu – auch wenn `ticketing` deaktiviert ist (ohne neue Tickets anzulegen).
  * `ProblemService`, `AppProcurementService`, `CiChangeExecutionService`, `CiDriftDetectionService`, `GlobalSearchService`, `ReportingService`, `NavigationService`: Umstellung auf `changes`.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Alle schreibenden Aktionen protokollieren atomar mit `entity_type = 'change'`, `'change_template'`, `'change_approval'`, `'change_deployment_type'`.
* **Domain-Events & Mail-Queue:**
  * CAB-Benachrichtigungen (`CHANGE_CAB_REVIEW`, `CHANGE_DECIDED`) und direkte Change-E-Mails nutzen `SmtpQueueService` unabhängig vom `ticketing`-Modul.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie `docs/gui_guidelines.md`:

* **Web-Controller (`App\Controllers\*`) & Views (`views/*`):**
  * `ChangeController`:
    * `GET /changes` (`views/changes/index.php`)
    * `GET /changes/calendar` (`views/changes/calendar.php`)
    * `GET /changes/create` & `POST /changes` (`views/changes/create.php`)
    * `GET /changes/{id}` (`views/changes/show.php`) – vollständige eigenständige Detailseite mit Phasen, CAB/Workflow, Kommentaren, Anhängen, Subtasks, E-Mail-Kommunikation, CMDB-Assets, SACM-Attributen und optionalen Ticket-Links
    * `POST /changes/{id}/update`, `POST /changes/{id}/phase`, `POST /changes/{id}/assign`
    * `POST /changes/{id}/approvals/decide`
    * `POST /changes/{id}/comments`, `POST /changes/{id}/attachments`, `GET /changes/{id}/attachments/{attachmentId}`
    * `POST /changes/{id}/subtasks`, `POST /changes/{id}/subtasks/{subtaskId}/toggle`, `POST /changes/{id}/subtasks/{subtaskId}/delete`
    * `POST /changes/{id}/emails/send`
    * `POST /changes/{id}/tickets/link`, `POST /changes/{id}/tickets/unlink` (nur bei aktivem `ticketing`)
  * `Admin\ChangeTemplateController`:
    * `GET /admin/change-templates`, `/create`, `/{id}/edit`, `POST` / `toggle` / `delete` (`views/admin/change_templates/*`)
  * `OrderController` (`/orders`): Zeigt bei aktivem `self_service_orders` auch eigene Change-Anträge und offene Change-Genehmigungen.
* **API-Controller (`App\Controllers\Api\*`):**
  * `ChangeApiController`: `GET /api/changes/conflicts`, `GET /api/change-templates/{id}`

---

## 7. Abnahmekriterien & Testfälle

- [ ] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [ ] Keine Superglobals außerhalb der Controller-Schicht.
- [ ] Jede schreibende Änderung erzeugt atomar einen `audit_logs`-Eintrag.
- [ ] Change Management ist vollständig nutzbar, wenn `SystemModule::TICKETING` deaktiviert ist.
- [ ] `TicketType::CHANGE` ist vollständig entfernt; bestehende Module (Problem, App-Beschaffung, CMDB/SACM, Global Search, Reporting) arbeiten gegen `changes`.
- [ ] Alle 3 SQL-Dialekte (`mysql/`, `pgsql/`, `sqlsrv/`) sind synchron und frei von Multiple-Cascade-Paths.
- [ ] `php bin/verify_docs.php` (alle 11 Prüfungen) und `php bin/test.php` (0 Fehler) laufen erfolgreich durch.
