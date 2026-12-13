# [F-088] Watchlist-Trockenlauf & Bestands-Vorschläge, manuelle Komponenten-Rekorrelation, 4AP-Ausnahme-Verlängerung & Maßnahmen-Vorlagen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM / SAM), Continual Improvement
* **Verwandte Features:** F-081, F-082, F-085, F-086, F-087

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im laufenden Sicherheitsbetrieb lassen sich Qualität, Geschwindigkeit und Nachvollziehbarkeit von Watchlists, SBOM-Pflege und 4-Augen-Ausnahmen mit vier gezielten Ergonomie- und Governance-Bausteinen deutlich steigern:
1. **Watchlist-Trockenlauf (Dry-Run):** Beim Anlegen oder Ändern einer Produkt-Watchlist unter `/admin/vulnerabilities?tab=watchlists` ist erst *nach* dem Speichern sichtbar, wie viele Advisories getroffen werden. Ein zu breites Muster (z. B. `microsoft` im Hersteller-Feld) kann versehentlich hunderte geschlossene Advisories wiedereröffnen.
2. **Watchlist-Vorschläge aus CMDB / SBOM / SAM:** Administratoren müssen bislang manuell aus dem Kopf zusammensuchen, welche kritischen Produkte überhaupt im Unternehmen eingesetzt werden.
3. **Sofort-Rekorrelation bei manueller Komponentenpflege:** Während ein JSON-SBOM-Upload unter `/cmdb/{id}` seit `F-086` sofort das betroffene CI gegen alle Advisories abgleicht, warten manuell ergänzte oder entfernte Software-Komponenten (`addManualComponent` / `deleteComponent`) bisher auf den nächsten täglichen Vollabgleich.
4. **1-Klick-Verlängerung ablaufender 4AP-Ausnahmen & Maßnahmen-Vorlagen:** Läuft eine befristete Risikoakzeptanz bald ab, muss sie bisher komplett neu abgetippt werden – ohne maschinelle Verknüpfung zur Vorgänger-Ausnahme. Zudem wiederholen sich typische kompensierende Maßnahmen (*WAF Virtual Patching*, *Isoliertes OT-VLAN*, *IP-Allowlist*) ständig.

### User Stories
* **Als Administrator (`vulnerability.settings.manage`)** möchte ich im Watchlist-Formular vor dem Speichern per **„Treffer testen (Vorschau)“** (Live-JSON ohne Seitenreload) sehen, wie viele offene, geschlossene (*würden wiedereröffnet!*) und bestätigte Advisories das Muster trifft, ob aktive Ausschlussregeln in Konflikt geraten würden und bis zu 10 konkrete Beispiel-Advisories prüfen können.
* **Als Administrator** möchte ich eine automatische Vorschlagsliste der häufigsten im Bestand (`ci_software_components`, `software_licenses`, CMDB) erfassten Produkte ohne bestehende Watchlist sehen und per 1-Klick das Watchlist-Formular vorbefüllen können.
* **Als Systemverantwortlicher / CMDB-Bearbeiter** möchte ich, dass auch beim manuellen Hinzufügen oder Löschen einer einzelnen Software-Komponente auf `/cmdb/{id}` unmittelbar der gezielte 1-CI-Bestandsabgleich (inkl. Stale-Match-Cleanup) läuft.
* **Als Security-Bearbeiter (`vulnerability.exception.request`)** möchte ich eine genehmigte oder bald ablaufende Ausnahme mit 1 Klick zur **Verlängerung** beantragen können – dabei bleibt die bisherige Ausnahme bis zur 4AP-Freigabe des Folgeantrags nahtlos aktiv und wird erst bei Genehmigung revisionssicher über `renewed_from_exception_id` abgelöst.
* **Als Security-Bearbeiter** möchte ich im Ausnahme-Modal (Einzel- und Bulk-Ausnahme) über ein Dropdown bewährte, vom Admin gepflegte **Vorlagen für kompensierende Maßnahmen** einfügen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Permission-Slugs eingeführt:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Watchlist-Dry-Run, Bestands-Vorschläge sowie CRUD für Maßnahmen-Vorlagen unter `/admin/vulnerabilities?tab=mitigations` | `vulnerability.settings.manage`, `vulnerability.exception.request`, `vulnerability.exception.approve` |
| **Teamlead / ISB** | 1-Klick-Ausnahme-Verlängerung beantragen/entscheiden (strikte 4AP-Selbstfreigabesperre) und Maßnahmen-Vorlagen im Modal einfügen | `vulnerability.exception.request`, `vulnerability.exception.approve`, `vulnerability.triage` |
| **Agent** | Ausnahme-Verlängerung beantragen & Vorlagen einfügen bei `vulnerability.exception.request`; manuelle CMDB-Komponentenpflege löst 1-CI-Abgleich automatisch aus | `vulnerability.exception.request`, `cmdb.edit` |
| **Approver** | Prüft und entscheidet 4AP-Verlängerungsanträge (mit sichtbarer Historie zur Vorgänger-Ausnahme) | `vulnerability.exception.approve` |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Strikt lesender Zugriff auf Verlängerungsketten, Maßnahmen-Vorlagen und Audit-Trail | `vulnerability.view`, `vulnerability.view_all` |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `083_create_vulnerability_mitigation_templates_and_renewals.sql` – synchron für `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/` sowie in `DatabaseMigrationService::TRANSFER_ORDER`:

```sql
-- 1. Wiederverwendbare Vorlagen für kompensierende Maßnahmen & Ausnahmebegründungen
CREATE TABLE IF NOT EXISTS `vulnerability_mitigation_templates` (
    `id`                        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`                      VARCHAR(150) NOT NULL,
    `category`                  VARCHAR(64) NOT NULL DEFAULT 'technical', -- technical | network | organizational | detection
    `default_exception_type`    VARCHAR(32) NOT NULL DEFAULT 'compensating_control',
    `compensating_controls`     TEXT NOT NULL,
    `justification_template`    TEXT NULL,
    `is_active`                 TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order`                INT NOT NULL DEFAULT 100,
    `created_by_user_id`        INT UNSIGNED NULL DEFAULT NULL,
    `created_at`                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_vmit_tpl_active` (`is_active`, `sort_order`),
    CONSTRAINT `fk_vmit_tpl_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Best-Practice-Standardvorlagen (idempotent)
INSERT INTO `vulnerability_mitigation_templates`
    (`name`, `category`, `default_exception_type`, `compensating_controls`, `justification_template`, `is_active`, `sort_order`)
SELECT 'WAF Virtual Patching aktiv', 'network', 'compensating_control',
       'Web Application Firewall (WAF) blockiert das bekannte Exploit-Muster im Blocking-Modus; Regel-ID und Wirksamkeit wurden verifiziert.',
       'Hersteller-Patch erfordert Wartungsfenster; Angriffspfad ist zwischenzeitlich durch WAF Virtual Patching wirksam abgedeckt.', 1, 10
WHERE NOT EXISTS (SELECT 1 FROM `vulnerability_mitigation_templates` WHERE `name` = 'WAF Virtual Patching aktiv');
-- (analog: Isoliertes OT-/Management-VLAN, IP-Allowlist & MFA-Zwang, Betroffener Dienst/Modul deaktiviert)

-- 2. Revisionssichere Verlängerungskette an vulnerability_exceptions
ALTER TABLE `vulnerability_exceptions`
    ADD COLUMN `renewed_from_exception_id` INT UNSIGNED NULL DEFAULT NULL AFTER `finding_id`,
    ADD COLUMN `superseded_by_exception_id` INT UNSIGNED NULL DEFAULT NULL AFTER `renewed_from_exception_id`,
    ADD INDEX `idx_vexc_renewed_from` (`renewed_from_exception_id`),
    ADD CONSTRAINT `fk_vexc_renewed_from` FOREIGN KEY (`renewed_from_exception_id`) REFERENCES `vulnerability_exceptions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_vexc_superseded_by` FOREIGN KEY (`superseded_by_exception_id`) REFERENCES `vulnerability_exceptions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
```

*Hinweis Multi-DBMS:* SQL Server nutzt `ON DELETE NO ACTION ON UPDATE NO ACTION` auf Self-Referencing-FKs und `users`-FKs (vermeidet Msg 1785).

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

* **Models (`App\Models\*`):**
  * Neu: `VulnerabilityMitigationTemplate` (reines `readonly` Fachmodell).
  * Erweitert: `VulnerabilityException` (`?int $renewedFromExceptionId`, `?int $supersededByExceptionId`, Hilfsmethode `isRenewal(): bool`).
* **DTOs (`App\DTOs\Vulnerability\*`, `readonly class`):**
  * `WatchlistPreviewResultDto` (`int $totalMatched`, `int $pendingMatched`, `int $closedWouldReopen`, `int $affectedMatched`, `list<string> $conflictingExclusionRuleNames`, `list<array{id: int, advisory_key: string, cve_id: ?string, title: string, severity: string, triage_status: string, matched_term: string}> $sampleAdvisories`).
  * `WatchlistSuggestionDto` (`string $source` [`sbom`|`sam`|`cmdb`], `?string $vendor`, `string $product`, `?string $cpePrefix`, `?string $purlPrefix`, `int $assetCount`).
  * `SaveVulnerabilityMitigationTemplateDto` (`?int $id`, `string $name`, `string $category`, `VulnerabilityExceptionType $defaultExceptionType`, `string $compensatingControls`, `?string $justificationTemplate`, `bool $isActive`, `int $sortOrder`).
  * Erweitert: `RequestVulnerabilityExceptionDto` um `?int $renewedFromExceptionId = null`.
* **Repositories:**
  * Neu: `VulnerabilityMitigationTemplateRepository` (`findAll()`, `findActive()`, `findById()`, `save()`, `delete()`).
  * Erweitert: `VulnerabilityExceptionRepository` (Speicherung `renewed_from_exception_id`, `markSuperseded(int $oldId, int $newId, DateTimeImmutable $nowUtc)`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`VulnerabilityCorrelationService`:**
  * Neu: `previewWatchlist(SaveVulnerabilityWatchlistDto $draft): WatchlistPreviewResultDto` – rein lesender In-Memory-Trockenlauf über alle Advisories (keine DB-Schreibzugriffe, keine Audit-Mutation, identische Matching-Regeln wie im Echtlauf!) inkl. Erkennung, wie viele `not_affected`-Advisories wiedereröffnet würden und welche aktiven F-085-Ausschlussregeln in Konflikt gerieten.
  * Neu: `suggestWatchlistsFromInventory(int $limit = 15): list<WatchlistSuggestionDto>` – aggregiert die häufigsten Produkte/Lizenzen aus `ci_software_components` (aktiver CIs) und `software_licenses`, filtert bereits durch bestehende aktive Watchlists abgedeckte Einträge heraus und liefert direkt nutzbare Vorschläge (inkl. CPE-/PURL-Präfix).
* **`SbomImportService`:**
  * `addManualComponent()` und `deleteComponent()` lösen nach erfolgreichem `commit()` unmittelbar den gezielten 1-CI-Abgleich (`recorrelate(scope: CI, scopeEntityId: $ciId, triggerMode: 'sbom_manual', cleanupStalePendingMatches: true)`) aus – fehlende Sicherheits-Treffer erscheinen sofort und entfernte Komponenten bereinigen veraltete `pending`-Matches.
* **`VulnerabilityExceptionService`:**
  * `requestException()` validiert bei gesetztem `renewedFromExceptionId`, dass die Vorgänger-Ausnahme zum selben Finding gehört, `approved` ist und noch nicht durch eine andere genehmigte Ausnahme abgelöst wurde. Die bisherige Ausnahme bleibt während der 4AP-Prüfung **unverändert aktiv** (lückenlose SLA-Pause!).
  * `decideException()`: Bei Genehmigung eines Verlängerungsantrags wird innerhalb derselben Transaktion die Vorgänger-Ausnahme über `markSuperseded()` revisionssicher als abgelöst markiert (kein doppelter aktiver Ausnahme-Datensatz) und der Audit-Trail dokumentiert die vollständige Kette (`renewed_from_exception_id`, `superseded_by_exception_id`).
* **Neuer Service: `App\Services\VulnerabilityMitigationTemplateService`:**
  * Transaktionales CRUD + Audit-Logging (`vulnerability_mitigation_template_created`/`updated`/`deleted`).

---

## 6. Controller, Views, API & Frontend

* **Neue Routen (`app/Config/routes.php`):**
  * `POST /api/admin/vulnerabilities/watchlists/preview` (`can:vulnerability.settings.manage`, `module:vulnerability_management`) → `VulnerabilityApiController::previewWatchlist()` (JSON-Envelope, CSRF-geschützt, `RateLimiter`).
  * `POST /admin/vulnerabilities/mitigations` & `POST /admin/vulnerabilities/mitigations/{id}/delete` (`can:vulnerability.settings.manage`, `module:vulnerability_management`) → `VulnerabilityAdminController`.
* **UI-Erweiterungen (streng nach `docs/gui_guidelines.md`, 0 Inline-JS):**
  * **`views/admin/vulnerabilities/index.php`:**
    * Im Tab *„Produkt-Watchlists“*: Button **„Treffer testen (Vorschau)“** direkt neben *Speichern* + Live-Ergebnisbox (Zähler für offen / würden wiedereröffnet / bestätigt / Regelkonflikte + Beispieltabelle) sowie einklappbare Karte **„Vorschläge aus CMDB / SBOM / SAM“** mit 1-Klick-Button *„In Formular übernehmen“*.
    * Neuer 6. Admin-Tab **„Maßnahmen-Vorlagen“** (`?tab=mitigations`) mit Tabelle, Bearbeiten-Modus und Formular.
  * **`views/vulnerabilities/exceptions.php` & `views/vulnerabilities/show.php`:**
    * An genehmigten Ausnahmen (insb. bald ablaufenden) erscheint für Benutzer mit `vulnerability.exception.request` der 1-Klick-Button **„Verlängerung beantragen“** (öffnet das Ausnahme-Modal vorausgefüllt mit Ausnahmetyp, Begründung, kompensierenden Maßnahmen und `renewed_from_exception_id`).
    * Im Ausnahme-Modal (Einzel- und Bulk-Modal) ein Dropdown **„Maßnahmen-Vorlage einfügen“**, das über `public/assets/js/modules/vulnerability.js` die Felder `compensating_controls` und optional `justification` befüllt.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Rein lesender Dry-Run & Rate-Limiting:** `POST /api/admin/vulnerabilities/watchlists/preview` schreibt keinerlei Daten, prüft CSRF + `vulnerability.settings.manage` und nutzt `RateLimiter`.
- [x] **4AP-Strenge bei Verlängerungen:** Auch eine Verlängerung erzwingt strikt `approverUserId !== requestedByUserId`, atomares `WHERE status = 'pending'`-Update und Laufzeit-Deckelung (`max_risk_acceptance_days`).
- [x] **XSS & DOM-Sicherheit:** Die Live-Vorschau in `vulnerability.js` rendert sämtliche Advisory-Titel/Keys streng über `textContent` / `document.createElement()` (niemals `innerHTML`).
- [x] **Multi-DBMS & i18n:** Migration `083` synchron für MySQL, PgSQL & SQLSrv inkl. `TRANSFER_ORDER`; 100 % DE↔EN-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten Klassen.
- [x] Multi-DBMS-Migration `083` synchron für MySQL, PostgreSQL & SQL Server sowie in `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Unit-Tests (`tests/Unit/VulnerabilityWatchlistPreviewAndRenewalsTest.php`):
  - [x] Watchlist-Dry-Run zählt korrekt offene, geschlossene (Wiedereröffnung), bestätigte Advisories und Ausschlussregel-Konflikte – bei exakt `0` Schreibzugriffen auf Matches/Advisories.
  - [x] Inventar-Vorschlagsliste liefert Top-SBOM-/SAM-Produkte und blendet bereits durch Watchlists abgedeckte Produkte aus.
  - [x] Manuelles Hinzufügen/Löschen einer Software-Komponente in `SbomImportService` löst sofortige 1-CI-Rekorrelation & Stale-Match-Cleanup aus.
  - [x] 4AP-Ausnahme-Verlängerung: Vorgänger-Ausnahme bleibt während `pending` aktiv; Genehmigung durch Zweitprüfer löst Vorgänger atomar ab (`superseded_by_exception_id`); Selbstfreigabe schlägt fehl; Verstoß gegen `max_risk_acceptance_days` wird blockiert.
  - [x] Maßnahmen-Vorlagen CRUD + Audit-Trail + striktes Rendering aller geänderten Views.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
