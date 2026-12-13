# [F-085] Schwachstellen-Triage im großen Maßstab: Hersteller-/Produkt-Gruppierung, Bulk-Triage & periodisch geprüfte Ausschlussregeln

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (SACM / CMDB), Continual Improvement
* **Verwandte Features:** F-081, F-082, F-084

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Nach der Aktivierung öffentlicher Threat-Intelligence-Feeds (`F-082`: CERT-Bund/BSI WID CSAF 2.0 & RSS, CISA KEV, NVD CVE 2.0, OSV.dev) landen beim Erstimport schnell mehrere tausend Schwachstellen-Advisories in der offenen Triage-Inbox (`/vulnerabilities/triage`). Allein der CISA-KEV-Katalog umfasst über 1.200 Einträge zu hunderten Herstellern (z. B. Apple, Ivanti, Citrix, Adobe, Cisco), von denen ein großer Teil im eigenen Unternehmen gar nicht eingesetzt wird.

Eine rein flache Einzelliste ohne Gruppierung, Mehrfachauswahl, Paginierung und dauerhafte Ausschlussregeln macht die Erst- und laufende Triage unwirtschaftlich. Gleichzeitig erfordern BSI IT-Grundschutz, ISO 27001 und NIS2 einen **revisionssicheren, fail-safe abgesicherten und periodisch überprüften Nachweis**, warum bestimmte Produkte/Hersteller als *„Nicht betroffen“* eingestuft wurden – ohne jemals echte CMDB-/SBOM-/SAM-/Watchlist-Treffer oder Multi-Produkt-Meldungen versehentlich auszublenden.

`F-085` kombiniert daher vier Bausteine plus drei gezielte Detail-Korrekturen aus dem Triage-Betrieb:
1. **Zweistufige Hersteller- → Produkt-Gruppierung (`Vendor → Product`)** mit konsistenter feed-übergreifender Normalisierung (inkl. OSV-Ökosystem-Fallback und heuristischer Produkt-Extraktion für CERT-Bund RSS).
2. **Bulk-Triage mit Fail-Safe-Schutz** in Gruppen- und Einzelliste (`Nicht betroffen`, `Unter Beobachtung`, `Prüfung offen`), vollständiger Filterleiste (Quelle, Schweregrad, Trefferstatus, Hersteller, KEV, Suche) und Paginierung.
3. **Periodisch geprüfte Ausschlussregeln („Nicht im Einsatz“)** direkt im Triage-Arbeitsbereich – wirksam auch für CISA KEV (bei 0 Bestandstreffern), mit **Fail-Closed-Pause nach Ablauf**, **14-Tage-Vorab-Erinnerung** im SLA-Cronjob, **1-Klick-Verlängerung** und vollständigem Compliance-PDF-Nachweis.
4. **Begleitende Triage-/Status-Korrekturen:** Konsistentes Aktualisieren von `vulnerability_advisory_matches.status` bei erneutem Triage-Statuswechsel, deutlicher UI-Pflichtfeld-Hinweis für die 10-Zeichen-Begründung bei `not_affected` sowie Ausblenden der 4AP-Status (`risk_accepted`, `false_positive`) aus dem direkten Status-Dropdown auf `/vulnerabilities/findings/{id}`.

### User Stories
* **Als ISB / Teamlead (`vulnerability.triage`)** möchte ich offene Advisories zweistufig nach **Hersteller → Produkt** gruppiert sehen (inkl. Zählern für offene Meldungen, KEV und CMDB-/Watchlist-Treffer), um ganze nicht genutzte Hersteller (z. B. *Apple*) oder gezielt einzelne Produkte eines großen Herstellers (z. B. *Microsoft → SharePoint Server* ohne *Windows Server*) gesammelt als *„Nicht betroffen“* zu bewerten.
* **Als ISB / Teamlead** möchte ich beim gesammelten *„Nicht betroffen“* optional direkt eine **dauerhafte Ausschlussregel** mit verbindlicher Prüfungsfrist (z. B. 90 / 180 / 365 Tage oder konkretes Datum) anlegen, damit künftige Feed-Imports (inkl. CISA KEV) automatisch und revisionssicher mit BSI-/NIS2-Begründung als *„Nicht betroffen“* vorbewertet werden.
* **Als ISB** möchte ich mich auf strikten **Fail-Safe-Schutz** verlassen: Advisories mit CMDB-, SBOM-, SAM- oder Watchlist-Treffern werden von automatischen Ausschlussregeln und Standard-Bulk-Ausschlüssen niemals stillschweigend geschlossen; Multi-Produkt-Advisories werden automatisch nur ausgeschlossen, wenn **alle** betroffenen Produkte abgedeckt sind.
* **Als ISB / Revisor** möchte ich, dass **alle** Ausschlussregeln periodisch überprüft werden müssen, abgelaufene Regeln automatisch **fail-closed pausieren** (statt stillschweigend weiterzufiltern), 14 Tage vorher erinnert werden und per 1-Klick auditiert bestätigt/verlängert werden können.
* **Als Bearbeiter** möchte ich in der flachen Einzelliste nach Feed-Quelle, Schweregrad, Hersteller, KEV und Bestandstreffern filtern, seitenweise blättern (Paginierung mit wählbarer Seitengröße) und ausgewählte Advisories per Checkbox gesammelt bewerten können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Permission-Slugs eingeführt; `F-085` nutzt die bestehende Berechtigungsstruktur aus `F-081`/`F-082` unter strikter Durchsetzung von `RevisorReadOnlyMiddleware` und `VulnerabilityAccessService`:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf gruppierte/flache Triage, Bulk-Aktionen sowie Anlegen, Bearbeiten, Prüfen/Verlängern, Anwenden und Löschen von Ausschlussregeln | `vulnerability.triage`, `vulnerability.settings.manage`, `vulnerability.report` |
| **Teamlead / ISB** | Operativer Vollzugriff auf gruppierte/flache Triage, Bulk-Aktionen sowie Verwaltung & periodische Prüfung aller Ausschlussregeln direkt in `/vulnerabilities/triage` | `vulnerability.triage`, `vulnerability.report` |
| **Agent** | Lesender Einblick in Triage-Inbox (Gruppen/Liste) und aktive Ausschlussregeln, sofern `vulnerability.view` vorhanden; keine Bulk-Triage/Regeländerung ohne `vulnerability.triage` | `vulnerability.view` |
| **Approver / Asset Manager** | Lesender Einblick bei `vulnerability.view`, keine Schreibrechte in der Triage | `vulnerability.view` |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Strikt lesender Zugriff auf Triage-Inbox, Ausschlussregeln (inkl. Prüfstatus/Überfälligkeit), Audit-Trail und Compliance-Berichte | `vulnerability.view`, `vulnerability.view_all`, `vulnerability.report` |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `081_create_vulnerability_exclusion_rules.sql` – synchron gepflegt für `database/migrations/` (MySQL/MariaDB), `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/` (ohne Multiple-Cascade-Paths) sowie ergänzt in `DatabaseMigrationService::TRANSFER_ORDER`:

```sql
-- 1. Periodisch geprüfte Ausschlussregeln („Produkt / Hersteller nicht im Einsatz“)
CREATE TABLE IF NOT EXISTS `vulnerability_exclusion_rules` (
    `id`                        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`                      VARCHAR(180) NOT NULL,
    `match_scope`               VARCHAR(32) NOT NULL DEFAULT 'vendor_product', -- vendor | vendor_product | product | cpe_prefix | purl_prefix | ecosystem
    `vendor_norm`               VARCHAR(191) NULL DEFAULT NULL,
    `product_norm`              VARCHAR(191) NULL DEFAULT NULL,
    `vendor_display`            VARCHAR(191) NULL DEFAULT NULL,
    `product_display`           VARCHAR(191) NULL DEFAULT NULL,
    `cpe_prefix`                VARCHAR(255) NULL DEFAULT NULL,
    `purl_prefix`               VARCHAR(255) NULL DEFAULT NULL,
    `ecosystem`                 VARCHAR(64) NULL DEFAULT NULL,
    `rationale`                 TEXT NOT NULL,
    `review_interval_days`      INT NOT NULL DEFAULT 365,
    `review_due_at`             TIMESTAMP NOT NULL,
    `last_reviewed_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_reviewed_by_user_id`  INT UNSIGNED NULL DEFAULT NULL,
    `reminder_sent_at`          TIMESTAMP NULL DEFAULT NULL,
    `is_active`                 TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id`        INT UNSIGNED NULL DEFAULT NULL,
    `created_at`                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_vexcl_active_due` (`is_active`, `review_due_at`),
    INDEX `idx_vexcl_vendor_prod` (`match_scope`, `vendor_norm`, `product_norm`),
    CONSTRAINT `fk_vexcl_reviewer` FOREIGN KEY (`last_reviewed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_vexcl_creator`  FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Rückverfolgbare Referenz am Advisory auf die angewendete Ausschlussregel
ALTER TABLE `vulnerability_advisories`
    ADD COLUMN `exclusion_rule_id` INT UNSIGNED NULL DEFAULT NULL AFTER `triaged_at`,
    ADD INDEX `idx_vuln_adv_excl_rule` (`exclusion_rule_id`),
    ADD CONSTRAINT `fk_vuln_adv_excl_rule` FOREIGN KEY (`exclusion_rule_id`) REFERENCES `vulnerability_exclusion_rules` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- 3. Normalisierte Gruppierungs- & Matching-Spalten an vulnerability_advisory_products (inkl. Backfill)
ALTER TABLE `vulnerability_advisory_products`
    ADD COLUMN `vendor_norm`  VARCHAR(191) NULL DEFAULT NULL AFTER `vendor`,
    ADD COLUMN `product_norm` VARCHAR(191) NULL DEFAULT NULL AFTER `product`,
    ADD INDEX `idx_vadv_prod_norm` (`vendor_norm`, `product_norm`);
```

*(Hinweis: Alle `ALTER TABLE`-Statements in MySQL nutzen idempotente `information_schema`-Guards analog Migration `077`, PostgreSQL nutzt `ADD COLUMN IF NOT EXISTS`, MS SQL Server prüft `COL_LENGTH(...) IS NULL` und nutzt `ON DELETE SET NULL` ohne kaskadierende Mehrfachpfade. Ein idempotenter `UPDATE`-Backfill füllt `vendor_norm`/`product_norm` bestehender Datensätze direkt bei Migration.)*

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `VulnerabilityExclusionMatchScope`: `VENDOR` (`vendor`), `VENDOR_PRODUCT` (`vendor_product`), `PRODUCT` (`product`), `CPE_PREFIX` (`cpe_prefix`), `PURL_PREFIX` (`purl_prefix`), `ECOSYSTEM` (`ecosystem`) – jeweils mit DE/EN-Übersetzung über `lang/{de,en}/enums.php`.
* **Models (`App\Models\*`):**
  * `VulnerabilityExclusionRule`: Abbildung aller Felder inkl. abgeleiteter Domänenmethoden `isExpired(DateTimeImmutable $nowUtc)`, `isReviewDueSoon(DateTimeImmutable $nowUtc, int $windowDays = 14)` und `isEffectivelyActive(DateTimeImmutable $nowUtc)` (fail-closed: `isActive && !$this->isExpired($nowUtc)`).
  * Erweiterung `VulnerabilityAdvisory`: optionales Feld `public ?int $exclusionRuleId = null` (und optional `exclusionRuleName`).
  * Erweiterung `VulnerabilityAdvisoryProduct`: optionale Felder `vendorNorm`, `productNorm`.
* **Hilfsklasse (`App\Services\Vulnerability\*`):**
  * `VulnerabilityProductNormalizer`: deterministische Normalisierung von Hersteller-/Produktnamen (Lowercase, `_`/`-`/Mehrfach-Leerzeichen → Einzel-Leerzeichen, führende/abschließende Satzzeichen bereinigen, OSV-`ecosystem` als Vendor-Fallback bei fehlendem `vendor`) sowie heuristische Extraktion von `(vendor, product)` aus strukturierten CERT-Bund-RSS-Titeln (Muster `^([^:]{2,80}):\s+...` unter Ausschluss reiner Präfixe wie `CB-K...`/`WID-SEC-...`).
* **Data Transfer Objects (`App\DTOs\Vulnerability\*`, `readonly class`):**
  * `AdvisoryTriageFilterDto`: `triageStatus`, `sourceType`, `severity`, `matchFilter` (`all` | `with_matches` | `without_matches`), `onlyKev`, `vendorNorm`, `productNorm`, `unmappedOnly`, `search`, `viewMode` (`grouped` | `list` | `exclusions`), `page`, `perPage`.
  * `AdvisoryProductGroupDto`: `vendorNorm`, `vendorDisplay`, `productNorm`, `productDisplay`, `advisoryCount`, `kevCount`, `matchedCount`, `unmatchedCount`, `maxSeverity`, `coveredByExclusionRuleId`.
  * `AdvisoryVendorGroupDto`: `vendorNorm`, `vendorDisplay`, `isUnmappedBucket`, `advisoryCount`, `kevCount`, `matchedCount`, `unmatchedCount`, `maxSeverity`, `coveredByExclusionRuleId`, `products` (`list<AdvisoryProductGroupDto>`).
  * `BulkTriageAdvisoriesDto`: Zielstatus (`not_affected` | `monitoring` | `pending`), `rationale`, Auswahlmodus (`advisoryIds` ODER `vendorNorm` + optional `productNorm` ODER `unmappedOnly`), `includeMultiProduct` (`bool`, Default `false`), `createExclusionRule` (`bool`, Default `false`), `exclusionRuleName`, `reviewIntervalDays`, `reviewDueAt`.
  * `BulkTriageResultDto`: `updatedCount`, `skippedWithMatchesCount`, `skippedMultiProductCount`, `createdExclusionRuleId`, `targetStatus`.
  * `SaveVulnerabilityExclusionRuleDto`: `id`, `name`, `matchScope`, `vendor`, `product`, `cpePrefix`, `purlPrefix`, `ecosystem`, `rationale`, `reviewIntervalDays`, `reviewDueAt`, `isActive`.
* **Repositories (`App\Repositories\*`):**
  * `VulnerabilityExclusionRuleRepository`: CRUD, `findAll()`, `findEffectivelyActive(DateTimeImmutable $nowUtc)`, `findDueOrExpired(DateTimeImmutable $nowUtc, int $windowDays = 14)`, `confirmReview(...)`, `markReminderSent(...)`, `countAppliedAdvisoriesByRuleIds(...)`.
  * Erweiterung `VulnerabilityAdvisoryRepository`:
    * `replaceProducts()`: speichert stets `vendor_norm` und `product_norm` via `VulnerabilityProductNormalizer`.
    * `searchByFilter(AdvisoryTriageFilterDto $filter)`: unterstützt `sourceType`, `severity`, `matchFilter` (`with_matches` / `without_matches`), `vendorNorm`, `productNorm`, `unmappedOnly`, `onlyKev`, `search` (portables `LIKE ... ESCAPE '!'`) und Paginierung.
    * `groupByVendorAndProduct(AdvisoryTriageFilterDto $filter)`: aggregiert alle passenden Advisories nach `vendor_norm` und `product_norm` inkl. Sammelgruppe *„Ohne Produktzuordnung“*, KEV- und Bestandstreffer-Zählern (Multi-DBMS-kompatibel ohne Dialekt-Lock-in).
    * `findIdsByGroup(...)`: ermittelt Kandidaten-IDs für Gruppen-Bulk-Triage inkl. Information über `pending_matches_count` und Anzahl unterschiedlicher Produkte je Advisory.
    * `bulkUpdateTriage(array $advisoryIds, VulnerabilityAdvisoryTriageStatus $status, string $rationale, ?int $actorUserId, ?int $exclusionRuleId, DateTimeImmutable $nowUtc)`: performantes Batch-Update mit eindeutigen PDO-Parametern (Chunked bei großen Mengen).
  * Fix in `VulnerabilityFeedRepository::updateMatchStatusesForAdvisory()`: aktualisiert alle Matches des Advisories (nicht nur `WHERE status = 'pending'`), sodass auch ein nachträglicher Statuswechsel (`affected` ↔ `not_affected` ↔ `pending`/`monitoring`) den Match-Status konsistent mitführt.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service `App\Services\VulnerabilityExclusionService`:**
  * **Regel-Governance:** Erzwingt beim Anlegen/Bearbeiten Pflichtbegründung (mindestens 10 Zeichen), mindestens ein eindeutiges Match-Kriterium passend zu `match_scope` sowie ein gültiges künftiges Prüfdatum (`review_due_at`, Standard: `now + review_interval_days` mit Default 365 Tagen, max. 730 Tage).
  * **Fail-Closed-Auswertung (`evaluateAdvisoryAgainstActiveRules(int $advisoryId)`):**
    1. Lädt ausschließlich effektiv aktive, **nicht abgelaufene** Regeln (`is_active = 1 AND review_due_at >= nowUtc`).
    2. Prüft nur Advisories im Status `pending`.
    3. **Bestandstreffer-Schutz (Fail-Safe):** Hat das Advisory mindestens einen Eintrag in `vulnerability_advisory_matches` (CMDB-SBOM, CPE, PURL, SAM-Lizenz, CMDB-Attribut oder Watchlist), wird es **niemals** automatisch ausgeschlossen.
    4. **Multi-Produkt-Invariante:** Besitzt das Advisory `N >= 1` Produkte, wird es **nur** automatisch auf `not_affected` gesetzt, wenn **jedes einzelne** Produkt des Advisories durch mindestens eine effektiv aktive Ausschlussregel abgedeckt ist. Advisories ohne Produkte werden nicht durch Produkt-/Herstellerregeln auto-ausgeschlossen.
    5. **CISA KEV:** Greift bewusst auch auf CISA KEV, sofern die Fail-Safe-Bedingungen (0 Bestandstreffer, 100 % Produktabdeckung, nicht abgelaufene Regel) vollständig erfüllt sind.
    6. Speichert eine standardisierte, prüfsichere Begründung (`Automatischer Ausschluss (Regel „{name}“): {rationale}`), setzt `exclusion_rule_id`, `triage_status = 'not_affected'`, `triaged_at` und aktualisiert keine Matches (da 0 vorhanden).
  * **Periodische Prüfung (`confirmReview(int $ruleId, int $actorUserId, ?int $extendDays, ?string $customDueDate, ?string $note)`):** Aktualisiert `last_reviewed_at`, `last_reviewed_by_user_id`, setzt neues `review_due_at`, leert `reminder_sent_at`, reaktiviert eine pausierte Regel und schreibt einen Audit-Eintrag (`vulnerability_exclusion_rule_reviewed`).
  * **Rückwirkende Anwendung (`applyRuleToPendingAdvisories(int $ruleId, int $actorUserId)`):** Wendet eine aktive, nicht abgelaufene Regel auf alle aktuell offenen (`pending`) Advisories an – unter denselben Fail-Safe- und Multi-Produkt-Invarianten – und schreibt **einen konsolidierten Audit-Eintrag**.
* **Erweiterung `App\Services\VulnerabilityTriageService`:**
  * Neue Methode `bulkTriage(BulkTriageAdvisoriesDto $dto, int $actorUserId): BulkTriageResultDto`:
    * Unterstützt Zielstatus `not_affected` (Pflichtbegründung ≥ 10 Zeichen), `monitoring` und `pending`.
    * Überspringt bei `not_affected` standardmäßig alle Advisories mit vorhandenen Bestandstreffern (`skippedWithMatchesCount`).
    * Überspringt bei Gruppen-Bulk (`vendor`/`vendor_product`) auf `not_affected` standardmäßig Multi-Produkt-Advisories, die weitere nicht ausgewählte Produkte betreffen (`skippedMultiProductCount`), sofern `includeMultiProduct` nicht explizit vom Bearbeiter bestätigt wurde.
    * Legt bei `createExclusionRule === true` in derselben Transaktion die zugehörige `VulnerabilityExclusionRule` an und verknüpft `exclusion_rule_id` an den aktualisierten Advisories.
    * Protokolliert **genau einen konsolidierten Audit-Eintrag** (`entity_type = 'vulnerability_advisory_bulk'`, `action = 'vulnerability_advisory_bulk_triaged'`) mit Zielstatus, Auswahlkriterium (Vendor/Produkt/IDs), Begründung, `updated_count`, `skipped_with_matches`, `skipped_multi_product`, `exclusion_rule_id` und Stichprobe/ID-Liste (kein Flooding von `audit_logs` bei 500+ Einträgen).
  * Fix in `triageAdvisory()`: Aktualisiert `vulnerability_advisory_matches.status` nun auch bei erneutem Statuswechsel inkl. Rücksetzung auf `pending` bei Wechsel zu `pending`/`monitoring`.
* **Integration in `App\Services\VulnerabilityFeedSyncService`:**
  * In `persistAndCorrelateAdvisories()` wird nach `advisoryRepository->upsert()` und `correlationService->correlateAdvisory()` unmittelbar `exclusionService->evaluateAdvisoryAgainstActiveRules()` für neu angelegte bzw. noch offene Advisories aufgerufen; ein konsolidierter Audit-Eintrag (`vulnerability_exclusion_auto_applied`) protokolliert pro Feed-Sync-Lauf die automatisch ausgeschlossenen Advisories.
* **Integration in `App\Services\VulnerabilitySlaService` (`cli/cron_vulnerability_sla_check.php` / `bin/worker.php vuln:sla`):**
  * Prüft Ausschlussregeln, deren `review_due_at` innerhalb der nächsten 14 Tage liegt oder überschritten ist, setzt `reminder_sent_at` (idempotent, einmal pro Prüfzyklus) und versendet eine Erinnerungs-Benachrichtigung an `vulnerability.triage`-Berechtigte (`NotificationEvent::VULNERABILITY_EXCEPTION_EXPIRING` oder dedizierter Reminder-Dispatch).
* **Integration in `App\Services\VulnerabilityReportingService` & `VulnerabilityPdfReportService`:**
  * Weist im Security-Cockpit und im Compliance-PDF zusätzlich aktive/fällige/abgelaufene Ausschlussregeln sowie den Anteil automatisch vs. manuell als „Nicht betroffen“ geprüfter Advisories aus.
* **Integration in `App\Services\Vulnerability\CertBundRssFeedAdapter`:**
  * Extrahiert über `VulnerabilityProductNormalizer::extractFromCertBundTitle()` best-effort Hersteller-/Produkt-Einträge für die Gruppierung (ohne falsche Treffer bei allgemeinen Hinweistiteln).

---

## 6. Controller, Views & Frontend-Interaktion

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md) (keine Inline-Skripte/-Styles/`on*=`, keine `#hex`-Farben, keine nativen Dialoge, max. ein `.btn-primary` pro Formular, 100 % DE/EN-i18n):

* **Web-Controller (`App\Controllers\VulnerabilityController`) & Routen (`app/Config/routes.php`):**
  * `GET /vulnerabilities/triage` (`triageInbox`, `can:vulnerability.view,vulnerability.triage,vulnerability.view_all`):
    * Unterstützt Ansichts-Tabs `?view=grouped` (Standard bei `triage_status=pending` oder explizit gewählt), `?view=list` und `?view=exclusions`.
    * Filter: `q`, `triage_status`, `source_type`, `severity`, `match_filter` (`all`, `with_matches`, `without_matches`), `only_kev`, `vendor`, `product`, `unmapped`, `page`, `per_page` (`25|50|100`).
  * `POST /vulnerabilities/triage/bulk` (`bulkTriageAdvisories`, `can:vulnerability.triage`): Führt Gruppen- oder Mehrfachauswahl-Bulk-Triage inkl. optionaler Ausschlussregel-Erstellung aus.
  * `POST /vulnerabilities/triage/exclusions` (`saveExclusionRule`, `can:vulnerability.triage`): Legt eine Ausschlussregel an oder bearbeitet sie.
  * `POST /vulnerabilities/triage/exclusions/{id}/review` (`reviewExclusionRule`, `can:vulnerability.triage`): 1-Klick-Bestätigung & Verlängerung der Prüfungsfrist.
  * `POST /vulnerabilities/triage/exclusions/{id}/apply` (`applyExclusionRule`, `can:vulnerability.triage`): Rückwirkende Anwendung auf aktuell offene Advisories.
  * `POST /vulnerabilities/triage/exclusions/{id}/delete` (`deleteExclusionRule`, `can:vulnerability.triage`): Löschen einer Ausschlussregel (setzt `exclusion_rule_id = NULL` an historischen Advisories, bewahrt deren `triage_status` und Begründung).
* **Views:**
  * `views/vulnerabilities/triage.php`:
    * Seiten-Aktionsleiste mit Zähler-Badges, Warnbanner bei bald fälligen oder abgelaufenen (pausierten) Ausschlussregeln sowie 3-Tab-Umschalter (**Nach Hersteller/Produkt gruppiert**, **Einzelliste**, **Ausschlussregeln (N)**).
    * Kompakte Filterleiste (`.card.filter-card` & `.filter-bar`) mit Suche, Status, Quelle, Schweregrad, Bestandstreffer-Filter, KEV-Checkbox und Seitengröße.
    * **Tab „Gruppiert“:** Aufklappbare Hersteller-Karten (`<details>`) mit Gesamtzahl, KEV-Badge, Bestandstreffer-Badge, Status-Badge für bestehende Ausschlussregel sowie Direktaktionen (**Alle dieses Herstellers als „Nicht betroffen“** / **Einzelliste öffnen**); aufgeklappt die Produkt-Tabelle darunter mit denselben Zählern und Direktaktion je Produkt (**Produkt als „Nicht betroffen“** / **Beobachten** / **Anzeigen**). Ganz unten die Sammelgruppe *„Ohne Produktzuordnung“*.
    * **Tab „Einzelliste“:** Tabelle mit Checkbox-Auswahl (*Alle auf Seite auswählen*), Spalte *Hersteller / Produkt*, kompakter Bulk-Aktionsleiste (Status, Begründung, Anwenden) sowie sauberer Paginierungsleiste (*Zurück / Seite X von Y / Weiter*).
    * **Tab „Ausschlussregeln“:** Übersicht aller Regeln mit Status-Badge (*Aktiv*, *Prüfung bald fällig*, *Abgelaufen – pausiert*, *Deaktiviert*), Anzahl ausgeschlossener Advisories, 1-Klick-Buttons (**Prüfung bestätigen & verlängern**, **Auf offene anwenden**, **Bearbeiten**, **Löschen**) sowie Anlegen-/Bearbeiten-Formular.
    * **Einheitliches `.app-modal-overlay`-Modal** für Gruppen-Bulk-Triage (Status, BSI-/NIS2-Begründung mit Vorlage-Vorschlag, Warnhinweis über geschützte Treffer/Multi-Produkt-Advisories, Checkbox *„Dauerhafte Ausschlussregel anlegen“* + Prüfintervall).
  * `views/vulnerabilities/advisory_show.php`: Deutlicher Pflichtfeld-Hinweis (mind. 10 Zeichen) bei Auswahl von `not_affected` sowie Anzeige der angewendeten Ausschlussregel (falls vorhanden).
  * `views/vulnerabilities/show.php`: Ausblenden von `risk_accepted` und `false_positive` aus dem direkten Status-Dropdown (Verweis auf das 4-Augen-Ausnahme-Modal bleibt erhalten).
  * `views/admin/vulnerabilities/index.php`: Kompakter Querverweis im Feed-Tab auf die Ausschlussregeln unter `/vulnerabilities/triage?view=exclusions`.
* **ES6-Frontend (`public/assets/js/modules/vulnerability.js` & `public/assets/js/app.js`):**
  * Initialisierung über DOM-Marker (`#vulnerability-triage-root`, `#vulnerability-advisory-root`, `[data-vuln-scanner-form="true"]`).
  * Steuerung von Gruppen-Bulk-Modal-Prefill (Vendor/Produkt/Zähler/Standardbegründung), Checkbox-Mehrfachauswahl + Zähler in der Einzelliste, dynamischem `required`/`minlength="10"`-Hinweis bei Wahl von `not_affected` sowie Ein-/Ausblenden der Ausschlussregel-Optionen im Bulk-Modal.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle schreibenden Endpunkte (`/vulnerabilities/triage/bulk`, `/vulnerabilities/triage/exclusions*`) erzwingen `AuthMiddleware`, `CsrfMiddleware`, `RevisorReadOnlyMiddleware`, `can:vulnerability.triage` und `module:vulnerability_management`; keinerlei `user_id = 1`- oder Admin-Fallbacks.
- [x] **Fail-Closed Ausschluss-Governance:** Abgelaufene Ausschlussregeln (`review_due_at < now`) pausieren serverseitig automatisch für neue Feed-Imports und rückwirkende Läufe; Advisories mit CMDB-/SBOM-/SAM-/Watchlist-Treffern werden strikt geschützt; Multi-Produkt-Advisories werden automatisch nur bei 100 %-Abdeckung aller Produkte ausgeschlossen.
- [x] **SQL- & Multi-DBMS-Sicherheit:** Alle Gruppierungs-, Filter- und Batch-Update-Abfragen nutzen vorbereitete Statements mit eindeutigen benannten PDO-Parametern (`ATTR_EMULATE_PREPARES=false`), portables `LIKE ... ESCAPE '!'` und Spalten-Allowlists ohne Dialekt-Lock-in.
- [x] **XSS, CSP & GUI-Richtlinien:** Sämtliche Ausgaben in Views werden über `e()` escaped, alle Texte laufen über `lang/{de,en}/vulnerabilities.php` & `enums.php` (100 % Parität, informelle Du-Ansprache), keinerlei `<script>`/`<style>`/`on*=` in Views, keine nativen Browser-Dialoge.
- [x] **Revisionssicherheit (BSI / ISO 27001 / NIS2):** Jede Regelanlage, -änderung, -prüfung/Verlängerung, -löschung, jede Bulk-Triage (konsolidiert) und jeder automatische Ausschlusslauf im Feed-Sync wird atomar im Append-Only-`audit_logs` protokolliert; ausgeschlossene Advisories bleiben samt Begründung und Regelreferenz dauerhaft im System erhalten.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Multi-DBMS-Migration `081_create_vulnerability_exclusion_rules.sql` synchron für MySQL/MariaDB, PostgreSQL und MS SQL Server sowie in `DatabaseMigrationService::TRANSFER_ORDER` gepflegt.
- [x] Keine Superglobals außerhalb der Controller-Schicht; strikte Einhaltung von `docs/gui_guidelines.md` und `.agents/rules/security_guidelines.md`.
- [x] Neue Unit-Test-Suite `tests/Unit/VulnerabilityBulkTriageAndExclusionsTest.php` prüft u. a.:
  1. Normalisierung (`Microsoft` ↔ `microsoft`, `Windows 10` ↔ `windows_10`, OSV-Ökosystem-Fallback, CERT-Bund-RSS-Titel-Extraktion).
  2. Zweistufige Vendor → Product-Gruppierung inkl. KEV-/Treffer-Zählern und *„Ohne Produktzuordnung“*.
  3. Bulk-Triage (`not_affected`, `monitoring`, `pending`) inkl. Pflichtbegründung ≥ 10 Zeichen, Fail-Safe-Überspringen bei CMDB-/Watchlist-Treffer, Multi-Produkt-Schutz (Default-Skip vs. expliziter Override) sowie konsolidiertem `audit_logs`-Eintrag.
  4. Ausschlussregeln bei Feed-Ingest (inkl. CISA KEV bei 0 Treffern), Durchbruch bei vorhandenem CMDB-/SBOM-Treffer, Multi-Produkt-All-Covered-Invariante, Fail-Closed-Pause nach Ablauf von `review_due_at`, 1-Klick-Verlängerung (`confirmReview`) und 14-Tage-Reminder im SLA-Check.
  5. Begleit-Fixes: Match-Status-Konsistenz bei wiederholtem Statuswechsel (`affected` → `not_affected` → `pending`), Render-Smoke-Test aller neuen Triage-Ansichten (`grouped`, `list`, `exclusions`) und Ausblendung von `risk_accepted`/`false_positive` im direkten Finding-Status-Dropdown.
- [x] Vollständige Synchronisation von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/USER_MANUAL.md`, `docs/modules/user/16_vulnerability_management.md`, `docs/modules/admin/16_vulnerability_management.md` (DE & EN, frei von internen F-/ADR-IDs), `docs/roadmap.md`, `docs/FolderTree.md`, `lang/{de,en}/` und `CHANGELOG.md`.
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler bestanden.
