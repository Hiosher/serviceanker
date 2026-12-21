# [F-092] Rollenadaptive Startseite, Zentraler Genehmigungs-Hub, Asset-Manager-Ausbau & View-Usability-/RBAC-Parität

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Change Enablement, Service Configuration Management (CMDB), IT Asset Management (ITAM / SAM), Information Security Management, Continual Improvement
* **Verwandte Features:** F-010, F-017, F-018, F-019, F-035, F-040, F-042, F-043, F-046, F-054, F-071, F-076, F-077, F-079, F-081

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Ein rollenbasiertes Usability-Audit aller ~140+ WebGUI-Views im Abgleich mit Routen, `NavigationService`, Middleware und RBAC-Matrix deckte drei strukturelle Hürden auf:
1. **Einheits-Startseite ohne Rollenfokus:** Alle 7 ITIL-Rollen sahen dieselbe Melder-zentrierte Startseite (Smart Search + Störung/Anfrage-Kacheln + duplizierte Sidebar-Kacheln), während operative Rollen (Bearbeiter, Teamleitung, Genehmiger, Prüfer, Inventarverwalter, Administrator) ihre täglichen Kern-KPIs und Sofortaktionen nicht oberhalb der Falz sahen.
2. **Fehlender zentraler Genehmigungs-Hub:** Bei aktiviertem Ticketing verschwand `/orders` aus der Sidebar, und `/orders?tab=approvals` bündelte weder Ticket-Freigaben (`ticket_approvals`) noch Beschaffungs-Prüfgates noch 4AP-Schwachstellenausnahmen.
3. **RBAC-/Read-Only-Drift & kritische Blocker:** Die Rolle `asset_manager` war von CMDB-Schreibrouten (`can:ticket.work`), SACM, SAM und CMDB-Import/Export ausgeschlossen; `teamlead` war von `/reports` und dem Sidebar-Link `/admin/csat` ausgesperrt und erhielt 403-Sidebar-Links (`/admin/sla`, `/admin/llm`, `/data/import`); `approver` erhielt 0 Einträge/403 bei Vulnerability-Ausnahmen; `revisor` (inkl. Custom-Revisor-Rollen via `base_role`) sah über 15 Schreibformulare mit garantierten 403-Fehlern; zudem bestanden Funktionsblocker im Daten-Import/-Export (`getTemplateById`), mobiler Navigation (`#sidebar-mobile-toggle`), QR-Etiketten (`viewBox`), Gast-Status-Abos (`isPublic`), MFA-Setup/Recovery-Codes, Change-Konfliktprüfung und War-Room-Zeitzonen.

### User Stories
* **Als Melder (`requester`)** möchte ich eine aufgeräumte Self-Service-Startseite ohne 403-Links, funktionierende CMDB-Vorausfüllung im Katalog sowie eine korrekte Gast-Statusbenachrichtigung erhalten.
* **Als Bearbeiter (`agent`)** möchte ich beim Öffnen der Startseite sofort meine zugewiesenen, unzugewiesenen und SLA-kritischen Tickets sehen und nicht über 403-Schaltflächen stolpern.
* **Als Teamleitung (`teamlead`)** möchte ich meine KPI-/SLA-Berichte (`/reports`), CSAT (`/admin/csat`), SLA-Profile (`/admin/sla`), KI-Konfiguration (`/admin/llm`) und Team-Steuerungs-KPIs ohne 403-Sperren nutzen können.
* **Als Genehmiger / CAB (`approver`)** möchte ich eine zentrale Übersicht **„Meine Genehmigungen“** über alle 5 Freigabe-Domänen (Tickets, Changes/CAB, Anwendungsbeschaffung, IRM-Rezertifizierungen, 4AP-Schwachstellenausnahmen) direkt aus Startseite und Sidebar erreichen.
* **Als Prüfer (`revisor` inkl. Custom-Revisor)** möchte ich überall eine konsistente schreibgeschützte Prüfoberfläche ohne 403-Schreibformulare und korrekte Drift-Statusanzeigen erhalten.
* **Als Inventarverwalter (`asset_manager`)** möchte ich CIs anlegen, bearbeiten, verknüpfen, SACM-Baselines/Drifts/Topologie, Verträge & Lizenzen (SAM) sowie CMDB-Imports/-Exporte produktiv pflegen und scannbare QR-Etiketten drucken.
* **Als System-Administrator (`admin`)** möchte ich offene 4-Augen-Freigaben (Rollen/Rechte & Module) direkt auf der Startseite sehen, funktionsfähigen Daten-Import/-Export nutzen und gefährliche DSGVO-Läufe per Bestätigungsdialog absichern.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Änderungen (Migration `086` & Routen) |
| :--- | :--- | :--- |
| **Admin** | System- & Governance-Startseite (inkl. 4AP-Banner), reparierter Import/Export, DSGVO-Bestätigung | Bestehende Vollrechte unverändert |
| **Teamlead** | Team-Queue- & SLA-Startseite, Zugang zu `/reports`, `/api/kpi`, `/admin/csat`, `/admin/sla` (Read-Only), `/admin/llm` (Read-Only), `/admin/cmdb/external` (Sync) | Routen-Abgleich (`report.view`, `report.export`, `sla.override`, `llm_config.view`, `cmdb.external.sync`) |
| **Agent** | Operative Bearbeiter-Startseite (Meine/Unzugewiesene/SLA-kritisch), saubere SACM-/Procurement-/Vulnerability-Guards | Bestehende Rechte + saubere View-Guards |
| **Approver** | Genehmiger-Startseite + zentraler Hub „Meine Genehmigungen“ (`/orders?tab=approvals`) inkl. funktionierender 4AP-Schwachstellenausnahmen | `VulnerabilityAccessService`-Scope für `vulnerability.exception.approve` |
| **Asset Manager** | CMDB- & SAM-Startseite, vollwertige CMDB-/SACM-/SAM-/Data-CMDB- & Basis-Self-Service-Rechte | **Migration `086`:** +26 bestehende Berechtigungs-Slugs für `asset_manager` (SACM, SAM, CMDB-Import/-Export, `procurement.transition`, Self-Service) sowie CMDB-Schreibrouten `can:cmdb.manage,ticket.work` |
| **Requester** | Fokussierte 3-Schichten-Self-Service-Startseite ohne 403-Links, CMDB-Attribut-Auto-Fill | `/api/cmdb/{id}/attributes` um `ticket.create` ergänzt |
| **Revisor** | Prüfer-Startseite mit Audit-Überblick, konsistente `Session::isReadOnlyRevisor()`-/`is_revisor()`-Erkennung (`role_slug` & `base_role`) | Schließung aller UI-Schreib-Leaks & Korrektur offener Drifts |

---

## 3. Datenbank-Design & Migrationen

Neue portierbare SQL-Migration **`086_expand_asset_manager_role_permissions.sql`** synchron in `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/` (keine neuen Tabellen, ausschließlich idempotente `role_permissions`-Verknüpfungen bestehender Slugs für die Systemrolle `asset_manager`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **`App\DTOs\Approval\ApprovalHubSummaryDto`:** Typisiertes `readonly class`-DTO zur modulübergreifenden Bündelung offener Freigaben über alle 5 Genehmigungsdomänen (Tickets, Changes/CAB, Anwendungsbeschaffung, Schwachstellen-4AP-Ausnahmen, aktive IRM-Rezertifizierungskampagnen) inkl. `totalCount()`, `isEmpty()` und `counts()`.
* **`App\Core\Session`:** Neue Hilfsmethode `Session::isReadOnlyRevisor(): bool` (prüft `role_slug === 'revisor' || base_role === 'revisor'` konsistent zu `RevisorReadOnlyMiddleware`).
* **`App\Core\View`:** Neuer globaler View-Helper `is_revisor(): bool`.
* **`App\DTOs\Navigation\NavigationContextDto`:** Erweiterung um optionales `bool $isReadOnlyRevisor = false` für konsistente Behandlung von Custom-Revisor-Rollen.
* **`App\Models\ServiceIncidentBroadcast`:** Explizite Eigenschaft `bool $isPublic = true` (abgeleitet aus `monitored_services.is_visible_public`) zur Reparatur der Gast-Abonnements.
* **`App\Models\SoftwareLicense`:** Ablaufstatus-Hilfsmethoden (`isExpired()`, `isExpiringSoon()`, `getComplianceStatus()`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Services\ApprovalHubService`:** Zentrale, modul- und vertraulichkeitsbewusste Aggregation aller persönlichen offenen Genehmigungen über Tickets, Changes/CAB, Anwendungsbeschaffung, 4AP-Schwachstellenausnahmen (inkl. Selbstfreigabesperre) und aktive IRM-Rezertifizierungskampagnen (inkl. Stellvertreter-Auflösung).
* **`App\DTOs\AddTicketCommentDto` & `App\Services\TicketService`:** Erweiterung um optionales `?string $authorRoleSlug = null`, sodass aktive Ticket-Genehmiger (`$isActiveApprover`) interne Rückfragekommentare an das Support-Team verfassen können.
* **`App\Services\NavigationService`:** Modulübergreifender Menüpunkt „Meine Genehmigungen“ (`/orders?tab=approvals`) in der `overview`-Gruppe bei aktivem Ticketing für Genehmigerrollen (bei unverändertem Ausblenden der `orders`-Gruppe nach F-054); Freischaltung von `reporting-revision` für `report.view`/`csat.view`; präzise Data-Import-/Export-Guards; `/admin/cmdb/api-keys` & `/app-procurement/reporting`; Bereinigung von `service-config` (`category.view`) sowie `vuln_imports`/`vuln_shadow_it` für Approver; fehlende `isOpen`-Pfade.
* **`App\Services\VulnerabilityAccessService`:** Freigabe der Ausnahmesicht und -entscheidung im nicht-vertraulichen Scope für Rollen mit `vulnerability.exception.approve` (ohne Zwang zur operativen `service_center_users`-Zuweisung).
* **`App\Services\StatusPageService`:** Korrektur der `isPublic`-Auswertung und `publicOnly`-Filterung für Gast-Status-Abonnements.
* **`App\Services\AssetLabelService`:** Dynamische `viewBox` für QR- und Barcode-SVGs sowie `mb_strimwidth()` für UTF-8-Namen.
* **`App\Services\CmdbService`:** Serverseitige Statussperre für bereits DIN-66399-ausgemusterte CIs und Zulassung der Entsorgungsbuchung auf bereits stillgelegten CIs ohne Nachweis.
* **`App\Services\ImportService`:** Erfassung von Validierungsfehlern ab Zeile 51 in der Dry-Run-Vorschau.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller & Views:**
  * `DashboardController` (`resolveRoleProfile()`) + `views/dashboard/index.php`: Rollenprofil-Auflösung (`requester`, `agent`, `teamlead`, `approver`, `revisor`, `asset_manager`, `admin` – strikt nur für `role_slug === 'admin'`) mit rollenspezifischem Cockpit, KPIs, Fokus-Bannern (4AP-Anträge, offene Genehmigungen, aktive Major Incidents, Asset-/Lizenz-Compliance, SLA-Warnungen), einklappbarem Self-Service-Zusatzbereich für operative Rollen und Beibehaltung der Admin-Widget-Toggles.
  * `OrderController` + `views/orders/index.php`: 5-Domänen-Genehmigungs-Hub (Tickets, Changes/CAB, Beschaffung, Schwachstellen-4AP, aktive IRM-Kampagnen) + Tab-Validierung.
  * `DataManagementController`, `ReportController`, `PasswordResetController`, `ProfileMfaController`, `AuthController`, `CertificationController`, `CannedResponseAdminController`, `MacroAdminController`, `LicenseController`, `KnowledgeBaseController`, `MajorIncidentApiController`.
  * Layout & Modul-Views: `views/layouts/app.php` (`#sidebar-mobile-toggle`, Topbar-Guards), `views/vulnerabilities/*`, `views/contracts/show.php`, `views/licenses/*`, `views/cmdb/*`, `views/data/*`, `views/irm/*`, `views/procurement/*`, `views/tickets/show.php`, `views/changes/*`, `views/problems/*`, `views/major_incidents/*`, `views/admin/*`, `views/kb/show.php`, `views/status/index.php`, `views/profile/*`.
* **Vanilla JS & CSS:** `public/assets/css/{main,components}.css`, `public/assets/js/modules/{tickets,cmdb_assets,collision,major_incidents}.js`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue/angepasste Routen strikt über `AuthMiddleware::can:*` / `module:*` abgesichert; `ReportController::export()` trennt `AUDIT_COMPLIANCE` (`audit.view`) und `CSAT_FEEDBACK` (`csat.view`) serverseitig.
- [x] **Vertrauliche Service-Center & 4AP:** `VulnerabilityAccessService` isoliert vertrauliche Center weiterhin strikt fail-closed; `roles.php` sperrt auch den Begünstigten (`targetUserId`); `role_dual_control.php` sperrt unveränderliche 4AP-Slugs; `licenses/show.php` rendert Benutzer-E-Mails nur noch bei `license.assign`.
- [x] **Revisor Read-Only (Defense-in-Depth):** `Session::isReadOnlyRevisor()` und `is_revisor()` prüfen `role_slug` und `base_role` deckungsgleich zu `RevisorReadOnlyMiddleware`.
- [x] **GUI-, CSP- & XSS-Sicherheit:** Konsequentes `e()` / `_e()` / `safe_href()`, keine `<script>`/`<style>`/`on*=`/neuen Inline-Styles in Views, 100 % DE/EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Dateien.
- [x] Multi-DBMS-Migration `086` synchron in MySQL, PostgreSQL und MS SQL Server.
- [x] Neue Regressionstests (`tests/Unit/RoleAdaptiveDashboardAndUxParityTest.php`) decken alle Phase-0-/Phase-1-Fixes, `asset_manager`, Approval-Hub und Rollen-Dashboard ab.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
