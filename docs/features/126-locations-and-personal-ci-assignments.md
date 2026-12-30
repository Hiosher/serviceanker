# [F-126] Hierarchische Standorte (Standort → Gebäude → Etage → Raum), Benutzer-Standort & persönliche CI-Zuordnung mit Ausgabehistorie

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM), Service Desk, Workforce & Talent Management
* **Verwandte Features:** [`F-010`](010-asset-tracking-and-cmdb-discovery.md), [`F-043`](043-service-configuration-management-sacm.md), [`F-074`](074-internationalization-and-multilingual-support.md), [`F-092`](092-role-adaptive-dashboard-approval-hub-and-ux-parity.md), [`F-093`](093-itsm-core-ux-accessibility-and-css-remediation.md), [`F-099`](099-admin-navigation-and-settings-restructuring.md), [`F-101`](101-unified-table-pagination.md), [`F-102`](102-adaptive-viewport-table-pagination.md), [`F-103`](103-irm-positions-mover-and-leaver-workflows.md), [`F-109`](109-custom-cmdb-device-types.md), [`F-113`](113-configurable-cmdb-health-policies.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der bisherigen CMDB von ServiceAnker bestehen zwei strukturelle Lücken für den praktischen ITAM-, Service-Desk- und Facility-Betrieb:

1. **Unstrukturierter Standort:** `configuration_items.location` ist derzeit ein reines Freitextfeld. Einheitliche Filter nach Standort, Gebäude, Etage oder Raum sind nicht zuverlässig möglich, und es fehlt eine gemeinsame Standort-Struktur, die sowohl für Geräte/Räume als auch für die Arbeitsplätze der Benutzer genutzt werden kann.
2. **Fehlende persönliche Geräte-Zuordnung & Ausgabehistorie:** Organisatorische Governance-Rollen (*Fachverantwortlicher*, *Technischer Verantwortlicher*, *Berechtigungsmanager*) sind sauber über Stellen (`org_positions`) abgebildet, eine explizite **persönliche Zuordnung von Arbeitsplatz-Assets an Mitarbeiter** (z. B. Notebook, Smartphone, Monitor) inklusive nachvollziehbarer **Ausgabe- und Rückgabehistorie direkt am CI** fehlt jedoch bisher. Agents und Asset-Manager müssen heute mühsam im Audit-Log recherchieren, statt direkt am CI zu sehen, wem das Gerät aktuell zugewiesen ist und wer es zuvor genutzt hat.

**F-126** schafft dieses modulübergreifende Fundament mit unmittelbarem Mehrwert für CMDB, ITAM, Facility Management, Service Desk und Offboarding – und bildet zugleich die saubere Datenbasis für die nachfolgende geführte Störungserfassung mit CI-Auswahl und 1st-/2nd-Level-Routing (*„Deine Geräte“* und standortnahe geteilte Geräte). Begleitend wird die zunehmend gewachsene CI-Detailansicht (`/cmdb/{id}`) ergonomisch und performant gestrafft: Alle verknüpften Detail-Karten starten initial eingeklappt mit kompakten Zähler-/Status-Badges, und potentiell stark wachsende Verknüpfungstabellen werden initial auf die **10 aktuellsten Datensätze** (mit Gesamtanzahl und Nachlade-/„Alle anzeigen“-Option) begrenzt.

### User Stories
* **Als Mitarbeiter im Facility Management (oder Asset-Manager / Admin)** möchte ich Standorte, Gebäude, Etagen und Räume über einen eigenen Menüpunkt und eine eigene Berechtigung strukturiert pflegen können, ohne dafür volle Systemadministrations- oder CMDB-Rechte zu benötigen.
* **Als CMDB-/Asset-Manager** möchte ich CIs auf jeder passenden Ebene (*Standort*, *Gebäude*, *Etage* oder *Raum*) verknüpfen und im Inventar hierarchisch filtern können (z. B. zeigt der Filter *„Gebäude B“* auch alle Geräte in dessen Etagen und Räumen), damit der Standort aller Assets einheitlich und fehlerfrei gepflegt ist.
* **Als CMDB-/Asset-Manager** möchte ich Arbeitsplatz-CIs persönlich einem aktiven Benutzer zuweisen, umzuweisen oder zurücknehmen können – jeweils mit optionaler Übergabe-/Rückgabenotiz – und am CI eine lückenlose Ausgabehistorie einsehen.
* **Als Service-Desk-Agent** möchte ich direkt am CI die aktuelle persönliche Zuweisung samt Ausgabehistorie sowie am Ticket den Arbeitsplatz-Standort des Melders sehen, damit ich Vor-Ort-Einsätze und Hardware-Fälle ohne Rückfragen bearbeiten kann.
* **Als Mitarbeiter (Endanwender)** möchte ich meinen eigenen Standort/Raum im Benutzerprofil freiwillig selbst pflegen können – mit klarem Hinweis, wofür diese Angabe genutzt wird – und dort auf einen Blick sehen, welche Geräte mir aktuell persönlich zugewiesen sind (inkl. Schnelllink zur Störungsmeldung).
* **Als Personal-/IRM-Bearbeiter** möchte ich beim Mitarbeiteraustritt (Leaver) sofort sehen, welche persönlichen Geräte der betroffenen Person noch zugewiesen sind, damit keine Hardware vergessen wird.
* **Als Revisor** möchte ich Standorte, persönliche Zuweisungen, Ausgabehistorien und den Audit-Trail vollständig lesend prüfen können.
* **Als Agent oder Asset-Manager** möchte ich in der CI-Detailansicht (`/cmdb/{id}`) nicht von vielen aufgeklappten Verknüpfungs-Karten erschlagen werden, sondern direkt die Stammdaten sehen, über Badges erkennen, wo verknüpfte Einträge vorliegen, und bei stark wachsenden Tabellen (z. B. Tickets, Changes, Ausgabehistorie) initial nur die 10 aktuellsten Einträge laden.

---

## 2. Rollen & Berechtigungen (RBAC)

Für die Standortverwaltung werden zwei neue, **modulunabhängige** Berechtigungen eingeführt, damit auch Fachbereiche wie das **Facility Management** per benutzerdefinierter Rolle eigenständig Standorte pflegen können, ohne `system.settings` oder `cmdb.manage` zu erhalten:

| Rolle | Berechtigung / Sichtbarkeit | Neue / Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Standorte, Benutzer-Standorte sowie persönliche CI-Zuordnungen & Ausgabehistorie | `location.view`, `location.manage`, `cmdb.view`, `cmdb.manage`, `user.manage` |
| **Asset-Manager (`asset_manager`)** | Vollzugriff auf Standorte & Räume sowie persönliche CI-Zuordnungen & Ausgabehistorie | `location.view`, `location.manage`, `cmdb.view`, `cmdb.manage` |
| **Teamlead** | Lesezugriff auf Standorte & Räume; Einsicht in Zuweisungen & Ausgabehistorie am CI; Pflege je nach CMDB-Recht | `location.view`, `cmdb.view` |
| **Agent** | Lesezugriff auf Standorte & Räume; Einsicht in aktuelle Zuweisung, Ausgabehistorie am CI und Melder-Standort im Ticket | `location.view`, `cmdb.view` |
| **Custom-Rolle (z. B. Facility Management)** | Kann gezielt mit `location.view` + `location.manage` ausgestattet werden und sieht dann den eigenen Menüpunkt **„Standorte & Räume“** ohne Zugriff auf System- oder Benutzeradministration | `location.view`, `location.manage` |
| **Requester / Approver** | Selbstpflege des eigenen Arbeitsplatz-Standorts unter `/profile` (freiwillig, mit Zweckhinweis) sowie datensparsame Leseansicht der eigenen persönlich zugewiesenen Geräte im Profil | *(authentifizierter Benutzer, kein `is_revisor()`)* |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()`): Lesezugriff auf Standorte, CI-Zuordnungen, Ausgabehistorien und Audit-Trail; Selbstpflege unter `/profile` gesperrt | `location.view`, `cmdb.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue portierbare Multi-DBMS-Migration `106_add_locations_and_personal_ci_assignments.sql` synchron in `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/` (strikte Einhaltung der Multi-DBMS-Portabilität ohne Multiple-Cascade-Paths / Msg 1785 auf MS SQL Server):

### 3.1 Neue Tabelle `locations`
```sql
CREATE TABLE locations (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id   BIGINT UNSIGNED NULL,
    type        VARCHAR(20) NOT NULL, -- 'site' | 'building' | 'floor' | 'room'
    name        VARCHAR(150) NOT NULL,
    code        VARCHAR(50) NULL,
    description VARCHAR(500) NULL,
    sort_order  INT NOT NULL DEFAULT 100,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id)
        REFERENCES locations(id) ON DELETE RESTRICT,
    INDEX idx_locations_parent (parent_id),
    INDEX idx_locations_type_active (type, is_active),
    INDEX idx_locations_sort (parent_id, sort_order, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
*Hinweis für MS SQL Server:* Self-FK `fk_locations_parent` mit `ON DELETE NO ACTION ON UPDATE NO ACTION`; `is_active` als `BIT NOT NULL DEFAULT 1`; `DATETIME2`.

### 3.2 Erweiterung `configuration_items`
* `location_id BIGINT UNSIGNED NULL` (`FK → locations(id)` mit `ON DELETE SET NULL` auf MySQL/PostgreSQL, `ON DELETE NO ACTION ON UPDATE NO ACTION` auf MS SQL Server, Index `idx_ci_location_id`).
* `assigned_user_id BIGINT UNSIGNED NULL` (`FK → users(id)` mit `ON DELETE SET NULL` auf MySQL/PostgreSQL, `ON DELETE NO ACTION ON UPDATE NO ACTION` auf MS SQL Server, Index `idx_ci_assigned_user_id`).
* **Abwärtskompatibilität zu `configuration_items.location`:** Das bestehende Freitextfeld `location` bleibt erhalten und wird bei gesetzter `location_id` automatisch mit dem voll aufgelösten Anzeigepfad (z. B. *„Hauptsitz › Gebäude B › 2. OG › Raum 214“*) synchronisiert. Bestands-CIs ohne `location_id` behalten ihren bisherigen Freitextwert verlustfrei; Discovery-API, Baselines, Drifts, Topologie, QR-Etiketten und `allowed_locations`-Scopes (`F-119`) funktionieren dadurch bruchfrei weiter.
* **Trennung zu `owner_id`:** Die bestehende Spalte `owner_id` bleibt unverändert; die persönliche Geräteausgabe läuft sauber und eindeutig über `assigned_user_id` getrennt von den organisatorischen Stellen (`business_owner_position_id`, `technical_owner_position_id`, `access_manager_position_id`).

### 3.3 Erweiterung `users`
* `location_id BIGINT UNSIGNED NULL` (`FK → locations(id)` mit `ON DELETE SET NULL` / MS SQL `NO ACTION`, Index `idx_users_location_id`).

### 3.4 Neue Tabelle `ci_user_assignments` (Ausgabehistorie)
```sql
CREATE TABLE ci_user_assignments (
    id                         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ci_id                      BIGINT UNSIGNED NOT NULL,
    user_id                    BIGINT UNSIGNED NULL,
    user_display_name_snapshot VARCHAR(200) NOT NULL,
    assigned_at                DATETIME NOT NULL,
    unassigned_at              DATETIME NULL,
    assigned_by_user_id        BIGINT UNSIGNED NULL,
    unassigned_by_user_id      BIGINT UNSIGNED NULL,
    assign_note                VARCHAR(500) NULL,
    return_note                VARCHAR(500) NULL,
    created_at                 DATETIME NOT NULL,
    updated_at                 DATETIME NOT NULL,
    CONSTRAINT fk_ci_assign_ci FOREIGN KEY (ci_id)
        REFERENCES configuration_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_ci_assign_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ci_assign_assigned_by FOREIGN KEY (assigned_by_user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ci_assign_unassigned_by FOREIGN KEY (unassigned_by_user_id)
        REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ci_assign_ci_active (ci_id, unassigned_at),
    INDEX idx_ci_assign_user_active (user_id, unassigned_at),
    INDEX idx_ci_assign_assigned_at (ci_id, assigned_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
*Hinweis für MS SQL Server:* FKs auf `users(id)` mit `ON DELETE NO ACTION ON UPDATE NO ACTION` gegen Msg 1785; `fk_ci_assign_ci` mit `ON DELETE CASCADE`.

### 3.5 Erweiterung `cmdb_type_templates`
* `supports_personal_assignment TINYINT(1) NOT NULL DEFAULT 0` (Seed-Update: `1` für `workstation`, `0` für `server`, `network`, `software`, `cloud_service`, `database`; für benutzerdefinierte Gerätetypen `F-109` frei konfigurierbar).

### 3.6 Berechtigungs-Seed & `DatabaseMigrationService::TRANSFER_ORDER`
* Idempotenter Seed der Berechtigungen `location.view` und `location.manage` samt Standard-Rollenzuweisungen in Migration `106` sowie in `database/seeds/DatabaseSeeder.php`.
* Aktualisierung von `DatabaseMigrationService::TRANSFER_ORDER`:
  * `locations` **vor** `users` (und damit auch vor `configuration_items`).
  * `ci_user_assignments` **nach** `configuration_items` (und nach `users`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\LocationType`:
    * `SITE = 'site'` (*Standort / Campus*)
    * `BUILDING = 'building'` (*Gebäude*)
    * `FLOOR = 'floor'` (*Etage / Geschoss*)
    * `ROOM = 'room'` (*Raum*)
    * Methoden: `label()`, `iconKey()`, `badgeClass()`, `rank()` (`1..4`), `allowedParentTypes()` (strikte, praxisgerechte Hierarchie: `SITE` nur Root (`null`); `BUILDING` unter `SITE`; `FLOOR` unter `BUILDING`; `ROOM` unter `FLOOR` oder direkt unter `BUILDING` bzw. `SITE`, falls Standorte ohne Zwischenstufen gepflegt werden).
* **Models (`App\Models\*`):**
  * `App\Models\Location` (Stammdaten + berechneter `fullPath`, `depth`, optionale Nutzungszähler `childCount`, `ciCount`, `userCount`).
  * `App\Models\CiUserAssignment` (`id`, `ciId`, `userId`, `userDisplayName`, `assignedAt`, `unassignedAt`, `assignedByUserId`, `assignedByUserName`, `unassignedByUserId`, `unassignedByUserName`, `assignNote`, `returnNote`, `isActive()`).
  * Erweiterung `App\Models\ConfigurationItem` um `?int $locationId = null`, `?string $locationPath = null`, `?int $assignedUserId = null`, `?string $assignedUserName = null`, `?string $assignedUserEmail = null`.
  * Erweiterung `App\Models\User` um `?int $locationId = null`, `?string $locationPath = null`.
  * Erweiterung `App\Models\CmdbTypeTemplate` um `bool $supportsPersonalAssignment = false`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `CreateLocationDto`, `UpdateLocationDto`
  * `AssignCiUserDto`, `UnassignCiUserDto`
  * `UpdateUserLocationDto`
  * Erweiterungen an `CreateCiDto`, `UpdateCiDto`, `CreateUserDto`, `UpdateUserDto`, `CmdbFilterDto` (`?int $locationId`, `?int $assignedUserId`, `?string $assignmentFilter` für `all|assigned|unassigned`), `SaveCmdbTypeTemplateDto`.
* **Repositories (`App\Repositories\*`):**
  * `LocationRepository`: Multi-DBMS-portables CRUD, Laden der kompletten Liste für PHP-seitigen Baum- & Pfadaufbau (ohne dialektabhängige rekursive CTE-Sonderwege), Nutzungszählungen (`countChildren`, `countLinkedCis`, `countLinkedUsers`), Batch-Abfrage für Nachkommen-IDs.
  * `CiUserAssignmentRepository`: `findHistoryByCiId(int $ciId)`, `findActiveByCiId(int $ciId)`, `findActiveCisByUserId(int $userId)`, `insertAssignment(...)`, `closeActiveAssignment(...)`, `anonymizeUserSnapshots(int $userId, string $pseudonym)`.
  * Erweiterung `CmdbRepository`: Hydrierung von `location_id`, `assigned_user_id` (+ Benutzername/-E-Mail), hierarchischer Standort-Filter (`location_id IN (...)`), Filter nach `assigned_user_id` / Zuweisungsstatus, `updateLocationIdAndLabel()`, `updateAssignedUserId()`.
  * Erweiterung `UserRepository`: Hydrierung von `location_id` (+ Pfad), `updateLocationId(int $userId, ?int $locationId)`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neuer Service `App\Services\LocationService`:**
  * **Hierarchie- & Zyklusschutz:** Prüft bei Anlage und Verschiebung (`parent_id`), dass der Elternknoten existiert, aktiv ist, den gemäß `LocationType::allowedParentTypes()` erlaubten Typ hat und beim Bearbeiten weder der Knoten selbst noch ein eigener Nachkomme ist.
  * **Eindeutigkeit je Ebene:** Verhindert doppelte Namen (case-insensitive) unter demselben `parent_id` (portable Prüfung im Service inkl. Root-Ebene `parent_id IS NULL`).
  * **Automatische Pfad-Synchronisation:** Beim Umbenennen oder Umhängen eines Standorts werden innerhalb derselben Transaktion die Klartext-`location`-Pfade aller verknüpften CIs im gesamten Teilbaum aktualisiert.
  * **Lösch- & Deaktivierungsschutz:** Ein Standort kann nur gelöscht werden, wenn er keine Unterstandorte, keine verknüpften CIs und keine verknüpften Benutzer besitzt (sonst `ValidationException` mit Hinweis auf Deaktivierung). Deaktivierte Standorte stehen bei Neuauswahlen nicht mehr zur Verfügung, bestehende Verknüpfungen bleiben historisch lesbar erhalten.
  * **Audit-Trail:** Atomare Einträge (`entity_type = 'location'`) für `location_created`, `location_updated`, `location_toggled`, `location_deleted`.
* **Neuer Service `App\Services\CiAssignmentService` (bzw. Integration mit `CmdbService`):**
  * **Zuweisen / Umzuweisen (`assignCiToUser`):**
    * Prüft, dass das CI existiert und nicht `CiStatus::DECOMMISSIONED` ist sowie dass der Zielbenutzer existiert, aktiv und nicht anonymisiert ist.
    * Ist das CI bereits demselben Benutzer zugewiesen, erfolgt ein idempotenter Abbruch bzw. Hinweis ohne doppelten Historieneintrag.
    * In einer atomaren Transaktion: Schließen einer ggf. offenen Alt-Zuweisung in `ci_user_assignments` (`unassigned_at = nowUtc`, `unassigned_by_user_id = actor`, `return_note` = automatischer Umzuweisungshinweis), Einfügen des neuen offenen Eintrags (`assigned_at = nowUtc`, `assigned_by_user_id = actor`, `assign_note`), Update von `configuration_items.assigned_user_id` sowie Audit-Log (`ci_user_assigned` bzw. `ci_user_reassigned`).
    * Nach `commit()`: Neubewertung der CMDB-Health-Policies (`CiPolicyEvaluationService`).
  * **Rücknahme (`unassignCiUser`):**
    * Schließt die aktive Zuweisung atomar (`unassigned_at = nowUtc`, `unassigned_by_user_id`, `return_note`), setzt `configuration_items.assigned_user_id = NULL` und protokolliert `ci_user_unassigned`.
  * **Anlage & Bearbeitung in `CmdbService`:**
    * Wenn beim Anlegen oder Bearbeiten eines CIs `location_id` gesetzt wird, validiert `CmdbService` über `LocationService` (aktiver Standort bei Änderung) und synchronisiert `location` auf den formatierten Pfad.
    * Wenn beim Anlegen/Bearbeiten `assigned_user_id` gesetzt oder geändert wird, delegiert `CmdbService` innerhalb derselben Transaktion an die Historien-Fortschreibung in `ci_user_assignments`, sodass **kein** Weg an der Ausgabehistorie vorbeiführt.
* **Lebenszyklus- & Modul-Integrationen:**
  * **Ausmusterung (`AssetDisposalService::recordDisposal()` & `CmdbService::updateCi()` bei Wechsel auf `DECOMMISSIONED`):** Beendet eine noch offene persönliche Zuweisung atomar in derselben Transaktion mit Rückgabevermerk und setzt `assigned_user_id = NULL`.
  * **Benutzer-Selbstpflege & Benutzerverwaltung (`UserService`):**
    * `updateSelfLocation(UpdateUserLocationDto)` prüft aktiven Standort (oder `null` zum Entfernen), verweigert schreibgeschützte Revisoren, aktualisiert `users.location_id` und protokolliert `user_self_location_updated` atomar im Audit-Log.
    * `createUser()` / `updateUser()` unterstützen `location_id` inkl. Audit-Diff.
    * Bei Benutzer-Deaktivierung (`UserService::deactivateUser()`) und IRM-Leaver (`PositionController` / `IrmService::processUserDeparture()`) werden aktiv persönlich zugewiesene Geräte des Benutzers ermittelt und im UI als konkreter Rückgabe-Hinweis (mit Direktlinks auf die CIs und optionaler Sammel-Rücknahme) ausgewiesen.
  * **DSGVO-Pseudonymisierung (`GdprAnonymizerService::runCleanup()`):**
    * Leert `users.location_id` beim anonymisierten Konto, schließt etwaige noch offene CI-Zuweisungen (`assigned_user_id = NULL`) und pseudonymisiert `ci_user_assignments.user_display_name_snapshot` auf das Pseudonym (Erhalt der technischen Asset-Lebenslauf-Integrität ohne Klarnamen-Leck).
  * **CMDB Health Policies (`F-113`):**
    * `CiPolicyEvaluationService` berücksichtigt bei `inactive_owner` (oder einer optionalen Regel) auch persönlich zugewiesene, inzwischen deaktivierte Benutzer, sodass vergessene Rückgaben nach Offboarding sofort im Health-Cockpit auffallen.
  * **QR-Code-Incident-Vorbelegung (`TicketController::createIncident()`):**
    * Erlaubt die CI-Vorbelegung per `?ci_id=` / `?asset_tag=` für Endanwender nun sowohl bei `assigned_user_id === $currentUserId` als auch (abwärtskompatibel) bei `owner_id === $currentUserId`.

---

## 6. Controller, Views, Navigation & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md) (keine Inline-Skripte/-Styles, ES6-Module, einheitliches Modal-/Toast-System `F-111`, 100 % DE/EN-i18n `F-074`, `F-069`-Layoutstandard):

* **Eigenständiger Navigationspunkt (`NavigationService`):**
  * Neuer Menüpunkt **„Standorte & Räume“** (`/locations`, Icon `building`), gesteuert ausschließlich über `location.view` / `location.manage` – **unabhängig** von `SystemModule::CMDB` und `system.settings`.
  * Ermöglicht z. B. einer Facility-Management-Rolle einen fokussierten Zugriff auf die Standort- und Raumstruktur ohne Zugriff auf Benutzer-, Rollen- oder Systemeinstellungen.
  * Zusätzlich dezenter Direktlink *„Standorte verwalten“* aus dem CMDB-Inventar/Formular (bei `location.manage`).
* **Web-Controller `App\Controllers\LocationController` & Views `views/locations/index.php`:**
  * `GET /locations` (`can:location.view,location.manage`): Strukturierte hierarchische Standortansicht (Standort → Gebäude → Etage → Raum) mit Suche, **hierarchischem Standort- & Gebäude-Vorfilter (`site_id`, `building_id` inkl. Teilbaum-Auflösung & automatischer Gebäude-Eingrenzung je gewähltem Standort)**, Typ-/Status-Filter, **einheitlicher Viewport-Paginierung (`F-102`) und Tabellen-Vollbildmodus (`F-121`, `viewportKey: 'locations'`, inkl. AJAX-Blättern, aufklappbarer Filterleiste & Event-Delegation in `locations.js`)**, Einrückung/Pfad, kompakten Zählern (Unterelemente, CIs, Benutzer), Aktion *„Unterebene hinzufügen“* (vorausgewählter Elternknoten & passender Folgetyp), Bearbeiten-, Aktiv/Inaktiv- und Lösch-Aktion (mit Schutzhinweis bei aktiver Nutzung).
  * `POST /locations` (`can:location.manage`)
  * `POST /locations/{id}` (`can:location.manage`)
  * `POST /locations/{id}/toggle` (`can:location.manage`)
  * `POST /locations/{id}/delete` (`can:location.manage`)
* **Read-Only API für aktive Standorte (`App\Controllers\Api\LocationApiController`):**
  * `GET /api/locations/active`: Für alle authentifizierten Benutzer zugänglich (für Profil-Auswahl sowie spätere Self-Service-Formulare); liefert ausschließlich aktive Standorte mit datensparsamem Payload (`id`, `parent_id`, `type`, `name`, `code`, `full_path`) – ohne interne Zähler oder inaktive Einträge.
* **CMDB-Controller & Views (`CmdbController`, `views/cmdb/{index,show,edit}.php`, `views/admin/cmdb/templates/form.php`):**
  * `POST /cmdb/{id}/assign-user` (`can:cmdb.manage`, `module:cmdb`): Persönliche Zuweisung / Umzuweisung inkl. optionaler Übergabenotiz.
  * `POST /cmdb/{id}/unassign-user` (`can:cmdb.manage`, `module:cmdb`): Rücknahme inkl. optionaler Rückgabenotiz.
  * `views/cmdb/show.php`:
    * Anzeige des strukturierten Standortpfads (mit Link/Kontext).
    * **Einheitlich einklappbare Verknüpfungs-Karten (Ergonomie & Performance):** Oberhalb bleiben lediglich die Kernkarten (*Stammdaten*, *Status ändern* sowie ggf. *Entsorgungsnachweis*) direkt offen. Sämtliche darunterliegenden Verknüpfungs-Karten werden einheitlich als `<details class="card card-collapsible">` gerendert und starten beim Aufruf **eingeklappt**, zeigen aber im `<summary>`-Kopfbereich sofort kompakte Zähler- bzw. Status-Badges (z. B. aktueller Nutzer + Historien-Anzahl, Ticket-Gesamtzahl, Change-Gesamtzahl, offene Schwachstellen/SBOM-Anzahl, Compliance-Status):
      1. *Persönliche Zuordnung & Ausgabehistorie* (`#ci-personal-assignment`, neu)
      2. *Verknüpfte CIs & Abhängigkeiten* (`#ci-relationships`)
      3. *Verträge & Software-Lizenzen* (`#ci-contracts-licenses`)
      4. *Verknüpfte Tickets* (`#ci-recent-tickets`)
      5. *Verknüpfte Changes* (`#ci-linked-changes`)
      6. *Sicherheit, Schwachstellen & SBOM* (`#ci-security-sbom`)
      7. *IRM-Rezertifizierungs-Turnus* (`#ci-irm-cert-schedule`)
      8. *IRM-Provisionierungs-Konnektoren* (`#ci-irm-connectors`)
    * **Smart Auto-Open & Sammel-Umschalter:** Ein kompakter Button in der Seitenleiste/Toolbar erlaubt *„Alle Karten aufklappen / einklappen“*. Gezielte Deep-Links/Filterparameter (z. B. `?sbom_page=`, `?sbom_q=`, `?sbom_eco=`, `?sbom_doc=`, `?expand=<section>` oder URL-Anker `#ci-recent-tickets`) öffnen die jeweilige Karte automatisch.
    * **Initiale Begrenzung auf die 10 aktuellsten Datensätze (`LIMIT 10`):** Potentiell schnell wachsende Verknüpfungstabellen werden serverseitig initial einheitlich auf die **10 aktuellsten Einträge** begrenzt – jeweils begleitet von der echten Gesamtanzahl (`COUNT(*)`) im Karten-Badge und einer Nachlade-/„Alle anzeigen“-Option (bzw. Direktlink ins gefilterte Zielmodul):
      * *Ausgabehistorie (`ci_user_assignments`):* Aktuelle Zuweisung prominent oben, Historientabelle initial 10 neueste Einträge + *„Alle X Einträge anzeigen“* (`GET /api/cmdb/{id}/assignments` oder `?all_assignments=1&expand=ci-personal-assignment`).
      * *Verknüpfte Tickets (`#ci-recent-tickets`):* Vereinheitlichung von bisher 5 auf **10 aktuellste** Tickets + Gesamtanzahl (unter Wahrung von `allowedServiceCenterIds` / Melder-Sichtbarkeit) + *„Alle X Tickets anzeigen“* (`?all_tickets=1` oder Nachladen via geschützter CI-Teilansicht).
      * *Verknüpfte Changes (`#ci-linked-changes`):* Vereinheitlichung von bisher 15 auf **10 aktuellste** Changes + Gesamtanzahl (unter Wahrung der Change-Sichtbarkeit) + *„Alle X Changes anzeigen“*.
      * *Offene Schwachstellen (`#ci-security-sbom`):* Vereinheitlichung von bisher 25 auf **10 aktuellste/kritischste** Findings + Gesamtanzahl + bestehender Button ins gefilterte Cockpit (`/vulnerabilities?ci_id={id}`). *(Die bestehende serverseitige SBOM-Tabellenpaginierung `F-101`/`F-102`/`F-108` bleibt vollständig erhalten.)*
      * *Verknüpfte CIs, Verträge & Lizenzen:* Bei mehr als 10 Einträgen ebenfalls initial auf 10 begrenzt mit Gesamtanzahl und *„Alle anzeigen“*-Umschalter.
    * Neue Karte **„Persönliche Zuordnung & Ausgabehistorie“** (`#ci-personal-assignment`): zeigt den aktuell zugewiesenen Benutzer (Name, Abteilung, Arbeitsplatz-Standort, Zuweisungsdatum, Übergabenotiz) mit Aktionsbuttons (*Zuweisen* / *Neu zuweisen* / *Rücknahme* über deklaratives Modal) sowie darunter die chronologische **Ausgabehistorie** (von – bis, Benutzer, ausgegeben/zurückgenommen durch, Notizen), sichtbar für alle Benutzer mit `cmdb.view` (inkl. Agents & Revisoren).
  * `views/cmdb/index.php` & `views/cmdb/edit.php`:
    * Durchsuchbares Standort-Auswahlfeld (`location_id` mit vollem Hierarchiepfad; bei Legacy-CIs mit reinem Freitext wird dieser als Hinweis bis zur Übernahme angezeigt).
    * Persönliche Benutzer-Zuordnung (`assigned_user_id`, optional mit Notiz bei Neuanlage).
    * Neue Filter in `/cmdb`: **Standort** (hierarchisch inkl. aller Unterebenen) und **Persönlich zugewiesen** (*Alle* / *Zugewiesen* / *Nicht zugewiesen* / bestimmter Benutzer) sowie Spalte/Badge in der Inventarliste.
  * `views/admin/cmdb/templates/form.php`: Schalter *„Persönliche Geräte-Zuordnung hervorheben“* (`supports_personal_assignment`).
* **Benutzerverwaltung & Profil (`UserController`, `ProfileController`, `views/admin/users/*.php`, `views/profile/index.php`):**
  * `POST /profile/location` (authentifiziert, kein Revisor): Speichern oder Entfernen des eigenen Benutzer-Standorts (`location_id`).
  * `views/profile/index.php`:
    * Neues `<fieldset class="profile-fieldset">` **„Mein Arbeitsplatz / Standort“**: durchsuchbares Auswahlfeld aller aktiven Standorte (`fullPath`), Speichern-Button und **expliziter, gut sichtbarer Zweckhinweis** (*„Dein Arbeitsplatz-Standort unterstützt das Service-Team bei Vor-Ort-Hilfe und hilft künftig dabei, passende Geräte in deiner Nähe schneller zu finden. Die Angabe ist freiwillig und kann jederzeit geändert oder entfernt werden.“*).
    * Neues schreibgeschütztes `<fieldset class="profile-fieldset">` **„Meine zugewiesenen Geräte“** (nur sichtbar bei aktivem CMDB-Modul): kompakte Tabelle der persönlich zugewiesenen aktiven CIs (Name, Typ, CI-/Inventarnummer, Standort, zugewiesen seit, 1-Klick-Button *„Störung melden“* → `/tickets/create-incident?ci_id={id}` bei aktivem Ticketing-Modul).
  * `views/admin/users/index.php` & Benutzer-Modals: Pflege und Anzeige von `users.location_id` sowie Hinweis auf noch persönlich zugewiesene CIs im Deaktivierungsdialog.
* **Ticket-Detailansicht & IRM-Leaver (`views/tickets/show.php`, `views/irm/positions_index.php`):**
  * In der Melder-Karte von `views/tickets/show.php` wird der gepflegte Standort des Hauptmelders kompakt angezeigt (wenn vorhanden), damit Agents ohne Rückfrage den Arbeitsplatz kennen.
  * Im Leaver-Dialog (`F-103`) werden noch persönlich zugewiesene aktive CIs des ausscheidenden Benutzers angezeigt (optional mit Rücknahme-Option oder direktem Hinweis).
* **Frontend ES6-Module (`public/assets/js/modules/`):**
  * Neues Modul `public/assets/js/modules/locations.js` (Modals für Neuanlage/Unterebene/Bearbeiten mit automatischer Eltern-Typ-Vorfilterung, `data-confirm` für Löschen/Deaktivieren, `ServiceAnker.toast`).
  * Ergänzung in `public/assets/js/modules/cmdb.js` für Zuweisen-/Rücknahme-Modals am CI.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Neue Routen unter `/locations` sind strikt durch `AuthMiddleware::can:location.view,location.manage` bzw. `can:location.manage` geschützt; `POST /profile/location` ist für schreibgeschützte Revisoren (`isReadOnlyRevisor()`) blockiert; keine `user_id = 1`- oder `ADMIN`-Fallbacks.
- [x] **Datensparsamkeit & Sichtbarkeitsgrenzen (kein CMDB-Leak):**
  - Im Profil (`/profile`) sieht ein Benutzer ausschließlich seine eigenen aktiv persönlich zugewiesenen CIs (`assigned_user_id === currentUserId`, Status `!= decommissioned`) mit minimalen Attributen (Name, Typ, CI-/Inventarnummer, Standort, Ausgabedatum) – niemals IP-Adressen, technische JSON-Attribute, SBOMs, Sicherheitsklassifikationen oder die Ausgabehistorie vorheriger Nutzer.
  - `GET /api/locations/active` gibt für normale Benutzer ausschließlich aktive Standort-Stammdaten zurück (keine internen CI-/Benutzer-Zähler, keine deaktivierten Standorte).
- [x] **DSGVO & Transparenz (Art. 5 / Art. 17 DSGVO):**
  - Die Selbstpflege des Benutzer-Standorts im Profil ist freiwillig, jederzeit widerrufbar/leerbar und mit einem klaren Zweckhinweis versehen.
  - `GdprAnonymizerService` bereinigt `users.location_id`, löst offene `assigned_user_id`-Verknüpfungen pseudonymisierter Altkonten und pseudonymisiert `ci_user_assignments.user_display_name_snapshot`.
- [x] **Datenintegrität & Multi-DBMS-Sicherheit:**
  - Serverseitige Zyklus- und Hierarchieprüfung in `LocationService`; Deaktivierungs-/Löschschutz bei verknüpften Kindern, CIs oder Benutzern.
  - Portables SQL (`ESCAPE '!'`, eindeutige PDO-Parameter, keine Multiple-Cascade-Paths auf MS SQL Server, konsistente `TRANSFER_ORDER`).
- [x] **XSS, CSRF & GUI-Richtlinien:**
  - Konsequentes Escaping via `e()`/`_e()`/`safe_href()`, CSRF-Schutz auf allen `POST`-Routen, keine Inline-Skripte/-Styles, einheitliches Toast-/Modal-System (`F-111`), 100 % DE/EN-Sprachparität (`F-074`) und informelle „Du“-Ansprache.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen, DTOs für alle Service-Übergaben, keine Superglobals außerhalb von Controllern.
- [x] Multi-DBMS-Migration `106_add_locations_and_personal_ci_assignments.sql` synchron in `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/` sowie in `DatabaseMigrationService::TRANSFER_ORDER` und `DatabaseSeeder` gepflegt.
- [x] Standort-Hierarchie (`Standort → Gebäude → Etage → Raum`) mit eigenem Navigationspunkt `/locations` und granularen Rechten `location.view` / `location.manage` (inkl. Delegation an eine Custom-Rolle ohne `system.settings` / `cmdb.manage`) funktionsfähig; Zyklus- und Löschschutz serverseitig erzwungen.
- [x] Standort-Verknüpfung an CIs synchronisiert den Klartext-Pfad (auch rekursiv bei Umbenennung/Umhängung), erhält Legacy-Freitext-Werte verlustfrei und unterstützt hierarchische Filterung in `/cmdb`.
- [x] Persönliche CI-Zuordnung (`assigned_user_id`) trennt sauber von organisatorischen Stellen, schreibt `ci_user_assignments` atomar bei Anlage, Zuweisung, Umzuweisung, Rücknahme und Ausmusterung fort und zeigt die Ausgabehistorie direkt am CI für berechtigte Benutzer (inkl. Agents & Revisoren).
- [x] In der CI-Detailansicht (`/cmdb/{id}`) starten alle verknüpften Detail-Karten standardmäßig eingeklappt als `<details class="card card-collapsible">` mit aussagekräftigen Zähler-/Status-Badges, Sammel-Umschalter (*Alle auf-/einklappen*) und Auto-Open bei aktiven Filter-/Anker-Parametern; wachsende Verknüpfungstabellen (Tickets, Changes, Ausgabehistorie, Schwachstellen, Beziehungen/Verträge/Lizenzen) laden initial maximal die 10 aktuellsten Datensätze inkl. echter Gesamtanzahl und Nachlade-/„Alle anzeigen“-Option (unter Wahrung aller Mandanten-/Vertraulichkeits-Scopes).
- [x] Benutzer-Standort ist sowohl durch Admins (`/admin/users`) als auch freiwillig durch den Benutzer selbst im Profil (`/profile` mit Zweckhinweis, gesperrt für Revisoren) pflegbar; `/profile` zeigt datensparsam eigene zugewiesene Geräte; `/tickets/{id}` zeigt den Melder-Standort.
- [x] Jede schreibende Änderung (Standorte, Benutzer-Standort, CI-Zuweisung/Rücknahme) erzeugt atomar einen `audit_logs`-Eintrag; `GdprAnonymizerService` bereinigt personenbezogene Zuordnungen/Snapshots sauber.
- [x] Vollständige DE/EN-i18n-Parität, Synchronisation aller betroffenen Handbücher (`TECHNICAL_DOCUMENTATION.md`, `ADMIN_MANUAL.md`, `USER_MANUAL.md`, modulare Handbücher DE/EN, `PERMISSIONS.md`, `CHANGELOG.md`, `FolderTree.md`) bei Umsetzung.
- [x] Neue Unit-/Integrationstest-Suite `tests/Unit/LocationAndPersonalCiAssignmentTest.php` sowie `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
