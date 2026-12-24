# [F-108] Linux-SBOM-Generator am CMDB-CI, Flotten-Ingest-API & Distro-bewusste OSV-/Versions-Korrelation

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM / SAM), Continual Improvement
* **Verwandte Features:** F-010, F-043, F-081, F-082, F-086, F-088, F-090, F-101

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Für das Schwachstellenmanagement auf Linux-Servern und -Workstations sind produktbezogene Watchlists ohne Versions- und CI-Bezug zu ungenau: Sie melden häufig Fehlalarme für bereits durch Distributions-Backports gepatchte Pakete und verknüpfen Treffer nicht direkt mit dem konkreten Server-CI. Die vorhandene SBOM-Stufe 1 (`ci_software_components`) am CMDB-CI bietet die deutlich präzisere Basis, wies bisher jedoch vier praktische Lücken im produktiven Linux-Betrieb auf:

1. **Hohe Einstiegshürde auf Zielsystemen:** Bisher fehlte ein abhängigkeitsfreies Standard-Skript, das auf beliebigen Linux-Hosts ohne Zusatz-Binaries wie `syft` oder `trivy` eine normkonforme CycloneDX-1.5-SBOM (inkl. OS-Metadaten, Kernel, Distro-PURLs mit `upstream`-Quellpaket-Qualifier sowie optionalen App-Lockfiles und laufenden Container-Images) erzeugt – sowohl für Air-Gap-Uploads als auch für automatisierten Push per Cron/Ansible.
2. **Kein Flotten-Ingest ohne numerische CI-ID:** `POST /api/v1/cmdb/cis/{id}/sbom` erfordert die interne numerische CI-ID und prüfte `allowedCiTypes` des API-Schlüssels noch nicht. Für Ansible-/Cron-Rollouts über viele Server fehlte ein deterministischer, fail-closed Flotten-Endpunkt (`POST /api/v1/cmdb/sbom/ingest`).
3. **Linux-Distro- und OSV.dev-Korrelationslücken:**
   * `VulnerabilityFeedSyncService::buildFeedContext()` begrenzte OSV.dev auf global 1.500 nicht-deduplizierte Komponenten (`findWithPurl(1500)`).
   * `OsvFeedAdapter` nutzte bislang nur die Stub-Antwort von `POST /v1/querybatch` (`id` + `modified`) ohne anschließende Voll-Hydration (`GET /v1/vulns/{id}` für CVE-Aliase, CVSS, Beschreibung und vollständige Distro-Release-Fix-Versionen).
   * `VulnerabilityCorrelationService` verglich Paketversionen bisher ausschließlich über PHP `version_compare()` (inkorrekt für Debian-Epochen `1:` und Tilden `~deb12u2`, RPM `rpmvercmp` mit `~`/`^` sowie Alpine `-r<rev>`) und stufte reine Upstream-NVD-Advisories gegen Linux-Distro-Pakete trotz Backport-Risiko als `high` ein.
4. **Skalierbarkeit & Bedienbarkeit am CI (`/cmdb/{id}`):** Große Linux-SBOMs (500–2.000 Pakete) wurden bisher unpaginiert und ungefiltert auf `/cmdb/{id}` gerendert; eine Übersicht der importierten SBOM-Dokumente inkl. 1-Klick-Entfernen und ein gezielter 1-CI-OSV-Prüfbutton fehlten.

### User Stories
* **Als Systemadministrator / CMDB-Bearbeiter (`cmdb.sbom.manage` / `cmdb.manage`)** möchte ich direkt im SBOM-Modal unter `/cmdb/{id}` ein abhängigkeitsfreies Linux-Skript (`serviceanker-linux-sbom.sh`) herunterladen und mir über Checkboxen (`--scan-path`, `--include-pip`, `--include-containers`, Lokal vs. API-Push) die passende Aufrufzeile (sowie alternative `syft`/`trivy`-Befehle) erzeugen lassen, ohne API-Keys im Skript-Quelltext zu hinterlegen.
* **Als Plattform-/Ansible-Betreiber** möchte ich Linux-SBOMs automatisiert per `POST /api/v1/cmdb/sbom/ingest` (optional `gzip`-komprimiert) anhand von CI-Nummer, Asset-Tag, Hostname/FQDN, IP, Seriennummer oder MAC-Adresse an bestehende CIs pushen können – fail-closed (`404` bei unbekanntem Host, `409` bei Mehrdeutigkeit, `403` bei unzulässigem CI-Typ).
* **Als CMDB-Bearbeiter** möchte ich beim SBOM-Import optional erkannte OS-/Kernel-/Architektur-Daten aus der SBOM revisionssicher in den CI-Attributen mitpflegen lassen, mehrere SBOM-Dokumente (OS-SBOM, App-SBOM, manuelle Komponenten) sauber getrennt verwalten, einzelne SBOM-Dokumente mit 1 Klick entfernen sowie große Paketlisten serverseitig durchsuchen, filtern und paginieren.
* **Als IT-Sicherheitsbeauftragter (ISB)** möchte ich, dass OSV.dev alle eindeutigen Linux-PURLs über das Quellpaket (`upstream`) dedupliziert abfragt und vollständig mit Delta-Skip hydriert, dass Debian-/RPM-/Alpine-Versionen spezifikationsgetreu verglichen werden, dass Distro-Releases nicht quer-matchen (z. B. Debian 11 ↔ 12) und dass reine Upstream-Advisories gegen Distro-Pakete als `low`-Hinweis (*„Distro-Backport prüfen“*) statt als `high`-Fehlalarm markiert werden.
* **Als Systemverantwortlicher** möchte ich direkt am CI über **„Gegen OSV.dev prüfen“** einen sofortigen, rate-limitierten OSV-Abgleich für genau dieses CI anstoßen können (sofern der OSV-Feed aktiviert ist).

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Permission-Slugs eingeführt; alle Funktionen nutzen bestehende feingranulare Rechte und API-Schlüssel-Scopes:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Skript-Download, SBOM-Upload, Dokument-Löschung, OS-Sync und 1-CI-OSV-Prüfung | `cmdb.sbom.manage`, `cmdb.manage`, `vulnerability.triage` / `vulnerability.settings.manage` |
| **Teamlead / Asset-Manager** | SBOM-Verwaltung am CI (Upload, Skript-Download, Dokument-Löschung, Suche/Filter); 1-CI-OSV-Prüfung bei entsprechender Berechtigung | `cmdb.sbom.manage`, `cmdb.manage`, optional `vulnerability.triage` |
| **Agent** | Wie Teamlead sofern `cmdb.sbom.manage` oder `cmdb.manage` gewährt; sonst rein lesender Blick auf durchsuchbare/paginierte SBOM-Tabelle | `cmdb.view`, optional `cmdb.sbom.manage` |
| **Approver** | Nur Lesezugriff auf CI & SBOM-Komponenten (bei `cmdb.view`) | `cmdb.view` |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Strikt lesender Zugriff auf CI-SBOM-Übersicht, Dokumentliste, Komponenten-Suche/Paginierung & Audit-Trail (keine Schreib-Buttons) | `cmdb.view`, `vulnerability.view` / `vulnerability.view_all` |
| **Discovery-/SBOM-API-Client** | Zustandsloser Push per Header-only API-Key (`X-API-Key` / `Authorization: Bearer`) mit strikter Durchsetzung von `allowedCiTypes` | `CmdbApiKey` (`sa_disc_...`) |

---

## 3. Datenbank-Design & Migrationen

Es ist **keine neue Datenbank-Migration** erforderlich. Alle benötigten Spalten und Indizes existieren bereits Multi-DBMS-kompatibel in:
* `ci_software_components` (`vendor`, `product`, `version`, `cpe23`, `purl`, `ecosystem`, `source_type`, `sbom_document_name`, `sbom_document_hash`, `first_seen_at`, `last_seen_at`)
* `vulnerability_advisory_products` (`vendor`, `product`, `cpe23`, `purl`, `ecosystem`, `version_affected`, `version_fixed`)
* `configuration_items` (`attributes` JSON für `os`, `kernel`, `architecture`)

Alle neuen Repository-Abfragen (Suche, Ökosystem-/Dokument-Filter, `COUNT(*)`, `LIMIT/OFFSET`, `DISTINCT`-PURL-Abruf, `ESCAPE '!'` für `LIKE`, ohne doppelte benannte Parameter) werden strikt Multi-DBMS-portabel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite) umgesetzt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class`-DTOs, reine Models ohne SQL):

* **Neue DTOs (`App\DTOs\Vulnerability\*`, `readonly class`):**
  * `ParsedPurlDto`: Geparste PURL-Struktur (`raw`, `type`, `namespace`, `name`, `version`, `qualifiers`, `distro`, `arch`, `upstreamName`, `upstreamVersion`, `osvEcosystem`, `isLinuxDistro`).
  * `SbomDocumentSummaryDto`: Aggregierte Übersicht je importiertem SBOM-Dokument an einem CI (`documentName`, `sourceType`, `documentHash`, `componentCount`, `lastSeenAt`).
  * `CiSoftwareComponentFilterDto`: Filter- und Paginierungsparameter für die SBOM-Tabelle am CI (`ciId`, `search`, `ecosystem`, `documentName`, `page`, `perPage`).
  * `SbomHostMetadataDto`: Aus CycloneDX-/SPDX-Metadaten extrahierte Linux-Host- & OS-Informationen (`osPrettyName`, `osId`, `osVersionId`, `kernel`, `architecture`, `hostname`, `ipAddress`, `macAddress`, `serialNumber`, `ciNumber`, `assetTag`).
* **Erweiterte DTOs:**
  * `SbomImportResultDto`: Erweitert um `bool $osMetadataUpdated = false`, `array $osMetadataChanges = []` (abwärtskompatibel mit Defaults).
* **Repositories (`App\Repositories\*`):**
  * `CiSoftwareComponentRepository`:
    * `searchByCiId(CiSoftwareComponentFilterDto $filter): array{items: list<CiSoftwareComponent>, total: int}` (Multi-DBMS `LIKE ... ESCAPE '!'`, Suche nach Produkt/Hersteller/Version/PURL/CPE, Filter nach Ökosystem & Dokument).
    * `findDocumentSummariesByCiId(int $ciId): list<SbomDocumentSummaryDto>`
    * `findDistinctEcosystemsByCiId(int $ciId): list<string>`
    * `deleteByDocument(int $ciId, string $sourceType, string $documentName): int`
    * `findDistinctPurlsForActiveCis(?int $ciId = null): list<string>` (hebt das globale 1.500er-Limit auf; optional auf 1 CI einschränkbar).
  * `VulnerabilityAdvisoryRepository`:
    * `findModifiedAtMapByKeys(array $advisoryKeys): array<string, ?string>` für Delta-Skip bei der OSV-Voll-Hydration.
  * `CmdbRepository`:
    * `findActiveMatchesByIdentifiers(...)` (eindeutige Auflösung für Flotten-SBOM-Ingest inkl. Erkennung von Mehrdeutigkeiten → HTTP `409`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neue Hilfs-/Domänenklassen (`App\Services\Vulnerability\*`):**
  * `PurlHelper`: RFC-/PURL-konformes Parsing von `pkg:...` inkl. URL-Decoding von `@version` und Qualifiers (`arch`, `distro`, `upstream`), Auflösung des Quellpakets für OSV und deterministisches Distro-Mapping (`debian-12`/`bookworm` → `Debian:12`, `ubuntu-24.04`/`noble` → `Ubuntu:24.04`, `alpine-3.20` → `Alpine:v3.20`, `rhel-9`/`rocky-9`/`alma-9`/`sles-15` usw.).
  * `PackageVersionComparator`: Spezifikationsgetreuer Versionsvergleich für **dpkg** (Epoche, Tilde `~`, Debian-Revision), **rpm** (`rpmvercmp` mit Epoche, `~`, `^`), **apk** (`-r<rev>`, Pre-Release-Suffixe) sowie SemVer-/Generik-Fallback.
* **Erweiterte Services:**
  * `SbomImportService`:
    * Extrahiert `SbomHostMetadataDto` aus CycloneDX `metadata.component` / `metadata.properties` (inkl. Syft-Properties) und aktualisiert bei `$syncOsMetadata = true` atomar in derselben Transaktion ausschließlich `attributes['os']`, `attributes['kernel']` und `attributes['architecture']` (Audit-Action `cmdb_sbom_os_synced`, optionaler Drift-Check über `CiDriftDetectionService`).
    * Neue Methode `resolveTargetCiForFleetIngest(SbomHostMetadataDto $meta, array $headerHints): ConfigurationItem` (deterministische Kaskade `ci_number` → `asset_tag` → `hostname`/CI-Name → `ip_address` → `serial_number` → `mac_address`, Fail-Closed `NotFoundException` [404] / `ValidationException` [409]).
    * Neue Methode `deleteSbomDocument(int $ciId, string $sourceType, string $documentName, int $actorUserId): array{removed: int, recorrelation: ?RecorrelationResultDto}` inkl. Audit-Log (`cmdb_sbom_document_deleted`) und sofortiger 1-CI-Rekorrelation mit Stale-Match-Cleanup.
  * `OsvFeedAdapter`:
    * Dedupliziert eingehende PURLs automatisch auf eindeutige OSV-Queries (bei Linux-Distro-PURLs über Quellpaket `upstream` + `osvEcosystem` + Version bzw. Source-PURL), verarbeitet alle PURLs in **500er-Chunks** (`QUERYBATCH_CHUNK_SIZE = 500`, parallel via `VulnerabilityHttpClient::requestBatch()`) ohne künstliches 1.500er-Limit.
    * Hydriert zurückgemeldete eindeutige OSV-IDs wellenweise parallel (`DETAIL_WAVE_SIZE = 24`, `curl_multi` Concurrency 8, 5-MiB-Dokumentlimit, sofortige Speicherfreigabe, DNS-Host-Caching & Circuit-Breaker) über `GET /v1/vulns/{id}` mit Delta-Skip gegen `existing_modified_map`, konfigurierbarem Wall-Clock-Zeitbudget (`time_budget_seconds`, z. B. 15 s im Web-Request / 120 s im CLI-Worker) und Detail-Obergrenze (`max_detail_fetches`, Default `250`, Web `120`) sowie Fortschritts-Rückmeldung (`remaining_unhydrated`).
    * `parseOsvEntry()` erfasst alle Distro-Releases (`affected`-Einträge mit jeweiliger `ecosystem` + `fixed`/`introduced`-Angabe statt vorzeitigem `break 2`) dedupliziert bis `MAX_PRODUCTS_PER_ADVISORY = 400`.
  * `VulnerabilityFeedSyncService`:
    * `buildFeedContext(OSV_API)` lädt alle eindeutigen PURLs aktiver CIs via `findDistinctPurlsForActiveCis()` und übergibt Delta-Skip-Lookup sowie Web-/Worker-Budgets; persistiert in 25er-Transaktions-Chunks, korreliert per einmaligem Batch-Index (`correlateAdvisories`) und schützt Läufe per Single-Flight-Lock (`storage/locks/`) sowie Shutdown-Safety-Net.
    * Neue Methode `syncOsvForCi(int $ciId, int $actorUserId): FeedSyncResultDto` für den gezielten 1-CI-OSV-Abgleich (prüft aktiviertes Modul & aktivierte OSV-Feed-Quelle, fragt ausschließlich die PURLs dieses CIs ab, korreliert im CI-Scope ohne Flotten-Full-Scan, führt 1-CI-Rekorrelation aus und protokolliert den Sync-Lauf inkl. `remaining_unhydrated`).
    * Web-Controller (`CmdbController::syncCiOsv()`, `VulnerabilityAdminController::syncFeed()`/`recorrelateInventory()`) geben das PHP-Session-Dateilock vorab via `Session::withUnlockedSession()` frei, sodass parallele Browser-Tabs niemals blockiert werden.
  * `VulnerabilityCorrelationService`:
    * Distro-bewusste Korrelation in `matchComponentAgainstProducts()`:
      * Linux-Distro-Komponente (`deb`/`rpm`/`apk`) ↔ Distro-Advisory-Produkt: erfordert übereinstimmendes Distro-Ökosystem & Release (falls im Produkt angegeben), nutzt Source-Paket-Auflösung (`upstream`) und `PackageVersionComparator` → **Konfidenz `HIGH`**.
      * Cross-Release-Distro-Mismatch (z. B. `debian:11` vs. `debian:12`) wird sauber abgewiesen (kein Match).
      * Linux-Distro-Komponente ↔ reines Upstream-Advisory (ohne Distro-Ökosystem, z. B. NVD-CPE/Produktname): abgestuft auf **Konfidenz `LOW`** mit Hinweis `Upstream-Hinweis (Distro-Backport prüfen)` statt `HIGH`-Fehlalarm.

---

## 6. Controller, Views, API, Skript & Frontend

* **Linux-SBOM-Skript (`bin/serviceanker-linux-sbom.sh`):**
  * Reines POSIX-`sh` (`#!/bin/sh`), Zero-Dependency (funktioniert auf Debian/Ubuntu, RHEL/Rocky/Alma/Fedora/SLES, Alpine/BusyBox ohne `bash`/`jq`).
  * Sammelt `/etc/os-release`, `uname -r`, Architektur, Hostname/IP/MAC, `dpkg-query` / `rpm` / `/lib/apk/db/installed` inkl. Quellpaket (`upstream=`), sowie opt-in `--scan-path`, `--include-pip`, `--include-containers`.
  * Unterstützt `--output <datei>.cdx.json` (Air-Gap), `--push-url <url>`, `SA_API_KEY` / `--api-key-file` (chmod `0600`), `--gzip`, `--cacert`, `--doc-name`, `--ci-number`, `--asset-tag`, `--hostname`, `--no-sync-os`, `--dry-run`.
* **Neue & erweiterte Routen (`app/Config/routes.php`):**
  * `GET /cmdb/sbom/linux-script` → `CmdbController::downloadLinuxSbomScript()` (`can:cmdb.sbom.manage,cmdb.manage`, `module:cmdb`, `realpath()`-Containment, `Content-Disposition: attachment`, `Content-Security-Policy: sandbox`, `X-Content-Type-Options: nosniff`).
  * `POST /cmdb/{id}/sbom/documents/delete` → `CmdbController::deleteSbomDocument()` (`can:cmdb.sbom.manage,cmdb.manage`, `module:cmdb`).
  * `POST /cmdb/{id}/sbom/osv-sync` → `CmdbController::syncCiOsv()` (`can:cmdb.sbom.manage,cmdb.manage,vulnerability.triage,vulnerability.settings.manage`, `module:cmdb`, `module:vulnerability_management`, `RateLimiter`).
  * `POST /api/v1/cmdb/cis/{id}/sbom` → `VulnerabilityApiController::uploadCiSbom()` (gehärtet um `allowedCiTypes`, `X-SBOM-Sync-Os`, begrenzte `Content-Encoding: gzip`-Unterstützung).
  * `POST /api/v1/cmdb/sbom/ingest` → `VulnerabilityApiController::ingestFleetSbom()` (Flotten-Ingest, Header-only API-Key, `RateLimiter`, `allowedCiTypes`, Fail-Closed `404`/`409`).
* **Views & ES6-Frontend (`views/cmdb/show.php`, `public/assets/js/modules/cmdb_assets.js`):**
  * Erweitertes SBOM-Modal mit 2 Tabs (*„SBOM-Datei hochladen“* inkl. OS-Sync-Checkbox und *„Linux-SBOM erzeugen“* mit Skript-Download, Flag-Checkboxen, Moduswahl Lokal/Push-CI/Push-Flotte, dynamischer Copy-Paste-Befehlszeile inkl. Copy-Button sowie alternativem `syft`/`trivy`-Kommando).
  * Kompakte Übersicht importierter SBOM-Dokumente am CI mit 1-Klick-Entfernen (via `data-confirm`).
  * Serverseitige Such-, Ökosystem- & Dokument-Filterleiste + zentrale Paginierung (`views/partials/pagination.php`, `#ci-security-sbom`).
  * Optionaler Button **„Gegen OSV.dev prüfen“** im Header der Sicherheits-/SBOM-Karte (nur bei aktivem Schwachstellen-Modul & aktiviertem OSV-Feed).
  * 0 Inline-Skripte, 0 Inline-Styles, 0 `#hex`-Farbliterale, 100 % DE↔EN-i18n (`lang/{de,en}/{cmdb,js,vulnerabilities}.php`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth, API-Keys & `allowedCiTypes`:** Alle SBOM-Push-Endpunkte akzeptieren API-Schlüssel strikt per Header (`X-API-Key` / `Authorization: Bearer`), erzwingen `RateLimiter` und `CmdbApiKey::$allowedCiTypes`; unbekannte Hosts im Flotten-Ingest liefern fail-closed HTTP `404`, mehrdeutige HTTP `409`. API-Keys werden niemals in Skripte oder URLs eingebettet.
- [x] **Statischer Skript-Download ohne Command-Injection:** `GET /cmdb/sbom/linux-script` liefert eine statische, per `realpath()` geprüfte Datei mit `Content-Security-Policy: sandbox` und `X-Content-Type-Options: nosniff` aus; im Frontend erzeugte Aufrufzeilen nutzen sicheres POSIX-Single-Quote-Escaping rein clientseitig über `textContent`.
- [x] **Gzip-/Upload-Bomb-Schutz:** `Content-Encoding: gzip` wird inkrementell/begrenzt gegen `SbomImportService::MAX_SBOM_BYTES` (10 MiB) entpackt; Web-Uploads laufen strikt über `$request->file()`.
- [x] **SSRF & TLS bei OSV-Hydration:** Alle `GET /v1/vulns/{id}`-Abrufe laufen über `VulnerabilityHttpClient::request()` (`UrlSafetyValidator`, TLS-Pflicht, Corporate-Proxy, begrenzte Antwortgröße, strikte OSV-ID-Allowlist-Validierung vor URL-Konstruktion gegen Path-Traversal/SSRF).
- [x] **Multi-DBMS & XSS:** Alle neuen SQL-Abfragen nutzen portables `LIKE ... ESCAPE '!'` ohne doppelte benannte Parameter; alle View-Ausgaben nutzen `e()` / `safe_href()`.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Dateien.
- [x] POSIX-Syntaxprüfung (`sh -n bin/serviceanker-linux-sbom.sh`) & funktionaler End-to-End-Ausführungstest des Linux-SBOM-Skripts (erzeugt valides CycloneDX 1.5 JSON, das direkt von `SbomImportService` importiert wird).
- [x] Unit-Tests (`tests/Unit/LinuxSbomAndDistroCorrelationTest.php`):
  - [x] `PackageVersionComparator`: dpkg (Epoche, Tilde `~deb12u2`, Revision), rpm (`rpmvercmp` inkl. Epoche/`~`/`^`), apk (`-r<rev>`, Suffixe), SemVer.
  - [x] `PurlHelper`: Parsing von `deb`/`rpm`/`apk`/`composer`/`npm`/`pypi`/`oci`, URL-Decoding, `upstream`-Auflösung & Distro-Mapping.
  - [x] `OsvFeedAdapter`: Deduplizierung über Source-Pakete, `querybatch` + `GET /v1/vulns/{id}`-Hydration, Delta-Skip bei identischem `modified`, mehrere Distro-Releases pro Advisory.
  - [x] `VulnerabilityCorrelationService`: `HIGH`-Treffer bei passender Distro + verwundbarer dpkg/rpm/apk-Version, kein Treffer bei gepatchter Backport-Version oder falscher Distro-Release (`debian:11` vs `debian:12`), `LOW`-Herabstufung mit Backport-Hinweis bei reinem Upstream-Advisory gegen Distro-Paket.
  - [x] `SbomImportService`: OS-/Kernel-Metadaten-Sync inkl. Audit-Log, Flotten-CI-Auflösung (`ci_number`/`hostname`/`ip`/`mac`, `404` unbekannt, `409` mehrdeutig), Dokument-weises Löschen inkl. Stale-Match-Cleanup.
  - [x] `CiSoftwareComponentRepository`: Suche (`ESCAPE '!'`), Ökosystem-/Dokument-Filter, Paginierung, Dokument-Zusammenfassung, `findDistinctPurlsForActiveCis()`.
- [x] Vollständige Dokumentation (`docs/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md`, `docs/USER_MANUAL.md`, modulare Handbücher DE/EN, `docs/roadmap.md`, `docs/FolderTree.md`, `CHANGELOG.md`) und 100 % DE↔EN-i18n-Parität.
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler.
