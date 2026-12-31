# [F-127] Service-Center-Support-Level, CI-1st/2nd-Level-Routing & Geführte Störungserfassung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Desk, Service Configuration Management (CMDB), Enterprise Service Management (ESM)
* **Verwandte Features:** F-001, F-002, F-004, F-012, F-044, F-109, F-115, F-118, F-126

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im operativen Störungsmanagement stehen sich zwei berechtigte Anforderungen gegenüber:
1. **Sicht des Melders:** Eine Störung soll ohne ITIL-Fachjargon (Service-Center-Organigramm, technische Kategorien, subjektive Prioritäts-Rätsel) schnell, geführt und verständlich gemeldet werden können.
2. **Sicht der Support-Agents:** Störungen sollen von Beginn an beim fachlich zuständigen Service-Center landen und eine belastbare Informationslage mitbringen (betroffenes Gerät/System, Arbeitsplatz-Standort aus `F-126`, objektive Auswirkungs- und Dringlichkeitseinschätzung), sodass Agents ohne unnötige Rückfragen und Fehlleitungen sofort in die Bearbeitung starten können.

Mit `F-126` wurden die strukturellen Grundlagen geschaffen (hierarchische Standorte, Benutzer-Standorte und persönliche CI-Zuordnungen). `F-127` baut direkt darauf auf und führt drei nahtlos ineinandergreifende Bausteine ein:
1. **Support-Level am Service-Center (`1st-Level` / `2nd-Level`):** Service-Center lassen sich direkt in der Service-Center-Verwaltung als 1st-Level (Erstkontakt) oder 2nd-Level (Fachgruppe) klassifizieren. Endanwender erhalten bei manueller Auswahl ausschließlich aktive 1st-Level-Service-Center.
2. **CI-basiertes 1st-/2nd-Level-Routing (mit Typ-Vorlagen-Vererbung):** An jedem Configuration Item (und als vererbbarer Standard an CMDB-Typ-Vorlagen) können ein zuständiges **1st-Level-** und ein **2nd-Level-Service-Center** gepflegt werden. Bei der Störungserfassung gilt die verbindliche Vorrangregel:
   * **CI gewinnt vor Vorlage.**
   * Am CI gilt: **erst immer 1st-Level**; ist am CI **nur 2nd-Level gepflegt und 1st-Level leer**, geht die Störung direkt an das **2nd-Level**.
   * Hat das CI kein Service-Center (weder direkt noch über seine Typ-Vorlage), greift das **Service-Center der gewählten Vorlage** (Vorlagen bleiben auch ohne Service-Center konfigurierbar).
   * Haben weder CI noch Vorlage ein Service-Center (und existiert kein Standard-Service-Center am gewählten Einstiegsbereich), ist die manuelle **Service-Center-Auswahl ab 2 wählbaren Centern ein bewusstes Pflichtfeld** ohne Vorbelegung (für Melder nur 1st-Level-Service-Center, für Staff alle aktiven Center; bei genau 1 wählbarem Center erfolgt automatische Vorbelegung; nicht-interaktive Kanäle wie E-Mail-Ingest behalten den Fallback).
3. **Geführte 3-stufige Störungserfassung ohne Kategorien-Zwang (Option A) & mit objektiven Fragen:**
   * **Stufe 1 – Einstiegsbereich:** Schlanke, ausschließlich durch Administratoren pflegbare Einstiegsbereiche (Standard: *Hardware & Arbeitsplatz*, *Software & Anwendungen*, *Sonstiges*; erweiterbar z. B. um *Facilitymanagement*, begrenzt gegen Wildwuchs auf max. 8 aktive Bereiche).
   * **Stufe 2 – Vorlage, betroffenes Gerät / Anwendung (CI) & ggf. Service-Center:** Gefilterte Störungsvorlagen (inkl. sauberem Entfernen unveränderter Vorbelegungen beim Zurückstellen auf *„Keine Vorlage“*, während eigene Eingaben des Melders in Betreff/Beschreibung erhalten bleiben), datensparsame CI-Auswahl (*Meine zugewiesenen Geräte* → *An meinem Standort* → *Freigegebene Anwendungen & Dienste* – ohne Exponierung interner Infrastruktur an Endanwender) sowie transparente Anzeige der automatisch ermittelten Zuständigkeit (bzw. unvorbelegte, verpflichtende manuelle Service-Center-Auswahl ab 2 wählbaren Centern, falls weder CI, Vorlage noch Bereichs-Standard ein Service-Center vorgeben).
   * **Stufe 3 – Beschreibung & objektive Einschätzung:** Betreff (mit Live-Deflection), Beschreibung (mit `Strg+V`-Screenshot-Paste) sowie **zwei objektive Fragen** (*Wer ist betroffen?* → `Impact` und *Kannst du weiterarbeiten?* → `Urgency`), die einheitlich für alle Rollen auf den niedrigsten Stufen (`Impact::LOW` × `Urgency::LOW` → `P4`) zum bewussten Hochstufen vorbelegt sind und aus denen die bestehende ITIL-Prioritätsmatrix transparent die Priorität berechnet. Kategorien entfallen vollständig aus dem Störungsformular (**Option A**), bleiben aber für Service Requests, Bestands-Tickets, Agent-Reklassifizierung (`F-118`) und Berichte abwärtskompatibel erhalten.

### User Stories
* **Als Melder** möchte ich über klare Einstiegsbereiche (z. B. *Hardware*, *Software*, *Sonstiges*) direkt meine eigenen Geräte, freigegebene Anwendungen oder passende Vorlagen wählen und zwei leicht verständliche objektive Fragen beantworten, ohne Kategorien oder interne Zuständigkeiten kennen zu müssen.
* **Als Support-Agent** möchte ich, dass Störungen anhand des betroffenen CIs zuverlässig zuerst im zuständigen 1st-Level (oder bei fehlendem 1st-Level direkt im 2nd-Level) ankommen und ich im Ticket sofort das verknüpfte CI inkl. zuständigem 2nd-Level-Service-Center und Melder-Standort sehe.
* **Als Administrator** möchte ich Service-Center als 1st- oder 2nd-Level kennzeichnen, an CIs und CMDB-Typ-Vorlagen 1st-/2nd-Level-Service-Center sowie Melder-Sichtbarkeit hinterlegen und die Stufe-1-Einstiegsbereiche zentral und schlank verwalten können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs benötigt; die neuen Funktionen nutzen bestehende, gehärtete Berechtigungen:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Pflege der Störungs-Einstiegsbereiche (`/admin/incident-intake-areas`), Support-Level an Service-Centern (`/admin/service-centers`), CI- & Typ-Vorlagen-Routing (`/admin/cmdb/templates`, `/cmdb`), Zuordnung von Einstiegsbereichen an Störungsvorlagen (`/admin/templates`) | `system.settings`, `service_center.manage`, `cmdb.manage`, `template.manage` |
| **Teamlead** | Pflege eigener Störungsvorlagen (inkl. Einstiegsbereich) sowie CI-Routing bei CMDB-Rechten; Einsicht in 2nd-Level-Hinweis im Ticket | `template.manage`, `cmdb.manage`, `ticket.work` |
| **Agent** | Nutzung der Störungserfassung (inkl. voller CMDB- & Service-Center-Auswahl); Anzeige von verknüpftem CI inkl. 2nd-Level-Zuständigkeit im Ticket-Detail | `ticket.create`, `ticket.work`, `cmdb.view` |
| **Asset Manager** | Pflege von 1st-/2nd-Level-Service-Centern und Melder-Sichtbarkeit an CIs & CMDB-Typ-Vorlagen | `cmdb.manage` |
| **Requester** | Geführte 3-stufige Störungserfassung mit datensparsamer CI-Auswahl (eigene Geräte, Standort-Geräte, freigegebene Systeme), nur 1st-Level-Service-Center bei manueller Wahl, objektive Fragen, keine Kategorie-Abfrage | `ticket.create` |
| **Revisor** | Strikt schreibgeschützter Lesezugriff auf Einstiegsbereiche, Service-Center-Level, CMDB-Routing und Audit-Log | `system.settings` / `service_center.manage` / `audit.view` (Read-Only) |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `107_add_guided_incident_intake_and_ci_routing.sql` (synchron in `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/` sowie `DatabaseMigrationService::TRANSFER_ORDER` und `DatabaseSeeder.php`):

1. **Erweiterung `service_centers`:**
   * `support_level VARCHAR(20) NOT NULL DEFAULT 'first_level'` (`first_level` | `second_level`), Index `idx_sc_support_level`.
2. **Neue Tabelle `incident_intake_areas`:**
   * `id`, `slug` (UNIQUE), `name`, `description`, `icon`, `ci_types_json` (optionales JSON-Array zugeordneter CI-Typ-Schlüssel), `default_service_center_id` (FK `service_centers.id`), `sort_order`, `is_active`, `created_at`, `updated_at`.
   * Idempotente Standard-Seeds: `hardware` (*Hardware & Arbeitsplatz*), `software` (*Software & Anwendungen*), `other` (*Sonstiges*).
3. **Erweiterung `service_catalog_items`:**
   * `intake_area_id INT UNSIGNED NULL` (FK `incident_intake_areas.id`, MySQL/PG `ON DELETE SET NULL`, MSSQL `ON DELETE NO ACTION`).
4. **Erweiterung `cmdb_type_templates`:**
   * `default_first_level_service_center_id INT UNSIGNED NULL` (FK `service_centers.id`)
   * `default_second_level_service_center_id INT UNSIGNED NULL` (FK `service_centers.id`)
   * `incident_intake_visible TINYINT(1) NOT NULL DEFAULT 0` (PG `SMALLINT`, MSSQL `BIT`/TINYINT-kompatibel `SMALLINT`; Seed-Update `= 1` für `software`, `cloud_service`).
5. **Erweiterung `configuration_items`:**
   * `first_level_service_center_id INT UNSIGNED NULL` (FK `service_centers.id`)
   * `second_level_service_center_id INT UNSIGNED NULL` (FK `service_centers.id`)
   * `incident_selectable TINYINT(1) NULL DEFAULT NULL` (`NULL` = Typ-Vorlage erben, `1` = für Melder auswählbar, `0` = ausgeblendet).
6. **Erweiterung `tickets`:**
   * `intake_area_id INT UNSIGNED NULL` (FK `incident_intake_areas.id`).
   * **Migration `108_add_ticket_intake_snapshot.sql`:** `intake_snapshot_json TEXT NULL` (`NVARCHAR(MAX)` unter MS SQL Server) für den unveränderlichen Erfassungs-Snapshot bei Portal-Störungen (`TicketIntakeSnapshotDto`: ursprüngliche Antworten auf beide objektiven Fragen, Einstiegsbereich, Störungsvorlage, gewähltes CI inkl. Nummer/Name/Standort sowie Melder-Standort zum Meldezeitpunkt; DSGVO-Standortbereinigung in `ReportingRepository::anonymizeUser()`).
7. **ETL-Reihenfolge (`DatabaseMigrationService::TRANSFER_ORDER`):**
   * `incident_intake_areas` nach `service_centers` und vor `service_catalog_items` & `tickets`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`, typisierte `readonly class` DTOs, Backed Enums, reine Models ohne SQL):

* **Backed Enum (`App\Enums\*`):**
  * `App\Enums\ServiceCenterSupportLevel`: `FIRST_LEVEL = 'first_level'`, `SECOND_LEVEL = 'second_level'` mit `label()`, `shortLabel()`, `badgeClass()`, `isFirstLevel()`, `isSecondLevel()`.
* **Models (`App\Models\*`):**
  * `App\Models\IncidentIntakeArea` (`id`, `slug`, `name`, `description`, `icon`, `ciTypes`, `defaultServiceCenterId`, `defaultServiceCenterName`, `sortOrder`, `isActive`, `templateCount`, `createdAt`, `updatedAt`).
  * Erweiterung `App\Models\ServiceCenter` um `ServiceCenterSupportLevel $supportLevel = ServiceCenterSupportLevel::FIRST_LEVEL`.
  * Erweiterung `App\Models\ConfigurationItem` um `?int $firstLevelServiceCenterId`, `?string $firstLevelServiceCenterName`, `?int $secondLevelServiceCenterId`, `?string $secondLevelServiceCenterName`, `?bool $incidentSelectable`.
  * Erweiterung `App\Models\CmdbTypeTemplate` um `?int $defaultFirstLevelServiceCenterId`, `?int $defaultSecondLevelServiceCenterId`, `bool $incidentIntakeVisible`.
  * Erweiterung `App\Models\ServiceCatalogItem` um `?int $intakeAreaId`, `?string $intakeAreaName`.
  * Erweiterung `App\Models\Ticket` um `?int $intakeAreaId`, `?string $intakeAreaName`.
* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `SaveIncidentIntakeAreaDto`, `ResolvedIncidentRoutingDto` (`serviceCenterId`, `routingSource`, `ciId`, `catalogItemId`, `intakeAreaId`, `secondLevelServiceCenterId`).
  * Rückwärtskompatible optionale Erweiterungen an `SaveServiceCenterDto`, `CreateConfigurationItemDto`, `UpdateConfigurationItemDto`, `SaveCmdbTypeTemplateDto`, `SaveTicketTemplateDto`, `CreateIncidentDto` (`?int $ciId`, `?int $catalogItemId`, `?int $intakeAreaId`).
* **Repositories (`App\Repositories\*`):**
  * `IncidentIntakeAreaRepository` (CRUD, aktive Bereiche, Vorlagen-Zählung, Slug-Eindeutigkeit).
  * Erweiterungen an `ServiceCenterRepository`, `CmdbRepository`, `CmdbTypeTemplateRepository`, `ServiceCatalogRepository`, `TicketRepository` (alle mit fail-tolerantem Fallback für Minimal-Testschemata).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service `App\Services\IncidentIntakeAreaService`:**
  * Admin-CRUD für Einstiegsbereiche inkl. Slug-/Icon-Allowlist-Prüfung, Durchsetzung des Wildwuchs-Limits (**max. 8 aktive Einstiegsbereiche**), Löschschutz bei verknüpften Vorlagen und atomarer Audit-Protokollierung (`entity_type = 'incident_intake_area'`).
* **Neuer Service `App\Services\IncidentIntakeService`:**
  * Bündelt die serverseitige Aufbereitung der Störungserfassung:
    * Datensparsame Ermittlung der für den jeweiligen Benutzer zulässigen CIs (gruppiert in *Meine Geräte* → *An meinem Standort* → *Gemeinsame Systeme/Anwendungen*; für Staff alle aktiven CIs) samt **effektivem Routing** (CI-direkt mit Vererbung aus `CmdbTypeTemplate`, Prüfung auf aktive Service-Center).
    * Verbindliche **Service-Center-Routing-Auflösung (`resolveRouting`)** nach exakt definierter Vorrangregel:
      1. Gewähltes CI → effektives aktives **1st-Level-Service-Center** (`ci_first_level`)
      2. Gewähltes CI (1st-Level leer) → effektives aktives **2nd-Level-Service-Center** (`ci_second_level`)
      3. Gewählte Störungsvorlage → aktives `default_service_center_id` (`template`)
      4. Explizite Auswahl des Erstellers (für Melder fail-closed auf aktive **1st-Level-Service-Center** begrenzt; `manual`)
      5. Optionale Bereichs-Vorgabe (`intake_area_default`, No-JS-kompatibel)
      6. Im Portal-Pflichtmodus (`CreateIncidentDto::$requireExplicitServiceCenter = true` ab 2 für den Nutzer wählbaren Service-Centern): `ValidationException` ohne stillen Fallback (bei genau 1 wählbarem Center automatische Zuordnung); für nicht-interaktive Kanäle (E-Mail-Ingest, Mail-Monitor, Schwachstellen-Bridge) greifen weiterhin bestehende Routing-Regeln (`routing_rule`) und das erste aktive 1st-Level-Service-Center (`fallback`).
* **Erweiterungen an bestehenden Services:**
  * `TicketService::createIncident()`:
    * Entfernt die Kategorie-Pflichtprüfung bei Incidents (**Option A**; übernimmt optional Vorlagen-Kategorie oder `''`).
    * Nutzt `IncidentIntakeService::resolveRouting()` vor dem Insert, validiert gewählte Vorlage/CI/Bereich fail-closed, persistiert `catalog_item_id`, `intake_area_id`, verknüpft das CI atomar in `ticket_asset_links` und protokolliert `ci_id`, `catalog_item_id`, `intake_area_id` & `routing_source` im Audit-Log (`incident_created`).
  * `ServiceCenterService`: Validiert und protokolliert `support_level` beim Anlegen/Bearbeiten.
  * `CmdbService`: Speichert/validiert 1st-/2nd-Level-Service-Center & `incident_selectable` am CI sowie Defaults & `incident_intake_visible` an `CmdbTypeTemplate`.
  * `TemplateManagementService`: Erlaubt Incident-Vorlagen ohne Service-Center und ohne Kategorie-Zwang, validiert `intake_area_id`.

---

## 6. Controller, Views, Navigation & Frontend

* **Admin-Controller `App\Controllers\Admin\IncidentIntakeAreaController` & View `views/admin/incident_intake_areas/index.php`:**
  * `GET /admin/incident-intake-areas`, `POST /admin/incident-intake-areas`, `POST /admin/incident-intake-areas/{id}`, `POST /admin/incident-intake-areas/{id}/toggle`, `POST /admin/incident-intake-areas/{id}/delete` (`can:system.settings`, Read-Only-Schutz für Revisor).
  * Neuer Menüpunkt unter *Service & Routing* in `NavigationService` (nur bei aktivem Ticketing & `system.settings`).
* **Erweiterte Admin- & CMDB-Controller/Views:**
  * `Admin\ServiceCenterController` & `views/admin/service_centers/index.php` + `admin_service_routing.js`: Support-Level-Spalte/-Badge & Auswahl im Service-Center-Modal.
  * `Admin\CmdbTemplateController` & `views/admin/cmdb_templates/form.php`: Standard-1st-/2nd-Level-Service-Center & Checkbox *„In Störungserfassung für Melder auswählbar“*.
  * `Admin\TemplateController` & `views/admin/templates/form.php` + `admin_templates.js`: Einstiegsbereich-Auswahl für Incident-Vorlagen, Kategorie bei Incident-Vorlagen optional, Service-Center optional.
  * `CmdbController` & `views/cmdb/{index,edit,show}.php`: Pflege & Anzeige von 1st-/2nd-Level-Service-Center (inkl. geerbtem Typ-Standard) und Melder-Sichtbarkeit am CI.
* **Geführte 3-stufige Störungserfassung (`TicketController`, `views/tickets/create_incident.php`, `views/tickets/show.php`, `tickets.js`, `components.css`):**
  * 2-Spalten-Layout (`F-115`) bleibt erhalten; linke Hauptspalte strukturiert klar in **Stufe 1 (Bereich)**, **Stufe 2 (Vorlage, CI & ggf. 1st-Level-Service-Center)** und **Stufe 3 (Beschreibung & 2 objektive Einschätzungsfragen)**.
  * Kein Kategorie-Feld mehr auf `/tickets/create-incident`.
  * Live-Zuständigkeitsvorschau (zeigt transparent an, ob CI 1st-Level, CI 2nd-Level, Vorlage oder manuelle 1st-Level-Auswahl greift) sowie Live-Prioritätsberechnung aus den objektiven Fragen.
  * In `views/tickets/show.php`: Zeigt bei leerer Kategorie sauber `–`, stellt bei Portal-Störungen direkt unterhalb der Beschreibung den unveränderlichen Block **„Angaben bei Erfassung“** (`#ticket-intake-snapshot`, inkl. lokalisierter Antworten auf beide objektiven Fragen, Bereich, Vorlage, rollensicher verlinktem CI und Melder-Standort, ohne leere Felder) dar und blendet an verknüpften CIs das konfigurierte **2nd-Level-Service-Center** als Weiterleitungshinweis für Agents ein.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** `/admin/incident-intake-areas*` strikt geschützt über `AuthMiddleware::can:system.settings` & `RevisorReadOnlyMiddleware`; manuelle Service-Center-Auswahl von Meldern wird serverseitig fail-closed auf aktive 1st-Level-Service-Center begrenzt.
- [x] **Datensparsamkeit & CMDB-Isolation für Melder:** Endanwender ohne `cmdb.view` erhalten niemals die Gesamt-CMDB, IP-Adressen, Seriennummern oder Owner-Daten, sondern ausschließlich eigene Geräte (`assigned_user_id`/`owner_id`), nicht anderweitig zugewiesene Standort-Geräte und explizit freigegebene Systeme (`incident_intake_visible` / `incident_selectable`). Serverseitige Zulässigkeitsprüfung bei `storeIncident()` verhindert IDOR auf beliebige `ci_id`-Werte.
- [x] **Vertrauliche Service-Center:** Vertrauliche Service-Center-Grenzen für Co-Requester und Ticket-Sichtbarkeit greifen nahtlos anhand des final aufgelösten Service-Centers.
- [x] **XSS, CSRF & GUI-Konformität:** Striktes `e()` / `safe_href()`, CSRF-Tokens auf allen POST-Routen, Null Inline-Skripte/-Styles, 100 % Design-Tokens und DE↔EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Migration 107 liegt synchron für MySQL, `mysql/`, `pgsql/` und `sqlsrv/` (ohne Multiple-Cascade-Paths) vor und ist in `TRANSFER_ORDER` sowie `DatabaseSeeder` registriert.
- [x] Service-Center-Support-Level (`first_level`/`second_level`) ist konfigurierbar; Melder sehen manuell nur aktive 1st-Level-Service-Center.
- [x] Routing-Vorrangregel (`CI 1st → CI 2nd (wenn 1st leer) → Typ-Vorlagen-Vererbung → Vorlage → Manuell 1st-Level → Fallback`) inkl. „CI gewinnt vor Vorlage“ ist vollständig unit-getestet.
- [x] Einstiegsbereiche sind Admin-only konfigurierbar inkl. Max-8-Limit, Löschschutz und Audit-Log.
- [x] Störungserfassung arbeitet 3-stufig ohne Kategorie-Zwang (Option A), mit datensparsamer CI-Auswahl (IDOR-geschützt) und zwei objektiven Fragen (`Impact` × `Urgency`).
- [x] `php bin/generate_folder_tree.php`, `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) bestehen ohne Fehler.
