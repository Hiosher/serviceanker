# [F-109] Benutzerdefinierte CMDB-Gerätetypen & Vorlagen (Custom CI Types)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM), Service Desk
* **Verwandte Features:** F-004 (CMDB), F-010 (Asset-Tracking & Discovery), F-015 (CMDB-Typ-Vorlagen), F-017 (Import/Export), F-046 (Anwendungsbeschaffung), F-107 (CMDB-Nummernkreise)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher war die CMDB fest auf sechs im Code definierte Standard-Gerätetypen (`server`, `workstation`, `network`, `software`, `cloud_service`, `database`) beschränkt. In `cmdb_type_templates` bestand eine 1:1-Zuordnung zu diesen sechs Typen, die bereits per Migration vorbefüllt wurden. Der Aufruf von `/admin/cmdb/templates/create` („Neue CMDB-Vorlage erstellen“) erzwang deshalb die Auswahl eines bestehenden Standard-Gerätetyps und überschrieb beim Speichern faktisch dessen bestehende Vorlage – eine echte Neuanlage eigener Gerätetypen war nicht möglich.

Mit **F-109** werden **benutzerdefinierte CMDB-Gerätetypen** eingeführt: Administratoren und Asset-Manager können unter `/admin/cmdb/templates/create` beliebige eigene Gerätetypen (z. B. *Drucker*, *Smartphone*, *Monitor*, *USV*, *Scanner*) mit eigenem Anzeigenamen, technischem Schlüssel (Slug), SVG-Symbol, automatischen Nummernkreisen (`F-107`) und strukturierten Zusatzfeldern anlegen, bearbeiten und (solange keine CIs zugeordnet sind) wieder löschen.

### User Stories
* **Als CMDB-Administrator / Asset-Manager** möchte ich unter `/admin/cmdb/templates/create` einen neuen, eigenen Gerätetyp (z. B. „Drucker“ mit Schlüssel `printer` und Drucker-Symbol) samt Nummernkreis und Zusatzfeldern anlegen können, ohne einen bestehenden Gerätetyp zu überschreiben.
* **Als CMDB-Administrator** möchte ich Bezeichnung, Symbol, Nummernkreis und Zusatzfelder eigener Gerätetypen jederzeit bearbeiten und unbenutzte eigene Gerätetypen revisionssicher löschen können, während die 6 Standard-Typen gegen versehentliches Löschen geschützt bleiben.
* **Als Bearbeiter / Agent** möchte ich neu angelegte Gerätetypen sofort im gesamten CMDB-Bestand nutzen können – beim Anlegen, Filtern, Bearbeiten, auf QR-/Barcode-Etiketten, in der Topologie, bei Discovery-API-Keys, beim CSV/JSON-Import, in der Anwendungsbeschaffung und im Shadow-IT-Triage-Workflow.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Slugs benötigt; alle Funktionen greifen auf die bestehenden CMDB-Berechtigungen zurück.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Anlegen, Bearbeiten und Löschen benutzerdefinierter Gerätetypen & Vorlagen | – *(bestehend: `cmdb.manage`)* |
| **Asset Manager** | Anlegen, Bearbeiten und Löschen benutzerdefinierter Gerätetypen sowie CI-Pflege | – *(bestehend: `cmdb.manage`)* |
| **Teamlead / Agent** | Nutzung aller Standard- und benutzerdefinierten Gerätetypen im CMDB-Inventar | – *(bestehend: `cmdb.view`, `cmdb.manage`, `ticket.work`)* |
| **Approver / Requester** | Kein Zugriff auf die Vorlagen-Administration | – |
| **Revisor** | Nur Lesezugriff inkl. lückenlosem Audit-Trail (`cmdb_template_created`, `cmdb_template_updated`, `cmdb_template_deleted`) | – *(ReadOnly-Middleware)* |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`092_add_custom_cmdb_device_types.sql`** (synchron unter `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/`; Tabelle `cmdb_type_templates` ist bereits in `DatabaseMigrationService::TRANSFER_ORDER` registriert):

1. **Erweiterung `cmdb_type_templates`:**
   * `label VARCHAR(100) NULL DEFAULT NULL` – Anzeigename für benutzerdefinierte Gerätetypen (`NULL` für die 6 Standard-Typen, sodass deren DE/EN-Übersetzung aus `lang/{de,en}/enums.php` erhalten bleibt).
   * `icon VARCHAR(40) NULL DEFAULT NULL` – Schlüssel eines in `App\Core\IconHelper` registrierten SVG-Symbols aus einer kuratierten Allowlist.
   * `is_system TINYINT(1) NOT NULL DEFAULT 0` (`SMALLINT` in PostgreSQL, `BIT` in MS SQL Server) – kennzeichnet die 6 eingebauten Standard-Gerätetypen als geschützte Systemtypen.
2. **Idempotenter Bestands-Seed:**
   * Setzt `is_system = 1` für die 6 Standard-Typen (`server`, `workstation`, `network`, `software`, `cloud_service`, `database`).
3. **Bestehende Spaltenkompatibilität:**
   * `configuration_items.type` (`VARCHAR(40)`), `cmdb_type_templates.ci_type` (`VARCHAR(40) UNIQUE`) und `cmdb_number_sequences.scope_key` (`VARCHAR(40)`) speichern bereits beliebige Schlüssel bis 40 Zeichen ohne starren DB-ENUM-Zwang.

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\`):**
  * `CiType` bleibt als Backed Enum für die 6 eingebauten System-Typen unverändert erhalten (100 % Abwärtskompatibilität) und erhält `iconKey(): string`.
  * `CmdbNumberCounterScope::scopeKey()` akzeptiert `CiType|CustomCiType|string`.
* **Neues Wert-Objekt (`App\Models\CustomCiType`):**
  * `final readonly class CustomCiType` mit identischer Oberfläche zu `CiType` (`$value`, `label()`, `icon()`, `svg()`, `iconKey()`).
  * Beinhaltet Slug-Validierung (`^[a-z][a-z0-9_-]{1,39}$`), Sperrliste reservierter Routen-/System-Slugs (`create`, `new`, `edit`, `update`, `delete`, `store`, `all`, `none`, `_shared`, `shared`), kuratierte Icon-Allowlist (`ALLOWED_ICONS`) sowie einen Request-lokalen Metadaten-Cache für Label & Icon.
* **Models (`App\Models\`):**
  * `ConfigurationItem::$type`: `CiType|CustomCiType` (aufgelöst über `CustomCiType::resolve(...)`).
  * `CmdbTypeTemplate`: `$ciType` als `CiType|CustomCiType`, ergänzt um `?string $label`, `?string $icon`, `bool $isSystem` sowie `displayLabel()`, `iconKey()`, `renderIcon()`, `isSystemType()`.
  * `ProblemAssetLink::$ciType`: `CiType|CustomCiType|null`.
* **DTOs (`App\DTOs\`, `final readonly class`):**
  * `SaveCmdbTypeTemplateDto`: `$ciType` als `CiType|CustomCiType`, ergänzt um `?string $label = null`, `?string $icon = null`, `bool $isNewType = false`.
  * `CreateConfigurationItemDto`, `UpdateConfigurationItemDto`, `CmdbNumberPreviewDto`, `CmdbDiscoveryPayloadDto`: erweitert auf `CiType|CustomCiType` (bzw. nullable).
* **Repositories (`App\Repositories\`):**
  * `CmdbTypeTemplateRepository`: Persistenz von `label`, `icon`, `is_system` inkl. fehlertoleranter Fallbacks für ältere Schemata, `findByType(CiType|CustomCiType|string)`, `deleteByTypeKey(string)` (geschützt gegen Löschen von Systemtypen).
  * `CmdbRepository`: Filter, Inserts und Updates für `CiType|CustomCiType`, `countByTypeKey()`, `countAllGroupedByType()` sowie gebündeltes Lazy-Hydrating von `type_label`/`type_icon` für benutzerdefinierte Typen ohne N+1-Queries.
  * `CmdbNumberSequenceRepository`: `deleteByScopeKey(string)` zur Bereinigung typ-eigener Sequenzen bei Löschung (schützt `_shared`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Services\CmdbService`:**
  * Neue zentrale Auflösungs- und Katalogmethoden: `getAvailableCiTypes()`, `resolveCiType(string)`, `getCiTypeLabelsMap()`, `getCiCountsByType()`.
  * `saveTypeTemplateWithNumbering()`: erzwingt bei `$dto->isNewType === true` strikte Neuanlage (Slug-Format, Sperrliste, Duplikat-Ablehnung gegen System- und bestehende Custom-Typen, Pflichtfeld `label`, Icon-Allowlist) und protokolliert `cmdb_template_created` bzw. bei Bearbeitung `cmdb_template_updated` atomar in `audit_logs`.
  * `deleteCustomTypeTemplate(string $typeKey, int $userId)`: blockiert Löschen von Systemtypen und noch referenzierten Gerätetypen (`configuration_items`), bereinigt ungenutzte typ-eigene Nummernsequenzen und protokolliert `cmdb_template_deleted` atomar in derselben Transaktion.
* **`App\Services\CmdbNumberingService`:**
  * Vollständige Unterstützung für `CiType|CustomCiType` in Validierung, Vorschau (`previewForType`, `previewAllTypes`), Zähler-Metadaten, gemeinsamem Inventar-Zählerkreis (`_shared`), atomarer Vergabe und Sequenz-Bereinigung (`deleteSequencesForType`).
* **Modulübergreifende Integration:**
  * `CmdbImportExportHandler`, `CmdbDiscoveryService`, `CiDriftDetectionService`, `VulnerabilityAssetMatcherService` und `AppProcurementService` lösen benutzerdefinierte Typen dynamisch gegen `cmdb_type_templates` auf.

---

## 6. Controller, Views, Routen & Frontend-JS

* **Neue Route (`app/Config/routes.php`):**
  * `POST /admin/cmdb/templates/{type}/delete` (`CmdbTemplateController::delete`, geschützt durch `AuthMiddleware`, `can:cmdb.manage`).
* **Admin-Vorlagen (`CmdbTemplateController`, `views/admin/cmdb_templates/index.php` & `form.php`):**
  * `/admin/cmdb/templates` zeigt alle 6 Standard-Typen sowie alle benutzerdefinierten Gerätetypen inkl. Typ-Badge (*Standard* vs. *Eigener Typ*), zugeordneter CI-Anzahl, Nummernkreisen, Zusatzfeldern und Lösch-Aktion für ungenutzte eigene Typen.
  * `/admin/cmdb/templates/create` legt tatsächlich einen **neuen benutzerdefinierten Gerätetyp** an (Bezeichnung, automatisch abgeleiteter aber editierbarer technischer Schlüssel, Symbol-Auswahl mit Live-SVG-Vorschau, Nummernkreise, Zusatzfelder). Aufrufe mit bestehendem `?type=`-Parameter werden sauber auf `/admin/cmdb/templates/{type}` weitergeleitet.
  * `/admin/cmdb/templates/{type}` bearbeitet sowohl Standard-Typen (Schlüssel/Name systemgeschützt) als auch eigene Gerätetypen (Bezeichnung & Symbol editierbar, Schlüssel unveränderlich).
* **Weitere Fach-Controller & Views:**
  * `CmdbController`, `CmdbApiKeyController`, `AppProcurementBlueprintController`, `AppProcurementController`, `VulnerabilityController`, `SacmController`, `ContractController` und `Admin\TemplateController` stellen dynamisch alle verfügbaren Gerätetypen (Standard + Custom) in Filtern, Formularen und Anzeigen bereit.
* **Frontend-JS & Icons (`public/assets/js/modules/admin_integrations.js`, `app/Core/IconHelper.php`):**
  * Auto-Slug-Ableitung aus dem Anzeigenamen beim Erstellen, Live-SVG-Symbolvorschau über `<template>`-Elemente (CSP-konform ohne `innerHTML`) und Client-Validierung vor dem Absenden.
  * Ergänzung kuratierter Hardware-Icons (`monitor`, `tablet`, `phone`, `wifi`, `hard-drive`, `battery-charging`) in `IconHelper.php`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md):

- [x] **Fail-Closed Auth & RBAC:** Alle Verwaltungsrouten bleiben durch `AuthMiddleware` + `can:cmdb.manage` (sowie `RevisorReadOnlyMiddleware` und `CsrfMiddleware`) geschützt; Löschen erfolgt ausschließlich per `POST` + CSRF-Token.
- [x] **Strikte Eingabe- & Allowlist-Validierung:** Technische Schlüssel folgen strikt `^[a-z][a-z0-9_-]{1,39}$` mit Routen-Sperrliste; Symbole werden serverseitig gegen `CustomCiType::ALLOWED_ICONS` geprüft; Duplikate beim Erstellen werden fail-closed abgewiesen.
- [x] **Integritätsschutz beim Löschen:** Systemtypen (`is_system = 1` bzw. `CiType`) und noch durch CIs verwendete Gerätetypen können serverseitig nicht gelöscht werden; der gemeinsame Zählerkreis (`_shared`) bleibt beim Löschen unberührt.
- [x] **Multi-DBMS & SQL-Injection:** Alle Abfragen nutzen parametrisierte PDO-Statements ohne doppelte benannte Parameter; Migration `092` wird synchron für MySQL, PostgreSQL und MS SQL Server bereitgestellt.
- [x] **XSS, CSP & GUI-Richtlinien:** Konsequentes `e()`-Escaping für benutzerdefinierte Typ-Namen und Schlüssel, keine Inline-Skripte/-Styles, keine `#hex`-Farben, `data-confirm` für Löschbestätigung, vollständige DE/EN-i18n.
- [x] **Audit-Trail:** Anlegen (`cmdb_template_created`), Bearbeiten (`cmdb_template_updated`) und Löschen (`cmdb_template_deleted`) werden atomar in `audit_logs` protokolliert.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Klassen.
- [x] Multi-DBMS-Migration `092` synchron in `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/`.
- [x] Unit- und Integrationstests für Neuanlage eigener Gerätetypen, Duplikat-/Reserved-Slug-Ablehnung, Bearbeiten von Label/Icon/Feldern/Nummernkreisen, Löschschutz für Systemtypen und verwendete Typen, Löschen ungenutzter Custom-Typen inkl. Audit-Log, CI-Anlage/Filterung/Nummernvergabe/Import/Discovery mit Custom-Typen (`tests/Unit/CustomCmdbDeviceTypesTest.php`).
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
