# [F-136] Datenverwaltung (Welle 3): Fachbereichsübergreifende Datenpakete (Cross-Domain Data Packages & Bundles)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (CMDB), IT Asset Management (ITAM / SAM), Information Security Management (IRM), Knowledge Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-017, F-134, F-135

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Nach der Einführung granularer Zielobjekt-Berechtigungen & Quick-UX (`F-134`) sowie dem Vollausbau aller 7 Domänen mit 16 Zielobjekten und Inline-Referenzen (`F-135`) lassen sich alle Fachbereiche einzeln importieren und exportieren. In der Praxis hängen Datensätze jedoch häufig über Fachbereichsgrenzen hinweg zusammen – z. B. Standorte → Benutzer & Gruppen → Service-Center → CMDB-Assets & Topologie → Verträge & Lizenzen → IRM-Stellen, Berechtigungen & Soll-/Ist-Zuordnungen. Bisher mussten Administratoren dafür mehrere Einzeldateien manuell in exakt der richtigen Reihenfolge herunterladen, hochladen und prüfen.

Mit **fachbereichsübergreifenden Datenpaketen (`/data/packages`)** lassen sich zusammengehörige Datensätze über beliebig viele freigegebene Fachbereiche hinweg mit einem Klick als portables **ZIP-Paket** (`manifest.json` + Excel-kompatible UTF-8-BOM-CSV-Dateien je Zielobjekt) oder als **Multi-Entity-JSON-Bundle** exportieren, als Musterpaket herunterladen, paketweit in topologischer Abhängigkeitsreihenfolge im Dry-Run prüfen (inkl. Auflösung paketintern neu angelegter Referenzen per zurückgerollter Transaktion) und atomar importieren.

### User Stories
* **Als Systemadministrator oder Bereichs-Administrator** möchte ich über kuratierte 1-Klick-Presets (z. B. *CMDB & IT-Assets Komplett*, *IRM & Berechtigungskonzept*, *Organisation, Benutzer & Service Desk*) oder per individueller Zielobjekt-Auswahl ein konsistentes Gesamtpaket als ZIP oder JSON exportieren, damit ich komplette Datenbestände sicher sichern, migrieren oder zwischen Umgebungen übertragen kann.
* **Als Administrator** möchte ich ein hochgeladenes Datenpaket zunächst vollständig im Dry-Run prüfen – inklusive Referenzen auf Datensätze, die erst in einer früheren Datei desselben Pakets neu angelegt werden –, damit vor dem eigentlichen Import keinerlei unerwartete Fehler auftreten.
* **Als Administrator** möchte ich ein geprüftes Datenpaket in strikt richtiger Abhängigkeitsreihenfolge atomar (Alles-oder-Nichts) oder fehlertolerant einspielen, wobei meine feingranulare Zielobjekt-Berechtigungsmatrix (`F-134`) und die Vertraulichkeitsgrenzen von Service-Centern (`F-135`) für jedes einzelne Objekt im Paket fail-closed durchgesetzt werden.
* **Als Revisor** möchte ich freigegebene Gesamtpakete rein lesend exportieren können, ohne jemals Pakete importieren oder Daten verändern zu dürfen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permissions benötigt; `F-136` setzt das bestehende Hybrid-Modell aus `DataAccessPolicyService` (`F-134`) strikt **je einzelnem Zielobjekt innerhalb des Pakets** fail-closed durch:

| Rolle | Berechtigung / Sichtbarkeit | Maßgebliche Permissions & Policies |
| :--- | :--- | :--- |
| **Admin** (`role_slug === 'admin'`) | Vollzugriff auf alle aktiven Fachbereiche & Zielobjekte (Paket-Export, Musterpaket & Paket-Import) | System-Admin-Wildcard + aktive `SystemModule` |
| **Teamlead / Asset Manager / IRM Admin / Delegierte Rollen** | Nur Zielobjekte, für die Domain-RBAC (`data.<domain>.{export,import}`), aktives `SystemModule` **und** ggf. granulare `data_access_policies` die jeweilige Aktion freigeben; beim Paket-Import führt bereits ein einzelnes nicht autorisiertes Zielobjekt im Paket zum vollständigen Fail-Closed-Abbruch (`HTTP 403`) | `data.<domain>.export`, `data.<domain>.import`, `data_access_policies` |
| **Revisor** | Ausschließlicher Paket-Export für freigegebene Zielobjekte; Paket-Import, Preview & Execute strikt gesperrt | `data.<domain>.export` (Read-Only durch `RevisorReadOnlyMiddleware` + `DataAccessPolicyService`) |
| **Requester** | Kein Zugriff | – |

---

## 3. Datenbank-Design & Migrationen

Keine neue SQL-Migration erforderlich. Alle bestehenden Tabellen (`import_jobs`, `audit_logs`, `data_access_policies` sowie die Fachbereichstabellen) werden ohne Schemaänderung Multi-DBMS-kompatibel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite) wiederverwendet. Jede importierte Entität eines Pakets wird revisionssicher in `import_jobs` protokolliert; zusätzlich entstehen paketweite Audit-Einträge (`data_package_exported`, `data_package_imported`) in `audit_logs`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly`-DTOs, Backed Enums):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\DataPackageFormat` (`zip`, `json`)
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\DataPackageExportRequestDto` (Format, ausgewählte `domain:entity_type`-Ziele, optionaler Preset-Schlüssel, `userId`, `ipAddress`, `userAgent`)
  * `App\DTOs\DataPackageEntityPreviewDto` (Detail-Auswertung je Zielobjekt im Paket: Reihenfolge, Domäne, Entität, Label, Zeilenanzahl, `insert`/`update`/`skip`/`error`-Zähler, Beispielfehler, Autorisierungsstatus)
  * `App\DTOs\DataPackagePreviewResultDto` (Staging-Token, Dateiname, Format, Manifest-Metadaten, Gesamt-Zähler, geordnete Liste `DataPackageEntityPreviewDto`, `canExecute`, Import- & Transaktionsmodus)
  * `App\DTOs\DataPackageExecutionRequestDto` (Staging-Token, Import- & Transaktionsmodus, `userId`, `ipAddress`, `userAgent`)
  * `App\DTOs\DataPackageExecutionResultDto` (Gesamtstatus, je Zielobjekt ausgeführte Zähler & `import_job`-IDs, Zusammenfassungsmeldung)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neue Services (`App\Services\*`):**
  * `App\Services\ImportExport\DataPackageArchiveCodec`: Gehärteter ZIP- & Multi-Entity-JSON-Codec. Nutzt bei verfügbarem `ZipArchive` strikte Streaming-Entpackung via `getStreamIndex()` (`SA-M18`) sowie einen reinen PHP-PKZIP-Fallback (`gzdeflate`/`gzinflate`/`crc32`) für Minimalumgebungen ohne `ext-zip` – jeweils mit harten Limits (25 MB Archiv, 64 Einträge, 10 MB pro Datei, 30 MB kumulatives Entpackungsbudget, strikte Zip-Slip-/Pfad-Allowlist und optionale SHA-256-Prüfung gegen `manifest.json`). CSV-Einträge nutzen UTF-8-BOM, `;`-Trenner und `CsvSafetyHelper::sanitizeRow()` (`escape: ''`).
  * `App\Services\DataPackageService`:
    * Definiert die verbindliche **16-stufige topologische Abhängigkeitsreihenfolge** (`locations:location` → `users:user` → `users:custom_group` → `service_desk:service_center` → `service_desk:ticket_category` → `service_desk:canned_response` → `irm:org_position` → `irm:user_position` → `cmdb:configuration_item` → `cmdb:ci_relationship` → `contracts:contract` → `contracts:software_license` → `irm:irm_entitlement` → `irm:position_entitlement` → `irm:irm_user_entitlement` → `knowledge:kb_article`) inkl. hierarchischer Eltern-vor-Kind-Sortierung für `location` und `org_position` sowie automatischer Entkopplung zirkulärer Referenzen (`users:user.group_slugs` ↔ `users:custom_group.member_emails` und `cmdb:configuration_item.contract_numbers` ↔ `contracts:contract.linked_ci_numbers`) beim gemeinsamen Paket-Export.
    * Stellt **5 kuratierte Presets** (`cmdb_assets_complete`, `irm_governance_complete`, `org_and_service_desk`, `knowledge_and_text_blocks`, `full_system_snapshot`) sowie freie Custom-Paket-Zusammenstellung und 1-Klick-Musterpakete bereit.
    * **Transaktionaler Cross-Entity-Dry-Run (`previewPackage`):** Führt die Validierung in topologischer Reihenfolge innerhalb einer **garantiert per `rollBack()` zurückgerollten Transaktion** aus (inkl. zeilenweiser Savepoint-Absicherung über `Database::runWithSavepoint()`), sodass Referenzen auf erst innerhalb des Pakets neu angelegte Datensätze (z. B. neuer Standort → neuer Benutzer → neues CI → neuer Vertrag → neues IRM-Recht) realitätsgetreu geprüft werden, ohne die Datenbank zu verändern.
    * **Atomare Paket-Ausführung (`executePackage`):** Konsumiert den benutzergebundenen Staging-Token atomar via `rename()` auf `.lock` (`SA-M18`), prüft Fail-Closed-Berechtigungen je Entität, archiviert die Paketdatei inkl. SHA-256 unter `storage/imports/archive/<Jahr>/`, importiert alle Entitäten in topologischer Reihenfolge (entweder strikt atomar in einer Transaktion bei `ROLLBACK_ON_ERROR` oder fehlertolerant pro Zeile/Entität bei `SKIP_ERRORS`), schreibt `import_jobs` je Entität sowie einen Gesamt-Eintrag in `audit_logs` (`data_package_imported`) und löst `CiPolicyEvaluationService::evaluateCisByIds()` nach `commit()` ausschließlich für betroffene `configuration_item`-IDs aus.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\DataManagementController`):**
  * `GET /data/packages` (`packagesIndex`) – Paket-Center (Export-Presets + Custom-Builder + Paket-Import)
  * `POST /data/packages/export` (`exportPackage`) – Generiert und streamt das ausgewählte Datenpaket (`.zip` oder `.json`, `CSP: sandbox`)
  * `GET /data/packages/sample` (`downloadSamplePackage`) – Erzeugt ein 1-Klick-Musterpaket für ein Preset oder ausgewählte Zielobjekte
  * `POST /data/packages/preview` (`previewPackage`) – Lädt ein `.zip`/`.json`-Paket hoch, validiert Struktur & Berechtigungen und führt den paketweiten Dry-Run aus
  * `POST /data/packages/execute` (`executePackage`) – Führt das geprüfte Paket anhand des serverseitigen Staging-Tokens atomar aus
* **Views & Vanilla JS:**
  * `views/data/partials/tabs.php` (neuer 7. Reiter *„Datenpakete“* konsistent in `.page-toolbar`)
  * `views/data/packages.php` (2-Modus-Switch *Paket exportieren* / *Paket importieren*, Preset-Karten, domänengruppierte Zielobjekt-Auswahl mit Topologie-Reihenfolgenummern, Paket-Dry-Run-Ergebnistabelle inkl. `table_footer.php`)
  * `public/assets/js/modules/data_management.js` (Preset-Auswahl, Alle/Keine-Toggles, dynamischer Musterpaket-Link & Format-Sync)

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-Fallbacks; jede Route durch `AuthMiddleware` + `can:...` geschützt; jede einzelne Paket-Entität gegen `DataAccessPolicyService::canCurrentUserAccessEntity()` + aktives `SystemModule` geprüft; Revisoren strikt nur lesend (Export).
- [x] **Vertrauliche Service-Center & 4AP:** `ActorScopedImportExportHandlerInterface` und `IrmImportExportHandler`-Kontext werden für Export, Preview und Execute durchgängig gesetzt; `UserImportExportHandler` exportiert niemals Passwort-/MFA-Felder und blockiert 4AP-/Admin-/Revisor-Rolleneskalation auch im Paket-Import.
- [x] **ZIP-Bomb-, Zip-Slip- & Parser-Schutz:** Upload über `$request->file('package_file')`, Magic-Byte-/Extension-Prüfung vor Staging, Streaming-Extraktion (`getStreamIndex()`), Per-Entry-/Gesamt-Byte-Budget, Max-Entries, strikte Pfad-Allowlist ohne `..`/Absolutpfade, `JsonParser`-Tiefe- und Größenlimits.
- [x] **Staging-Token-Tamper- & Replay-Schutz:** Kryptografischer 32-Hex-Token, strikt an `user_id` gebunden, atomares `rename()` auf `.lock` gegen paralleles Replay, `0750`/`0640`-Dateirechte außerhalb `public/`.
- [x] **Downloads & XSS:** Alle Paket-Downloads nutzen `Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Cache-Control: private` sowie `CsvSafetyHelper::sanitizeRow()` (`escape: ''`); Views nutzen strikt `e()`, `_e()`, `safe_href()`, Null Inline-JS/CSS.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen und `readonly`-DTOs.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede Export- und Import-Paketoperation schreibt atomar `audit_logs`-Einträge (und `import_jobs` je importierter Entität).
- [x] Unit-/Integrationstests in `tests/Unit/DataPackagesTest.php` prüfen ZIP- & JSON-Roundtrip über mehrere abhängige Fachbereiche, Same-System-Export→Upsert-Idempotenz (ohne `asset_tag`/`shortcut`), Cross-Entity-Dry-Run mit Rollback ohne DB-Mutation, ZIP-Bomb-/Zip-Slip-Abwehr, fail-closed Zielobjekt-Berechtigungen, Revisor-Sperre, vertrauliche SC-Isolation und Passwort-/4AP-Schutz.
- [x] Automatisierter Import-/Export-Schema- & Fachbereichs-Drift-Wächter (`App\Core\ImportExportSchemaSyncValidator`, CI-Prüfung #16 in `bin/verify_docs.php`, `DocumentationIntegrityTest` & `ImportExportSchemaSyncTest`) schlägt bei künftigen unabgedeckten SQL-Spalten, Enum-Cases, `SystemModule`-Einträgen oder fehlenden Topologie-Einträgen sofort fehl.
- [x] `php bin/verify_docs.php` (16/16) und `php bin/test.php` (`Fehlgeschlagen: 0`) bestehen ohne Fehler.
