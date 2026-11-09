# [F-047] Anwendungsbeschaffung: Test- & Qualitätssicherungs-Dokumentation (Technischer Test, Fachliche Integration & Funktion mit Screenshots, Delegation & Freigabesperre)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Service Validation and Testing, Architecture Management, Service Desk, Continual Improvement
* **Verwandte Features:** [`F-046 (Anwendungsbeschaffung & Software-Onboarding)`](046-application-procurement-and-onboarding.md), [`F-014 (IRM)`](014-identity-and-rights-management-irm.md), [`F-039 (Erweiterte Genehmiger-Quellen & Stellvertreter)`](039-extended-approvals-positions-groups-deputies.md), [`F-041 (Einheitliches modales Dialog- & Toast-System)`](041-unified-modal-and-toast-system.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Rahmen der Anwendungsbeschaffung (`F-046`) wird nach der Vorprüfung und den Fachprüfungen (Architektur, ISB/TOMs, Datenschutz/AVV, Betriebsrat) vor dem kaufmännischen Vertragsabschluss und dem Go-Live sichergestellt, dass die Software tatsächlich den technischen und fachlichen Anforderungen entspricht.

Bislang fehlte in der Beschaffungsakte eine standardisierte, revisionssichere Erfassung konkreter Testergebnisse. Oft wurden Tests informell außerhalb des Systems dokumentiert (z. B. in Tabellenkalkulationen oder E-Mails), wodurch Nachvollziehbarkeit, Nachweiserbringung bei Audits und eine verlässliche Freigabesteuerung fehlten.

Mit **F-047** wird eine vollintegrierte Test- und Qualitätssicherungsphase in die Anwendungsbeschaffung eingeführt:
1. **Drei standardisierte Testbereiche:**
   - **Technischer Test:** Prüfung von Infrastruktur, Netzwerkkonnektivität, SSO/MFA-Anbindung, SCIM-Sync, Backup/Logging und Systemstabilität (Zuständigkeit: das gewählte Service-Center).
   - **Fachliche Integration:** Prüfung von End-to-End-Schnittstellen, Datenaustausch mit Umsystemen, Import/Export und Verarbeitungsabläufen (Zuständigkeit: der Antragsteller / Fachbereich).
   - **Fachliche Funktion:** Prüfung der fachlichen Kernfunktionen, Benutzeroberfläche, Fachlogik und Berechtigungsrollen (Zuständigkeit: der Antragsteller / Fachbereich).
2. **Parallele Durchführung nach Fachprüfung:** Sobald die vorangegangenen Fachprüfungs-Gates abgeschlossen sind, starten alle drei Test-Gates parallel und können unabhängig voneinander bearbeitet werden.
3. **Strukturierte Test-Matrix mit Standard-Spalten:** Tester erfassen die getesteten Funktionen tabellarisch mit vorgegebenen Spalten (*Funktionsbezeichnung/Testfall*, *Erwartetes Verhalten*, *Testergebnis*, *Festgestelltes Ergebnis/Bemerkung*, *Screenshots*).
4. **Ergonomisches Screenshot-Handling:** Tester können Screenshots für jede Testzeile direkt per Dateiauswahl, Drag & Drop oder **Zwischenablage-Paste (`Ctrl+V`)** anhängen. Die Dateien werden revisionssicher mit SHA-256-Hash gespeichert und mit Lightbox-Vorschau visualisiert.
5. **Ergonomische Delegation („Test delegieren“-Modal):** Der zuständige Tester (Service-Center-Mitglied bzw. Antragsteller) sowie Administratoren können das Test-Gate über ein dezidiertes Modal an Fachkollegen oder Testgruppen delegieren. Jede Delegation wird im Revisionsprotokoll historisiert.
6. **Validierung & Freigabesperre:** Ein Test-Gate kann erst freigegeben werden, wenn mindestens ein Testfall dokumentiert wurde. Befindet sich mindestens ein Testfall im Status `Fehlgeschlagen`, ist die Freigabe des Gates technisch gesperrt.
7. **Revisionssicheres PDF-Kapitel:** Das generierte Freigabedossier (`AppProcurementPdfService`) erhält ein eigenes, formatiertes Kapitel mit der vollständigen Testfallmatrix und einer Referenztabelle aller Screenshot-Nachweise inklusive SHA-256-Prüfsummen.

```mermaid
flowchart TD
    subgraph Review["Vorherige Phase: Fachprüfungen"]
        Arch["Architektur & Vorprüfung"]
        ISB["ISB / TOMs-Prüfung"]
        DSB["Datenschutz / AVV"]
        Works["Personal- / Betriebsrat"]
        Arch --> ISB & DSB & Works
    end

    subgraph TestPhase["Phase: Test, Integration & Qualitätssicherung (F-047)"]
        direction TB
        GateTech["Technischer Test\n(Zuständig: Service-Center)"]
        GateInt["Fachliche Integration\n(Zuständig: Antragsteller)"]
        GateFunc["Fachliche Funktion\n(Zuständig: Antragsteller)"]

        Matrix["Strukturierte Testfall-Tabelle je Gate\n• Funktion / Testfall\n• Erwartetes Verhalten\n• Status (Bestanden / Mängel / Fehlgeschlagen)\n• Festgestelltes Verhalten\n• Screenshots (Upload & Ctrl+V Paste)"]
        Delegation["Delegation per Modal\n(Zuweisung an Tester/Gruppe + Revisionsprotokoll)"]
        Lock["Validierung: Freigabesperre bei Fehlern\n(Mind. 1 Testfall, keine offenen Fehlgeschlagen)"]

        GateTech & GateInt & GateFunc --> Matrix
        GateTech & GateInt & GateFunc --> Delegation
        Matrix --> Lock
    end

    subgraph FollowUp["Nachfolgende Phasen"]
        Comm["Einkauf & Budgetfreigabe"]
        GoLive["1-Klick Go-Live Transition\n(CMDB, SAM, IRM, Change)"]
        PDF["PDF-Dossier mit Kapitel Testprotokoll"]
    end

    Review -->|"Alle Fach-Gates freigegeben"| TestPhase
    Lock -->|"Alle Test-Gates erfolgreich"| Comm --> GoLive
    Lock --> PDF
```

---

### User Stories

* **Als Antragsteller / Fachbereichsverantwortlicher** möchte ich nach Freigabe der Sicherheits- und Datenschutzprüfungen direkt in der Beschaffungsakte die fachliche Integration und fachliche Funktionen testen und die Ergebnisse strukturiert in einer Tabelle dokumentieren können.
* **Als Tester im Fachbereich oder Service-Center** möchte ich Screenshots direkt aus der Zwischenablage (`Ctrl+V`) oder per Drag & Drop in die jeweilige Testzeile einfügen können, um ohne Medienbruch den Nachweis erbrachter Tests zu führen.
* **Als zuständiger Tester (Antragsteller oder Service-Center-Agent)** möchte ich das Test-Gate per Klick auf „Test delegieren“ an einen spezialisierten Kollegen (z. B. Key-User, Schnittstellen-Spezialist) übertragen können, inklusive automatischer Benachrichtigung und Nachweis im Revisionsprotokoll.
* **Als IT-Leiter / Einkäufer** möchte ich mich darauf verlassen können, dass ein Test-Gate mit fehlgeschlagenen Kernfunktionen nicht versehentlich freigegeben wird (Freigabesperre), sondern vor der Budgetfreigabe behoben oder als Mangel begründet werden muss.
* **Als Revisor / Auditor** möchte ich im PDF-Abschlussdossier ein eigenes Kapitel mit allen dokumentierten Testfällen, deren Ergebnissen, den ausführenden Testern und den kryptografischen SHA-256-Hashes der Screenshots einsehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Berechtigungen fügen sich nahtlos in das bestehende Berechtigungsmodell von ServiceAnker und `F-046` ein:

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration von Standard-Testfällen in Blueprints, Erfassung/Bearbeitung aller Testfälle, Delegation aller Tests und Freigabeentscheidung. | `procurement.manage`, `procurement.blueprint.manage`, `procurement.gate.decide`, `procurement.gate.assign` |
| **Teamlead / Portfolio Manager** | Einsicht aller Testdokumentationen, Delegation von Tests, Freigabeentscheidungen und PDF-Export. | `procurement.manage`, `procurement.gate.decide`, `procurement.gate.assign`, `procurement.pdf.export` |
| **Agent (Service-Center)** | Bearbeitung zugewiesener technischer Test-Gates, Hinzufügen von Testfällen, Upload von Screenshots, Delegation an Teamkollegen, Votum/Freigabe des Test-Gates. | `procurement.view.all`, `procurement.gate.decide`, `procurement.gate.assign` |
| **Requester (Antragsteller)** | Bearbeitung zugewiesener fachlicher Test-Gates (Integration & Funktion), Hinzufügen von Testfällen, Upload von Screenshots, Delegation an Fachkollegen, Votum/Freigabe der eigenen Test-Gates. | `procurement.create`, `procurement.gate.decide` *(für eigene zugewiesene Gates)* |
| **Revisor** | Revisionssicherer Lesezugriff auf alle Testfälle, hochgeladene Screenshots, Delegationshistorie und das PDF-Abschlussdossier. | `procurement.view.all`, `procurement.pdf.export`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration unter `database/migrations/060_create_app_procurement_test_cases.sql` (sowie synchron unter `mysql/`, `pgsql/`, `sqlsrv/`):

```sql
-- ----------------------------------------------------------------------------
-- Migration 060: Anwendungsbeschaffung Test- & Qualitätssicherungs-Dokumentation (F-047)
-- ----------------------------------------------------------------------------

-- 1. Tabelle für einzelne dokumentierte Testfälle / Testzeilen
CREATE TABLE IF NOT EXISTS `app_procurement_test_cases` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `test_case_title` VARCHAR(255) NOT NULL COMMENT 'Funktionsbezeichnung / Testfall',
    `expected_behavior` TEXT NULL COMMENT 'Erwartetes Verhalten',
    `test_status` VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT 'pending, passed, passed_with_conditions, failed',
    `actual_result` TEXT NULL COMMENT 'Festgestelltes Ergebnis / Bemerkung',
    `executed_by_user_id` INT UNSIGNED NULL COMMENT 'Benutzer, der den Test durchgeführt / protokolliert hat',
    `executed_at` DATETIME(3) NULL,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_tc_proc` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_tc_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_tc_exec` FOREIGN KEY (`executed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_tc_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_proc_tc_gate_status` (`gate_instance_id`, `test_status`),
    INDEX `idx_proc_tc_proc` (`procurement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Zuordnung von Screenshot-Anhängen zu konkreten Testfällen
-- Erweitert app_procurement_attachments um optionales test_case_id
SET @col_tc_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'app_procurement_attachments' AND column_name = 'test_case_id'
);
SET @sql_add_tc = IF(
    @col_tc_exists = 0,
    'ALTER TABLE `app_procurement_attachments` ADD COLUMN `test_case_id` INT UNSIGNED NULL AFTER `gate_instance_id`, ADD CONSTRAINT `fk_proc_att_tc` FOREIGN KEY (`test_case_id`) REFERENCES `app_procurement_test_cases` (`id`) ON DELETE CASCADE',
    'SELECT 1'
);
PREPARE stmt_add_tc FROM @sql_add_tc;
EXECUTE stmt_add_tc;
DEALLOCATE PREPARE stmt_add_tc;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregeln 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs, reine Models):

* **Enums (`App\Enums\*`):**
  * `ProcurementTestStatus`: `PENDING = 'pending'`, `PASSED = 'passed'`, `PASSED_WITH_CONDITIONS = 'passed_with_conditions'`, `FAILED = 'failed'` (inkl. Farb-Badges, deutsche Labels und CSS-Klassen).
* **Models (`App\Models\*`):**
  * `AppProcurementTestCase`: Repräsentiert eine Testfall-Zeile mit typisierten Properties (`id`, `procurementId`, `gateInstanceId`, `sortOrder`, `testCaseTitle`, `expectedBehavior`, `testStatus`, `actualResult`, `executedByUserId`, `executedAt`, `screenshots`).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveProcurementTestCaseDto`: Zum Hinzufügen oder Aktualisieren einer Testfall-Zeile.
  * `DelegateProcurementTestGateDto`: Für das Delegieren des Test-Gates an eine Person oder Gruppe inklusive Begründung.
  * `ProcurementTestSummaryDto`: Aggregierte Kennzahlen (Anzahl Tests gesamt, bestanden, mit Mängeln, fehlgeschlagen, Freigabefähigkeit).
* **Repositories (`App\Repositories\*`):**
  * `AppProcurementTestCaseRepository`: CRUD-Operationen für Testfälle, Status-Abfragen und Verknüpfung mit Anhängen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

### 5.1 Service-Klassen
* **`AppProcurementTestService`:**
  * Verwaltung von Testfallzeilen (`createTestCase`, `updateTestCase`, `deleteTestCase`).
  * Upload und Zuordnung von Screenshots (`attachScreenshotToTestCase`, Clipboard-Paste-Support).
  * Validierung der Freigabefähigkeit (`validateGateReadyForDecision`).
  * Vorbefüllung von Standard-Testfällen aus Blueprint-Definitionen bei Gate-Aktivierung.
* **Erweiterung in `AppProcurementService`:**
  * Integration der Freigabesperre in `decideGate`: Falls Gate-Typ ein Test-Gate ist, wird vor der Statusänderung geprüft, ob ungelöste Fehler vorliegen.
  * Dedizierte Delegations-Methode `delegateTestGate` mit Kommentar in der Akte und Audit-Log.
* **Erweiterung in `AppProcurementBlueprintService`:**
  * Standard-Phasen-Definition für SaaS- und On-Premise-Blueprints um die Test-Phase und Standard-Testfälle ergänzen.
* **Erweiterung in `AppProcurementPdfService`:**
  * Neues PDF-Kapitel zur Dokumentation aller Testfälle, Ergebnisse, Prüfer und Screenshot-Prüfsummen.

### 5.2 Revisionssicherheit & Audit-Trail
Jede Änderung wird atomar in derselben Datenbanktransaktion historisiert:
* `procurement.test_case.created`
* `procurement.test_case.updated`
* `procurement.test_case.deleted`
* `procurement.test_case.screenshot_attached`
* `procurement.gate.delegated` (inkl. Vorher-/Nachher-Zuständigkeit und Begründung)

---

## 6. Controller, Views & Frontend-Ergonomie

* **Web-Controller (`App\Controllers\AppProcurementController`):**
  * `POST /app-procurement/{id}/gates/{gateId}/test-cases` (Neuen Testfall anlegen)
  * `PUT /app-procurement/{id}/test-cases/{caseId}` (Testfall bearbeiten / Ergebnis speichern)
  * `DELETE /app-procurement/{id}/test-cases/{caseId}` (Testfall entfernen)
  * `POST /app-procurement/{id}/test-cases/{caseId}/screenshots` (Screenshot anhängen via Form/Paste)
  * `POST /app-procurement/{id}/gates/{gateId}/delegate` (Test-Gate delegieren)
* **Frontend-Komponenten (`views/app_procurement/gates/_test_matrix.php`):**
  * Dynamische Tabelle im ServiceAnker-Design (`gui_guidelines.md`).
  * Inline-Erfassung neuer Testzeilen.
  * Status-Dropdown mit farbigen Badges.
  * Screenshot-Ablagebereich mit Paste-Listener (`window.addEventListener('paste', ...)`), Miniatur-Vorschau und Lightbox.
  * Modaler Dialog „Test delegieren“ mit Empfängerauswahl und Begründungstext.
  * Visueller Hinweiskasten und Deaktivierung des „Freigeben“-Buttons, falls Testfälle fehlgeschlagen sind.

---

## 7. Abnahmekriterien & Testfälle

- [x] **Strikte Typisierung:** Jede neue PHP-Datei deklariert `declare(strict_types=1);`.
- [x] **Datenbank-Migration:** Migration 060 läuft fehlerfrei auf MySQL, PostgreSQL und SQLite/SQL Server durch.
- [x] **Testfall-Erfassung:** Tester können beliebig viele Testfälle mit Erwartung, Status und Ergebnis protokollieren.
- [x] **Screenshot-Upload:** Screenshots lassen sich per Dateiauswahl, Drag & Drop und `Ctrl+V` (Clipboard) hochladen und werden mit SHA-256-Hash gespeichert.
- [x] **Delegation:** Test-Gates können an andere Benutzer delegiert werden; der Vorgang erzeugt einen System-Kommentar und einen Audit-Eintrag.
- [x] **Freigabesperre:** Ein Test-Gate mit Status `failed` bei mindestens einem Testfall kann nicht freigegeben werden (`ValidationException`).
- [x] **PDF-Dossier:** Das generierte Freigabedossier enthält das neue Kapitel mit vollständiger Testmatrix und Screenshot-Referenzen.
- [x] **Dokumentations-Integrität:** `php bin/verify_docs.php` meldet Erfolg für alle Prüfungen.
