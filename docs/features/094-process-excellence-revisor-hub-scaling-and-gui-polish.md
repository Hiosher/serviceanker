# [F-094] Prozess-Exzellenz: Revisor Evidence-Hub, Bulk-Skalierung, Topologie-/RBAC-Ausbau & GUI-/i18n-Polishing (Phase 3)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Incident Management, Change Enablement, Service Configuration Management (SACM / CMDB), Information Security Management, Identity & Access Governance (IRM), Measurement and Reporting
* **Verwandte Features:** F-001, F-008, F-020, F-027, F-034, F-044, F-046, F-074, F-076, F-079, F-084, F-092, F-093

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Als abschließende Ausbaustufe des rollenbasierten Usability-Audits (`F-092` Phase 0/1, `F-093` Phase 2) schließt Phase 3 die verbleibenden Skalierungs-, Prüfungs-, Visualisierungs- und Feinschliff-Lücken:
1. **Revisor Evidence-Hub & Audit-Transparenz:** `/revisor` und `/audit` fehlten Datumsbereichs-, Akteurs-, Entitäts-ID- und Volltextfilter, Paginierung, echte Kennzahlen (statt statischer Platzhalter), lesbare JSON-Diffs, Entitäts-Drilldown-Links sowie ein gefilterter, modulunabhängiger Audit-CSV-Export; auf `/tickets/{id}` war kein objektbezogener Audit-Trail für Revisoren sichtbar, und im IRM-Modul fehlte trotz `irm.reports.export` ein Kampagnen-CSV-Export.
2. **Skalierung & Effizienz im Tagesbetrieb:** Die Ticket-Queue `/tickets` besaß keine Paginierung und keine Bulk-Aktionen für Bearbeiter; IRM-Rezertifizierungskampagnen mussten Eintrag für Eintrag einzeln bestätigt werden; in der 149-Rechte-Matrix (`role_permissions.php`) fehlten Status-Filter und eine Sticky-Save-Bar (zudem wurden ausstehende 4AP-Anträge fälschlich als `checked` dargestellt), und in der Sidebar fehlte ein 4AP-Antragszähler für Administratoren.
3. **Topologie, SACM, Krisen-Handover & GUI-Feinschliff:** Der CMDB-Topologie-Graph platzierte alle Knoten auf einem Kreis (Überlappung ab ~12 Knoten), färbte den Root-Knoten pauschal grün und listete im Blast-Radius nur Services; `drifts.php` und `baseline_diff.php` nutzten invertierte Soll-/Ist-Farben und fehlten Status-Filter/Notizen; im Major-Incident-PIR fehlten Executive-Highlights (`$pinned`) sowie der 1-Klick-Übergang zum Folge-Problem; in Schwachstellen-, Admin- und Such-Views bestanden verbleibende hartcodierte Texte, `number_format()`-Aufrufe, `<td class="action-group">` und fehlende Detailkontexte (`$advisory->description`, `$products`, `Meine Findings`, Webhook-Edit).

### User Stories
* **Als Revisor (`revisor`)** möchte ich im Evidence-Hub `/revisor` nach Zeitraum, Akteur, Entitäts-ID und Volltext filtern, paginieren, direkt in geprüfte Objekte springen, gefilterte Nachweise unabhängig vom Reporting-Modul als CSV exportieren sowie Audit-Trails direkt am Ticket und IRM-Kampagnen-Exporte nutzen.
* **Als Agent / Teamlead** möchte ich in `/tickets` paginieren und mehrere Tickets gesammelt zuweisen oder in gültige Zwischenstatus überführen, sowie in Major-Incident-PIRs angepinnte Meilensteine sehen und mit 1 Klick ein Folge-Problem anlegen.
* **Als Approver / IRM-Prüfer** möchte ich in IRM-Rezertifizierungskampagnen mehrere offene Einträge gebündelt prüfen können (unter Wahrung der 4AP-Selbstfreigabesperre).
* **Als Asset Manager** möchte ich einen überlappungsfreien konzentrischen Topologie-Graphen mit realer Root-Statusfarbe, vollständigem Blast-Radius (Services, Anwendungen, Infrastruktur) sowie klaren Drift- und Baseline-Diff-Ansichten nutzen.
* **Als Systemadministrator** möchte ich offene 4AP-Anträge direkt als Zähler in der Sidebar erkennen, die 149-Rechte-Matrix nach Status filtern und über eine Sticky-Save-Bar speichern sowie Webhooks direkt bearbeiten können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt; alle Funktionen nutzen strikt die bestehenden Berechtigungen:

| Rolle | Berechtigung / Erweiterung | Schutz / Guard |
| :--- | :--- | :--- |
| **Revisor** | Evidence-Hub (`/revisor`, `/audit`, `/revisor/export`, `/audit/export`), Ticket-Audit-Trail, IRM-Kampagnen-Export | `audit.view`, `audit.view_ip`, `irm.reports.export`, strikt Read-Only (`is_revisor()`) |
| **Agent / Teamlead** | Ticket-Queue Paginierung & Bulk-Aktionen (`POST /tickets/bulk`), MIM-War-Room & PIR-Handover, „Meine Findings“-Filter | `ticket.work`, `major_incident.manage`, `problem.create`, `!is_revisor()`, Center-Isolation pro Ticket |
| **Approver / IRM-Prüfer** | IRM-Bulk-Entscheidung (`POST /irm/certification/{id}/bulk-decide`) | `irm.certify`, Kampagnen-Prüfer-Bindung / `approval.override`, Selbstfreigabesperre je Zeile |
| **Asset Manager** | Konzentrische Topologie, vollständiger Blast-Radius, Drift-Statusfilter/-Notizen, Baseline-Diff | `cmdb.topology_view`, `cmdb.drift_view`, `cmdb.drift_manage`, `!is_revisor()` |
| **Admin** | Sidebar-4AP-Zähler, Sticky-Save-Bar & Statusfilter in `role_permissions.php`, Webhook-Bearbeitung | `role.manage`, `system.settings`, `webhook.manage`, `!is_revisor()` |

---

## 3. Datenbank-Design & Migrationen

Keine Schema-Änderungen oder neue SQL-Migrationen erforderlich; sämtliche Erweiterungen arbeiten auf dem bestehenden Multi-DBMS-Schema (MySQL/MariaDB, PostgreSQL, MS SQL Server).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **`App\DTOs\AuditLogFilterDto`:** Erweiterung um optionale `?string $dateFrom = null`, `?string $dateTo = null`, `?string $searchQuery = null`.
* **`App\DTOs\Navigation\NavigationContextDto` & `NavigationItemDto`:** Erweiterung um optionales `int $pendingDualControlCount = 0` bzw. `?int $badgeCount = null` für Admin-4AP-Badges in der Sidebar.
* **`App\DTOs\Vulnerability\VulnerabilityFindingFilterDto`:** Erweiterung um optionales `?int $assignedUserId = null` für den Schnellfilter *„Nur meine Findings“*.
* **`App\Repositories\AuditLogRepository`:** Erweiterung um `countByFilter()`, `getSummaryStats()`, Datumsbereichs- und Multi-DBMS-portable Volltextsuche (`ESCAPE '!'`, eindeutige PDO-Parameter) unter Wahrung der strikten Append-Only-Regel.
* **`App\Repositories\TicketRepository`:** Erweiterung um `countByFilter(TicketFilterDto $filter)` und Paginierungsunterstützung (`page`/`per_page`/`offset`, `ESCAPE '!'`).
* **`App\Repositories\CiDriftRepository` & `CiDriftDetectionService`:** Erweiterung um `findByStatusGroup()` / `getDrifts()` (`open` | `resolved` | `all`) sowie validiertes Zurücksetzen von `status` und `type`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Services\AuditLoggerService`:** Neue Fassadenmethoden `countByFilter()` und `getSummaryStats()` für reale Evidence-Hub-Kennzahlen und Paginierung.
* **`App\Services\GlobalSearchService`:** Vollständige Lokalisierung sämtlicher Treffer-Sublabels über `Translator::trans()`.
* **`App\Services\NavigationService`:** Berechnung bzw. Weitergabe von `$pendingDualControlCount` für das Admin-Menü.
* **Bulk-Operationen (`TicketController::bulkAction()`, `CertificationController::bulkDecide()`):** Delegieren pro Eintrag an `TicketService` bzw. `CertificationService`, sodass State-Machine-Invarianten, Center-Isolation, Selbstfreigabesperren und atomare Audit-Logs pro geändertem Datensatz lückenlos erhalten bleiben.

---

## 6. Controller, Views & Frontend (CSS / Vanilla ES6 JS)

* **Routen (`app/Config/routes.php`):**
  * `GET /audit/export` & `GET /revisor/export` (`AuditLogController::exportCsv`, `can:audit.view`)
  * `GET /irm/certification/{id}/export` (`CertificationController::exportCsv`, `can:irm.reports.export`, `module:irm`)
  * `POST /irm/certification/{id}/bulk-decide` (`CertificationController::bulkDecide`, `can:irm.certify`, `module:irm`)
  * `POST /tickets/bulk` (`TicketController::bulkAction`, `can:ticket.work`, `module:ticketing`)
* **Views:** `views/revisor/index.php`, `views/audit/index.php`, `views/tickets/{index,show}.php`, `views/irm/certification_show.php`, `views/admin/{role_permissions,webhooks}.php`, `views/admin/vulnerabilities/index.php`, `views/cmdb/{topology,drifts,baseline_diff}.php`, `views/major_incidents/{war_room,pir}.php`, `views/vulnerabilities/{index,show,advisory_show,triage,exceptions,reports,campaigns,campaign_show}.php`, `views/partials/sidebar.php`.
* **CSS & ES6-JS:** `public/assets/css/components.css`, `public/assets/js/modules/{cmdb_assets,admin_users_rbac,admin_integrations,tickets,irm}.js`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & Mandanten-Isolation:** Bulk-Aktionen prüfen Vertraulichkeit, Berechtigungen und `!isReadOnlyRevisor()` je einzelnem Datensatz; CSV-Exporte nutzen `CsvSafetyHelper` (`escape: ''`), respektieren `audit.view_ip` und senden `Content-Security-Policy: sandbox` sowie `X-Content-Type-Options: nosniff`; vertrauliche Major Incidents blenden öffentliche Status-Page-Synchronisation aus.
- [x] **Multi-DBMS-Portabilität:** Alle neuen Filter- und Count-Queries nutzen portables `LIKE ... ESCAPE '!'` und eindeutige benannte PDO-Parameter.
- [x] **GUI-, CSP- & i18n-Sicherheit:** Keine Inline-Skripte/-Styles/`on*=`, keine `#hex`-Farbliterale außerhalb `:root`, keine Bootstrap-Klassen, 100 % DE/EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Dateien.
- [x] Neue Regressionstest-Suite `tests/Unit/ProcessExcellenceAndRevisorHubTest.php`.
- [x] `python3 website/prepare_docs.py` (0 Fehler), `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
