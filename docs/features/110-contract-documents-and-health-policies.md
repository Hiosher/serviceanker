# [F-110] Vertragsmanagement-Erweiterung: Optionale Kosten, Vertragsdokumente & Contract Health & Policies

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** IT Asset Management (ITAM / SAM), Supplier Management, Service Financial Management, Service Configuration Management (CMDB), Information Security Management
* **Verwandte Features:** [`F-035 (IT-Vertragsmanagement & SAM)`](035-contract-and-license-management-sam.md), [`F-043 (SACM / CMDB Health & Policies)`](043-service-configuration-management-sacm.md), [`F-046 (Anwendungsbeschaffung)`](046-application-procurement-and-onboarding.md), [`F-098 (Storage-Diagnose)`](098-filesystem-hardening-and-storage-diagnostics.md), [`F-101 (Einheitliche Tabellen-Paginierung)`](101-unified-table-pagination.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im laufenden Betrieb des Vertragsmanagements (`/contracts`) zeigen sich drei praxisrelevante Lücken:
1. **Kostenfreie Verträge & Rahmenvereinbarungen:** Viele Verträge (z. B. Rahmenverträge, Open-Source-/Community-Vereinbarungen, reine Datenverarbeitungs- oder Geheimhaltungsverträge) enthalten keine direkten Kosten. Bislang erscheinen Kostenfelder in Formularen, Detailansichten und Listen immer verpflichtend-prominent mit leeren Platzhaltern (`–`).
2. **Fehlende Vertragsdokumente am Vertrag:** Die ursprüngliche F-035-Konzeption sah bereits Dokumentenanhänge vor, setzte sie aber nicht um. Für interne Prüfungen, BSI IT-Grundschutz, ISO 27001 sowie schnelle Klärungen im Alltag (SLA, Kündigungsbedingungen, AVV, Nachträge, Kündigungsbestätigung) müssen Originaldokumente revisionssicher und kategorisiert direkt am Vertrag abgelegt werden können – inklusive automatischer Übernahme relevanter Unterlagen aus einer abgeschlossenen Anwendungsbeschaffung (`F-046`).
3. **Fehlende Vertrags-Governance („Health & Policies“):** Bislang überwacht `/contracts` lediglich Fristampeln und versendet 90/60/30 Tage vor Kündigungsstichtag E-Mails. Kritische Datenqualitäts- und Compliance-Mängel – wie aktive Verträge mit bereits abgelaufenem Enddatum, deaktivierte Vertragsverantwortliche, laufende Verträge auf bereits ausgemusterte (`decommissioned`/`retired`) CMDB-Assets, fehlende Hauptverträge oder fehlende AVVs bei SaaS-Verträgen sowie überbuchte/abgelaufene Lizenzpools – bleiben ohne aktives Regelwerk unentdeckt.

### User Stories
* **Als IT-Einkäufer / Asset Manager** möchte ich pro Vertrag festlegen können, ob der Vertrag Kosten enthält, damit kostenfreie Verträge und Rahmenverträge ohne überflüssige Kostenfelder gepflegt werden und keine falschen Fehlbetragswarnungen erzeugen.
* **Als Vertragsverantwortlicher** möchte ich kategorisierte Vertragsdokumente (Hauptvertrag, Nachtrag, SLA, AVV/Datenschutz, TOMs, Kündigungsbestätigung, Angebot/Preisliste, Sonstiges) sicher hochladen und revisionssicher herunterladen können.
* **Als Beschaffungs-Koordinator** möchte ich, dass bei der Überführung einer genehmigten Anwendungsbeschaffung in einen Vertrag vorhandene Dokumente (AVV, Angebot, TOMs/Zertifikate) automatisch als Vertragsanhänge übernommen werden.
* **Als Teamlead / Compliance-Verantwortlicher** möchte ich unter `/contracts/health` ein konfigurierbares Regelwerk (analog CMDB Health & Policies) betreiben, Standardregeln parametrisieren, eigene Dokument- oder Prüfregeln anlegen und offene Verstöße sowohl zentral als auch direkt am Vertrag sehen.
* **Als Revisor** möchte ich Vertragsdokumente schreibgeschützt herunterladen sowie das Contract-Health-Cockpit (`/contracts/health`) und den vollständigen Audit-Trail einsehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Verträge, Anhänge hochladen/löschen, `/contracts/health` einsehen, Audit ausführen, Regeln anlegen/bearbeiten/löschen. | `contract.policy_manage` |
| **Teamlead / Asset Manager** | Verträge pflegen, Anhänge hochladen (`contract.edit`) & löschen (`contract.manage`/`contract.delete`), `/contracts/health` einsehen, Audit ausführen & Regeln konfigurieren. | `contract.policy_manage` |
| **Agent** | Verträge ansehen/bearbeiten, Anhänge ansehen/herunterladen (`contract.view`) & hochladen (`contract.edit`), `/contracts/health` lesend einsehen (`contract.view`). Kein Löschen von Dokumenten, keine Regel-Änderungen. | – |
| **Approver** | Keine Vertragsrechte (sofern nicht individuell erteilt). | – |
| **Requester** | Kein Zugriff auf Verträge. | – |
| **Revisor** | Revisionssicherer Lesezugriff: Verträge, Dokument-Download (`contract.view`), `/contracts/health` (lesend), Audit-Trail. Keine Schreib-, Upload-, Lösch- oder Audit-Start-Aktionen. | – |

---

## 3. Datenbank-Design & Migrationen

Multi-DBMS-Migration `database/migrations/093_extend_contracts_documents_and_policies.sql` (synchron unter `mysql/`, `pgsql/`, `sqlsrv/` sowie in `DatabaseMigrationService::TRANSFER_ORDER`):

1. **`contracts.has_costs`:** `TINYINT(1)` / `SMALLINT` / `BIT` `NOT NULL DEFAULT 1`. Bestandsdaten-Backfill: Verträge mit `cost_amount IS NULL` werden initial auf `has_costs = 0` gesetzt.
2. **`contract_attachments`:**
   - `id`, `contract_id` (FK → `contracts.id` `ON DELETE CASCADE`), `uploaded_by_user_id` (FK → `users.id` `ON DELETE RESTRICT` / `NO ACTION`), `document_category` (`VARCHAR(50)`), `description` (`VARCHAR(255) NULL`), `original_filename` (`VARCHAR(255)`), `stored_filename` (`VARCHAR(255)`), `mime_type` (`VARCHAR(120)`), `file_size_bytes` (`INT UNSIGNED` / `INTEGER` / `INT`), `sha256_hash` (`CHAR(64)`), `created_at` (`TIMESTAMP` UTC).
   - Indizes auf `(contract_id, created_at)` und `(contract_id, document_category)`.
3. **`contract_policy_rules`:**
   - `id`, `code` (`VARCHAR(64) UNIQUE`), `name` (`VARCHAR(150)`), `description` (`TEXT`), `severity` (`VARCHAR(20)` – `info`, `warning`, `critical`), `filter_contract_type` (`VARCHAR(64) NULL`), `rule_type` (`VARCHAR(64)`), `parameters` (`TEXT` / JSON-String portabel), `is_active` (`TINYINT(1)`/`SMALLINT`/`BIT`), `is_system` (`TINYINT(1)`/`SMALLINT`/`BIT` – schützt vorinstallierte Standardregeln vor Löschung), `created_at`, `updated_at`.
   - Seed der 8 aktiven Standardregeln (`CTR_EXPIRED_ACTIVE`, `CTR_DEADLINE_CRITICAL`, `CTR_INACTIVE_OWNER`, `CTR_MISSING_MAIN_DOC`, `CTR_MISSING_AVV_SAAS`, `CTR_DECOMMISSIONED_CI`, `CTR_MISSING_COST_AMOUNT`, `CTR_STALE_REVIEW`, `CTR_LICENSE_NON_COMPLIANT` – insgesamt 9 aktive Standardregeln).
4. **`contract_policy_violations`:**
   - `id`, `rule_id` (FK → `contract_policy_rules.id` `ON DELETE CASCADE`), `contract_id` (FK → `contracts.id` `ON DELETE CASCADE`), `violation_message` (`VARCHAR(500)`), `detected_at`, `resolved_at` (`NULL`), `UNIQUE (rule_id, contract_id)`.
5. **Berechtigung `contract.policy_manage`** im Modul `contract_and_license_management`, standardmäßig zugewiesen an `admin`, `teamlead` und `asset_manager`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `ContractDocumentCategory`: `MAIN_CONTRACT`, `ADDENDUM`, `SLA`, `AVV_GDPR`, `TOMS_SECURITY`, `TERMINATION_CONFIRMATION`, `OFFER_PRICING`, `OTHER`.
  * `ContractPolicyRuleType`: `EXPIRED_WHILE_ACTIVE`, `CANCELLATION_DEADLINE_APPROACHING`, `INACTIVE_RESPONSIBLE_USER`, `MISSING_DOCUMENT`, `DECOMMISSIONED_ASSET_LINKED`, `MISSING_COST_AMOUNT`, `STALE_CONTRACT_REVIEW`, `LICENSE_NON_COMPLIANT`, `UNLINKED_CONTRACT` *(optional im Regel-Baukasten)*.
  * `ContractPolicySeverity`: `INFO`, `WARNING`, `CRITICAL`.
* **Models (`App\Models\*`):**
  * `Contract` erweitert um `bool $hasCosts = true` und `int $attachmentCount = 0`.
  * `ContractAttachment` (`readonly class`)
  * `ContractPolicyRule` (`readonly class`)
  * `ContractPolicyViolation` (`readonly class`)
* **DTOs (`App\DTOs\Contract\*`, `readonly class`):**
  * `CreateContractDto` & `UpdateContractDto` erweitert um `bool $hasCosts = true`.
  * `UploadContractAttachmentDto`
  * `SaveContractPolicyRuleDto`
  * `EvaluateContractPolicyResultDto`
* **Repositories (`App\Repositories\*`):**
  * `ContractRepository`: Erweiterung um `has_costs`, Kosten-Filter (`?bool $hasCostsFilter = null`), `attachment_count`-Unterabfrage und `findAllForPolicyAudit()`.
  * `ContractAttachmentRepository`: CRUD, Kategorie-Abfragen, physische Dateiliste vor Vertragslöschung.
  * `ContractPolicyRepository`: CRUD für Regeln (inkl. `is_system`-Schutz), Upsert/Resolve von Verstößen je Vertrag und Gesamtbestand, KPI-Aggregationen nach Schweregrad.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Services (`App\Services\*`):**
  * `ContractService`: Erzwingt `costAmount = null` bei `hasCosts === false`, löscht physische Anhänge sauber nach Commit von `deleteContract()`, integriert `ContractPolicyEvaluationService` für sofortige Einzel-Neubewertung (`evaluateContractById`) nach Create/Update/Asset-Link/-Unlink.
  * `ContractAttachmentService`: Sicheres Upload-, Download- und Lösch-Handling unter `storage/contract_attachments/` (`finfo`-Allowlist, 20-MB-Limit, SHA-256, `realpath()`-Containment, atomares Audit-Logging, automatische Einzel-Neubewertung des Vertrags sowie `copyFromProcurementAttachment()` für die Beschaffungs-Übergabe).
  * `ContractPolicyEvaluationService`: Regel-CRUD (inkl. Code-/Parameter-Validierung und `is_system`-Löschschutz), Gesamtaudit (`evaluateAllRules()`) und inkrementelle Einzelvertragsprüfung (`evaluateContract(int $contractId)`), Bereinigung von Verstößen inaktiver Regeln sowie Audit-Logging (`contract_policy_rule`, `contract_policy_audit`).
  * `AppProcurementService`: Setzt bei der Vertragsübergabe `has_costs` abhängig von geschätzten Kosten (`> 0`) und kopiert relevante Beschaffungsanhänge (`AVV_GDPR`, `OFFER`, `TOMS_SECURITY`, `SECURITY_CERTIFICATE`) nach `contract_attachments`.
* **CLI-Worker (`cli/cron_contract_monitor.php`):**
  * Führt im täglichen Lauf neben der 90/60/30-Tage-Fristenprüfung auch `ContractPolicyEvaluationService::evaluateAllRules()` aus und gibt die Kennzahlen aus.
* **Infrastruktur & Storage-Diagnose:**
  * Registrierung von `storage/contract_attachments` in `SystemHealthService`, `BareMetalSetupService`, `Dockerfile` und `DemoModeService`.

---

## 6. Controller, Views & Schnittstellen

* **Web-Controller (`App\Controllers\ContractController`):**
  * `GET /contracts`: Kosten-Filter (`has_costs`), bedingte Kostenspalte, Dokument-Badge, Toolbar-Button *„Prüfregeln (Health)“* mit offenem Verstoß-Zähler.
  * `GET /contracts/{id}`: Bedingte Kostenzeile, neue Karte *„Vertragsdokumente“* mit Upload-Modal/Download/Löschen, kompakte Karte offener Policy-Verstöße.
  * `POST /contracts/{id}/attachments`: Dokument hochladen (`can:contract.edit`).
  * `GET /contracts/{id}/attachments/{attachmentId}/download`: Sicherer Download (`can:contract.view`).
  * `POST /contracts/{id}/attachments/{attachmentId}/delete`: Dokument löschen (`can:contract.manage,contract.delete`).
  * `GET /contracts/health`: Contract-Health-Cockpit (`can:contract.view`).
  * `POST /contracts/health/run`: Vollständiges Policy-Audit ausführen (`can:contract.policy_manage`).
  * `POST /contracts/health/rules`: Neue Regel-Instanz anlegen (`can:contract.policy_manage`).
  * `POST /contracts/health/rules/{ruleId}`: Regel bearbeiten/parametrisieren (`can:contract.policy_manage`).
  * `POST /contracts/health/rules/{ruleId}/toggle`: Regel aktivieren/deaktivieren (`can:contract.policy_manage`).
  * `POST /contracts/health/rules/{ruleId}/delete`: Benutzerdefinierte Regel löschen (`can:contract.policy_manage`, Systemregeln geschützt).
* **Navigation (`App\Services\NavigationService`):**
  * Eigener Sidebar-Eintrag *„Vertrags-Health & Policies“* unter *„Verträge & Lizenzen“* (inkl. offenem Verstoß-Zähler-Badge).
* **Frontend-ES6-Modul (`public/assets/js/modules/contracts.js`):**
  * Deklarativer Kosten-Toggle in `create.php`/`edit.php` sowie dynamische Parameterfelder (`max_days` / `document_category`) im Regel-Modal auf `/contracts/health` – vollständig CSP-konform ohne Inline-Skripte oder Inline-Styles.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle neuen Routen sind über `AuthMiddleware`, `module:contract_and_license_management` und `can:*` abgesichert; `Session::get('user_id', 0)` prüft strikt `> 0` ohne `?: 1`-Fallback; Revisor-Read-Only-Schutz verhindert alle Schreib-/Upload-/Lösch-/Audit-Aktionen.
- [x] **Uploads, Downloads & XSS:** Uploads laufen über `$request->file()`, prüfen Extension- und `finfo`-Magic-Byte-Allowlist sowie das 20-MB-Limit vor dem Schreiben außerhalb von `public/` (`0750`/`0640`); Downloads prüfen `realpath()`-Containment und senden `Content-Security-Policy: sandbox`, `X-Content-Type-Options: nosniff`, `Cache-Control: private` und `Content-Disposition: attachment`.
- [x] **Multi-DBMS-Portabilität:** Keine Dialekt-Lock-ins, keine doppelten benannten PDO-Parameter, portable `ESCAPE '!'`-Suche, SQL Server ohne Multiple-Cascade-Paths (Msg 1785).
- [x] **Revisionssicherheit:** Sämtliche Vertrags-, Anhangs- und Policy-Regel-Änderungen werden atomar im `AuditLogRepository` erfasst.

---

## 8. Abnahmekriterien & Testfälle

- [x] `has_costs = false` blendet Kostenfelder im Formular und in der Detailansicht aus, setzt `cost_amount = NULL` und unterdrückt die `MISSING_COST_AMOUNT`-Policy.
- [x] Vertragsdokumente werden gegen Allowlist & 20-MB-Limit validiert, mit SHA-256 außerhalb von `public/` abgelegt, sicher heruntergeladen und bei Löschung (einzeln oder per Vertragslöschung) physisch entfernt.
- [x] App-Beschaffungs-Übergabe übernimmt passende Dokumente (AVV, Angebot, TOMs) und setzt `has_costs` korrekt.
- [x] Alle 9 Policy-Regeltypen erkennen Verstöße zuverlässig, lösen behobene Verstöße automatisch auf (inkl. Einzel-Neubewertung bei Änderungen) und erlauben das Anlegen, Bearbeiten, Umschalten sowie (für benutzerdefinierte Regeln) Löschen von Regeln unter Schutz der Systemregeln.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
