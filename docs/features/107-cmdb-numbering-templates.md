# [F-107] CMDB-Nummernkreise in Typ-Vorlagen (CI-Nummer & Inventarnummer)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM), Service Desk
* **Verwandte Features:** F-004 (CMDB), F-010 (Asset-Tracking & Discovery), F-015 (CMDB-Typ-Vorlagen), F-017 (Import/Export), F-025 (Ticketnummern-Schema), F-046 (Anwendungsbeschaffung), F-083 (Schwachstellen-Scanner)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang mussten CI-Nummern (`ci_number`) bei manueller Neuanlage im Web-UI frei von Hand vergeben werden, während automatische Anlagewege (Discovery-API, CSV-Import, Anwendungsbeschaffung, Schwachstellen-Scanner) jeweils abweichende, hartcodierte Präfixe und Zufalls-Suffixe nutzten (`CI-SRV-yymmdd-HEX`, `CI-YYYY-random6`, `CI-APP-...`, `CI-SCN-...`). Auch für Inventarnummern (`asset_tag`) existierte kein zentraler Nummernkreis.

Mit **F-107** werden die bestehenden CMDB-Typ-Vorlagen (`cmdb_type_templates`, `/admin/cmdb/templates`) um konfigurierbare, revisionssichere Nummernschemata mit persistenten Zählern für **CI-Nummer** und **Inventarnummer** erweitert.

### User Stories
* **Als CMDB-Administrator** möchte ich pro CI-Typ (Server, Workstation, Netzwerk, Software, Cloud-Service, Datenbank) Muster wie `CI-SRV-{JJ}####` für CI-Nummern und optional für Inventarnummern inkl. Reset-Periode, Startwert und Überschreibungs-Sperre festlegen, damit alle neuen CIs einheitlich nummeriert werden.
* **Als Asset-Manager** möchte ich bei der Inventarnummer pro CI-Typ wählen können, ob sie typ-eigen zählt oder einen gemeinsamen CMDB-weiten Inventar-Zählerkreis (z. B. `INV-{JJ}-#####` über Server, Workstations und Netzwerk) teilt.
* **Als Bearbeiter / Agent** möchte ich im „Neues CI anlegen“-Dialog direkt nach Auswahl des CI-Typs eine Live-Vorschau der nächsten Nummer sehen und das Feld für die automatische Vergabe einfach leer lassen können – sowie bei bestehenden CIs ohne Inventarnummer eine fehlende Inventarnummer gezielt beim Speichern nachgenerieren können.
* **Als Betriebsteam** möchte ich, dass alle internen Anlagewege (Web-UI, CSV-Import, Discovery-API, Anwendungsbeschaffung, Schwachstellen-Scanner) dieselben Vorlagen-Nummernkreise nutzen, während externe CMDB-Connectoren ihre Fremd-IDs behalten.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Slugs benötigt; alle Funktionen greifen auf die bestehenden CMDB-Berechtigungen zurück.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf CMDB-Typ-Vorlagen, Nummernkreise, Zählerstände und CI-Anlage | – *(bestehend: `cmdb.manage`)* |
| **Asset Manager** | Konfiguration von CMDB-Vorlagen inkl. Nummernkreisen sowie CI-Anlage/-Bearbeitung | – *(bestehend: `cmdb.manage`)* |
| **Teamlead / Agent** | Vorschau und automatische Nummernvergabe bei CI-Anlage und -Bearbeitung | – *(bestehend: `cmdb.view`, `ticket.work`)* |
| **Approver / Requester** | Kein Zugriff auf CMDB-Vorlagen-Konfiguration | – |
| **Revisor** | Nur Lesezugriff auf CIs und lückenlose Audit-Logs aller Vorlagen- & Zähleränderungen | – *(ReadOnly-Middleware)* |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`091_add_cmdb_numbering_templates.sql`** (synchron unter `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/` sowie Registrierung von `cmdb_number_sequences` in `DatabaseMigrationService::TRANSFER_ORDER`):

1. **Erweiterung `cmdb_type_templates`:**
   * `ci_number_pattern VARCHAR(80) NULL DEFAULT NULL`
   * `ci_number_reset_period VARCHAR(20) NOT NULL DEFAULT 'yearly'` (`never` | `yearly` | `monthly`)
   * `ci_number_allow_manual TINYINT(1) NOT NULL DEFAULT 1`
   * `asset_tag_pattern VARCHAR(80) NULL DEFAULT NULL`
   * `asset_tag_reset_period VARCHAR(20) NOT NULL DEFAULT 'never'`
   * `asset_tag_counter_scope VARCHAR(20) NOT NULL DEFAULT 'per_type'` (`per_type` | `shared`)
   * `asset_tag_allow_manual TINYINT(1) NOT NULL DEFAULT 1`
   * `asset_tag_auto_channels TINYINT(1) NOT NULL DEFAULT 0`
   * **Standard-Seed für CI-Nummer** (idempotent, nur wo `ci_number_pattern IS NULL`):
     * `server` → `CI-SRV-{JJ}####` (`yearly`)
     * `workstation` → `CI-WS-{JJ}####` (`yearly`)
     * `network` → `CI-NET-{JJ}####` (`yearly`)
     * `software` → `CI-SW-{JJ}####` (`yearly`)
     * `cloud_service` → `CI-CLD-{JJ}####` (`yearly`)
     * `database` → `CI-DB-{JJ}####` (`yearly`)
   * `asset_tag_pattern` bleibt standardmäßig `NULL` (Opt-in).

2. **Neue Sequenz-Tabelle `cmdb_number_sequences`:**
   * `id` (PK), `field_type VARCHAR(20)` (`ci_number` | `asset_tag`), `scope_key VARCHAR(40)` (`CiType` oder `_shared`), `period_key VARCHAR(16)` (`all` | `YYYY` | `YYYY-MM`), `last_number INT UNSIGNED NOT NULL DEFAULT 0`, `created_at`, `updated_at`.
   * `UNIQUE (field_type, scope_key, period_key)` zur atomaren Nebenläufigkeits- und Eindeutigkeits-Absicherung über MySQL/MariaDB, PostgreSQL, MS SQL Server und SQLite.

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\`):**
  * `CmdbNumberField`: `CI_NUMBER` (`ci_number`, max. 32 Zeichen), `ASSET_TAG` (`asset_tag`, max. 60 Zeichen)
  * `CmdbNumberResetPeriod`: `NEVER` (`never`), `YEARLY` (`yearly`), `MONTHLY` (`monthly`)
  * `CmdbNumberCounterScope`: `PER_TYPE` (`per_type`), `SHARED` (`shared`)
* **Models (`App\Models\`):**
  * Erweiterung von `CmdbTypeTemplate` um die Nummernkreis-Attribute samt `ciNumberRule()` und `assetTagRule()`.
* **DTOs (`App\DTOs\`, `final readonly class`):**
  * `CmdbNumberingRuleDto`
  * `SaveCmdbTypeTemplateDto`
  * `CmdbNumberPreviewDto`
  * Erweiterung von `UpdateConfigurationItemDto` um `bool $generateAssetTag = false`.
* **Repositories (`App\Repositories\`):**
  * `CmdbNumberSequenceRepository`: Portables Lesen, atomares Sperren/Inkrementieren (`FOR UPDATE` / `UPDLOCK, HOLDLOCK` / SQLite-Transaktion), Setzen des Zählerstands und Existenzprüfung gegen `configuration_items` (ohne Dialekt-Lock-ins).
  * Erweiterung von `CmdbTypeTemplateRepository`: Persistenz der neuen Spalten, Ermittlung aller Typen mit `shared`-Zählerkreis sowie transaktionale Synchronisation des gemeinsamen Reset-Modus.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Domain-Service: `App\Services\CmdbNumberingService`:**
  * **Muster-Engine & Plausibilitätsprüfung:** Unterstützt `{JJ}`/`{YY}`, `{JJJJ}`/`{YYYY}`, `{MM}`, `{TT}`/`{DD}` und genau eine zusammenhängende `#`-Folge (`1–10` Stellen; sauberer Überlauf ohne Abschneiden). Prüft erlaubte Zeichen, DB-Feldlängen (`ci_number` ≤ 32, `asset_tag` ≤ 60) sowie Reset-Kompatibilität (`yearly` erfordert Jahres-Platzhalter, `monthly` erfordert Jahres- und Monats-Platzhalter).
  * **Gemeinsamer Inventar-Zählerkreis (`shared`):** Synchronisiert Reset-Modus und Zählerstand (`_shared`) über alle beteiligten CI-Typen; prüft vor einer Änderung des gemeinsamen Reset-Modus, ob alle beteiligten Typ-Muster kompatibel bleiben.
  * **Kollisions-Skip & Transaktionssicherheit:** Überspringt bereits manuell vergebene Nummern in `configuration_items` automatisch bis zur nächsten freien Nummer und persistiert den resultierenden Zählerstand atomar innerhalb der CI-Anlage-Transaktion. Manuelle Überschreibungen verändern den Zählerstand nicht.
  * **Seiteneffektfreie Vorschau (`previewForType()` / `previewAllTypes()`):** Liefert nächste freie Nummer, Sperr-Status und aktuellen Zählerstand ohne Zählerverbrauch.
* **Integration in bestehende Services:**
  * `CmdbService`: Atomare Nummernvergabe bei `createCiWithRecorrelation()` (inkl. serverseitiger Durchsetzung der Überschreibungs-Sperre), Nachgenerierung leerer Inventarnummern in `updateCiWithRecorrelation()` sowie Speicherung von Nummernkreisen + Zähler-Anpassungen in `saveTypeTemplateWithNumbering()` inkl. detailliertem `audit_logs`-Eintrag (`old_values`/`new_values`).
  * `CmdbImportExportHandler`, `CmdbDiscoveryService`, `AppProcurementService`, `VulnerabilityAssetMatcherService`: Nutzung von `CmdbNumberingService` bei leerer CI-Nummer (mit Fallback auf Bestandslogik, falls kein Schema gepflegt ist) sowie für Inventarnummern bei aktiviertem `asset_tag_auto_channels`.
  * `ExternalCmdbSyncService`: Bleibt unverändert (`EXT-...` / externe Asset-Tags).

---

## 6. Controller, Views, Routen & Frontend-JS

* **Neue Read-Only-Route (`app/Config/routes.php`):**
  * `GET /cmdb/number-preview` (`CmdbController::numberPreview`, geschützt durch `AuthMiddleware`, `can:cmdb.view,cmdb.manage,ticket.work`, `module:cmdb`, vor `/cmdb/{id}`).
* **Admin-Vorlagen (`CmdbTemplateController`, `views/admin/cmdb_templates/index.php` & `form.php`, `public/assets/js/modules/admin_integrations.js`):**
  * Übersicht zeigt konfigurierte CI- & Inventarnummern-Schemata inkl. Sperr-/Shared-Status.
  * Formular enthält eigenen Abschnitt „Nummernkreise (CI-Nummer & Inventarnummer)“ mit Live-Beispielvorschau, Reset-Auswahl, Scope-Auswahl mit Hinweis auf beteiligte Typen, editierbarem „Nächster Zählerwert“ und Schaltern.
* **CMDB Web-UI (`views/cmdb/index.php`, `views/cmdb/edit.php`, `public/assets/js/modules/cmdb_assets.js`):**
  * Im „Neues CI anlegen“-Modal rücken **Typ & Status** nach oben vor CI-Nummer/Inventarnummer; Live-Vorschau aktualisiert sich beim Öffnen und Typwechsel; gesperrte Felder sind `readonly`, offene Felder sind optional mit Vorschau-Hinweis.
  * Im Bearbeiten-Formular bleibt Bestehendes unverändert; bei leerer Inventarnummer und vorhandenem Schema erscheint eine Option „Beim Speichern automatisch vergeben“ (verbrennt bei Abbrechen keine Nummer).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md):

- [x] **Fail-Closed Auth & RBAC:** `/cmdb/number-preview` ist durch `AuthMiddleware`, `can:cmdb.view,cmdb.manage,ticket.work` und `module:cmdb` geschützt; Admin-Vorlagen bleiben auf `can:cmdb.manage` begrenzt.
- [x] **Serverseitige Durchsetzung:** Die Vorlagen-Sperre (`allow_manual = false`) wird serverseitig in `CmdbNumberingService` erzwungen (nicht nur über HTML `readonly`).
- [x] **SQL-Injection & Multi-DBMS:** Alle Abfragen nutzen strikt parametrisierte PDO-Statements ohne doppelte benannte Parameter und eine feste Spalten-Allowlist (`ci_number` vs. `asset_tag`).
- [x] **CSP & GUI-Richtlinien:** Keine `<script>`/`<style>`/`on*=` in Views, keine `#hex`-Farben, keine nativen Browser-Dialoge, vollständige DE/EN-i18n.
- [x] **Audit-Trail:** Jede Änderung an Nummernkreisen, Schaltern und Zählerständen wird revisionssicher in `audit_logs` protokolliert.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Multi-DBMS-Migration `091` synchron in `migrations/`, `mysql/`, `pgsql/`, `sqlsrv/` sowie `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Unit- und Integrationstests (SQLite In-Memory) für Muster-Parser/Validierung, Reset-Perioden (`never`/`yearly`/`monthly`), gemeinsamen Inventar-Zählerkreis, Kollisions-Skip, manuelle Überschreibung & Sperre, alle 5 Anlagewege, Bearbeiten-Nachgenerierung, Controller-Preview & Admin-Speicherung.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
