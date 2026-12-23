# [F-106] Zweistufige Kombi-Rezertifizierung (`Soll-Soll + Soll-Ist`), CI-Berechtigungssystem-Klassifikation & Soll-Nacherfassung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (SACM / CMDB), Service Request Management, Continual Improvement
* **Verwandte Features:** F-014, F-032, F-074, F-079, F-094, F-100, F-105

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
1. **Zweistufige End-to-End-Rezertifizierung (`Soll-Soll + Soll-Ist`):** Bisher mussten Fachverantwortliche zwischen reinem *Soll-Soll* (interne Legitimation) und reinem *Soll-Ist* (Zielsystem-Abgleich) wählen. Für prüfungssichere Perioden-Audits (ISO 27001, BAIT/DORA, NIS2) ist ein geführter zweistufiger Ablauf sinnvoll: Erst wird im *Soll-Soll* fachlich entschieden, welche Rechte legitim sind (inkl. Entzug obsoleter Rechte und Nacherfassung fehlender Soll-Rechte), danach folgt in derselben Kampagne unmittelbar der *Soll-Ist*-Abgleich gegen den Zielsystem-Snapshot – ohne Doppelbestätigung bereits legitimierter konformer Rechte und ohne Fehlalarme für in Phase 1 bereits beauftragte Entzüge.
2. **CMDB-Abgrenzung von Systemen ohne Berechtigungssystem:** Eine CMDB umfasst neben Anwendungen/Datenbanken auch Hardware ohne eigenes Berechtigungssystem (z. B. Monitore, passive Komponenten). Über eine dreiwertige Klassifikation (*Ungeprüft*, *Ja*, *Nein*) am CI lässt sich klar abgrenzen, welche CIs der Rezertifizierungspflicht unterliegen.
3. **Soll-Konzept-Pflicht & Nacherfassung fehlender Soll-Berechtigungen:** Im *Soll-Soll*-Abgleich konnte der Prüfer bislang nur vorhandene Rechte bestätigen oder entziehen, aber fehlende Soll-Berechtigungen nicht direkt nacherfassen. Zudem müssen CIs mit vorhandenem Berechtigungssystem ein dokumentiertes Soll-Konzept in Phase 1 aufbauen (oder explizit und begründet *Null-Soll* bestätigen), bevor Phase 1 abgeschlossen wird.

### User Stories
* **Als CMDB-Bearbeiter / IRM-Verantwortlicher** möchte ich an jedem CI hinterlegen, ob es über ein Berechtigungssystem verfügt (*Ungeprüft* / *Ja* / *Nein*), damit irrelevante Assets die Rezertifizierungs-Planung nicht verrauschen und ein Wechsel von *Ja* auf *Nein* nur begründet und ohne offene Rechte/Turnusse erfolgt.
* **Als Rezertifizierer** möchte ich direkt im Soll-Soll-Abgleich fehlende Soll-Berechtigungen für Stellen (Stellen-Sollkonzept) oder Einzelpersonen (Sonderrecht) sowie bei Bedarf fehlende CI-Katalog-Berechtigungen nacherfassen – wahlweise als reine Soll-Nachdokumentation oder inkl. Provisionierungsauftrag (`GRANT`), strikt unter Wahrung der 4AP-Selbstbegünstigungssperre.
* **Als IRM-Administrator / Prüfer** möchte ich eine zweistufige Kombi-Kampagne (`Soll-Soll + Soll-Ist`, manuell oder per Turnus) mit verpflichtendem Ist-Snapshot starten, Phase 1 explizit abschließen (inkl. optionalem Snapshot-Update), in Phase 2 nur echte Abweichungen prüfen und einen lückenlosen Gesamt-CSV-Prüfnachweis exportieren.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Permission-Slugs erforderlich – nahtlose Integration in das bestehende RBAC-Modell:

| Rolle | Berechtigung / Sichtbarkeit | Relevante Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: CI-Berechtigungssystem-Klassifikation, Kombi-Kampagnen, Soll-Nacherfassung, Kataloganlage im Review, Turnus-Planung | `irm.admin`, `irm.entitlements.manage`, `irm.certification.review`, `cmdb.manage` |
| **Teamlead / Fachverantwortlicher** | Klassifikation eigener CIs, Durchführung von Phase 1 & 2, Soll-Nacherfassung & Kataloganlage in zugewiesenen Kampagnen (unter strikter 4AP-Selbstbegünstigungssperre) | `irm.ci.manage_entitlements`, `irm.certification.review`, `cmdb.manage` |
| **Approver** | Durchführung zugewiesener Kampagnen (inkl. Phase-1→2-Übergang & Soll-Nacherfassung unter 4AP-Selbstsperre) | `irm.certification.review` |
| **Agent / Asset Manager** | Pflege der CI-Klassifikation *Berechtigungssystem* in der CMDB (mit Schutz gegen Deaktivierung bei aktiven IRM-Rechten/Turnussen) | `cmdb.manage`, `cmdb.view` |
| **Revisor** | Strikt Read-Only: Vollständige Einsicht in Klassifikation, beide Kampagnenphasen, Nacherfassungen, Null-Soll-Begründungen, Audit-Log & Gesamt-CSV-Export | `irm.audit.view`, `irm.reports.export`, `cmdb.view` |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`090_add_combined_certification_and_access_control.sql`** synchron unter `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/`:

1. **`configuration_items.access_control_status`** (`VARCHAR(20) NOT NULL DEFAULT 'unknown'`): Werte `unknown`, `yes`, `no` inkl. Index `idx_ci_access_control_status` und idempotentem Backfill auf `'yes'` für alle CIs mit vorhandenen `irm_entitlements`, aktiven `irm_certification_schedules`, `irm_certification_campaigns` oder `irm_target_system_snapshots`.
2. **`irm_certification_campaigns`:**
   * `campaign_type` in MySQL auf portables `VARCHAR(30) NOT NULL DEFAULT 'soll_soll'` erweitert (für `'combined'`).
   * Neue Spalten: `current_phase` (`VARCHAR(20) NOT NULL DEFAULT 'soll_soll'`, Backfill auf `'soll_ist'` für bestehende `soll_ist`-Kampagnen), `phase1_completed_at` (`TIMESTAMP`/`DATETIME2 NULL`), `phase1_completed_by` (FK `users` NULL), `zero_soll_justification` (`TEXT NULL`).
3. **`irm_certification_items`:**
   * Neue Spalten: `review_phase` (`VARCHAR(20) NOT NULL DEFAULT 'soll_soll'`, Backfill auf `'soll_ist'` für Einträge bestehender `soll_ist`-Kampagnen), `is_auto_resolved` (`TINYINT(1)`/`SMALLINT`/`BIT` NOT NULL DEFAULT `0`), `is_captured_in_review` (`TINYINT(1)`/`SMALLINT`/`BIT` NOT NULL DEFAULT `0`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

* **Backed Enums (`App\Enums\*`):**
  * `CiAccessControlStatus`: `UNKNOWN`, `YES`, `NO` inkl. `label()`, `shortLabel()`, `badgeClass()`
  * `IrmCampaignPhase`: `SOLL_SOLL`, `SOLL_IST` inkl. `label()`, `shortLabel()`, `badgeClass()`
  * `IrmCampaignType`: erweitert um `COMBINED = 'combined'` inkl. `requiresSnapshot(): bool`, `isCombined(): bool`
* **Models & DTOs:**
  * `ConfigurationItem`, `CreateConfigurationItemDto`, `UpdateConfigurationItemDto`: erweitert um `accessControlStatus` (+ `accessControlChangeReason` beim Update)
  * `IrmCertificationCampaign`, `IrmCertificationItem`: erweitert um `currentPhase`, `phase1CompletedAt`, `phase1CompletedBy`, `zeroSollJustification` bzw. `reviewPhase`, `isAutoResolved`, `isCapturedInReview`
  * Neue DTOs: `CaptureSollEntitlementDto`, `UpdateCiAccessControlDto`
* **Repositories (`CmdbRepository`, `IrmRepository`, `IrmCertificationScheduleRepository`):**
  * Persistenz & Abfragen für `access_control_status`, `current_phase`, `phase1_completed_*`, `zero_soll_justification`, `review_phase`, `is_auto_resolved`, `is_captured_in_review` sowie Prüfung auf vorhandene Soll-Positionen (`countPositionEntitlementsByCiId`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **`CmdbService::updateAccessControlStatus()` & `updateItem()`:** Validiert `yes -> no`-Wechsel (blockiert bei aktiven Rechten/Stellen-Sollkonzepten/aktiven Kampagnen/aktivem Turnus, erzwingt Pflichtbegründung) und protokolliert atomar in `audit_logs`.
* **`IrmService`:**
  * `createCampaign()`: Sperrt CIs mit `access_control_status = no`; stuft `unknown` atomar auf `yes` hoch; erlaubt `SOLL_SOLL` & `COMBINED` bei 0 aktiven Soll-Rechten (startet in Phase 1 zur Soll-Nacherfassung); erzwingt Snapshot bei `SOLL_IST` & `COMBINED`.
  * `captureSollEntitlementInCampaign(CaptureSollEntitlementDto)`: Ermöglicht Nacherfassung auf Stellen- oder Personenebene mit 2 Modi (`document_only` = `active` ohne Queue vs. `provision` = `pending_provisioning` + `GRANT`-Job), Pflichtbegründung, **strikter 4AP-Selbstbegünstigungssperre** (weder für sich selbst noch für eine Stelle, die der Prüfer aktiv besetzt!) und automatischer Aufnahme als bestätigter Phase-1-Eintrag (`is_captured_in_review = 1`).
  * `createEntitlementInCampaign()`: Legt fehlende CI-Berechtigungen direkt im Kampagnenkontext atomar mit Audit-Log an.
  * `confirmZeroSollAndCompletePhase1()`: Dokumentiert begründetes Null-Soll (`zero_soll_justification`) für leere `SOLL_SOLL`-Kampagnen (schließt ab & schreibt Turnus fort) oder schaltet `COMBINED` in Phase 2.
  * `advanceCombinedCampaignToPhase2()`: Expliziter, atomarer Phasenwechsel (`soll_soll -> soll_ist`) bei 0 offenen Phase-1-Einträgen und erfüllter Soll-Konzept-Pflicht (inkl. optionalem neuerem Snapshot desselben CIs). Berechnet aktualisierten Soll-Stand unter Ausschluss in Phase 1 entzogener Rechte, übernimmt Phase-1-bestätigte `CONFORM`-Rechte automatisch (`is_auto_resolved = 1`), behandelt Phase-1-Entzüge zeitstempel-intelligent (Snapshot vor `phase1_completed_at` → automatisch abgehakt ohne doppeltes Ticket; Snapshot danach → offene `UNAUTHORIZED`-Abweichung) und schließt die Kampagne bei 0 offenen Abweichungen sofort revisionssicher ab (inkl. Turnus-Fortschreibung).
  * `decideCertificationItem()` / `regularizeCertificationItem()` / `resetCertificationItem()`: Sperrt strikt Änderungen an eingefrorenen Phase-1-Einträgen ab Phase 2; verhindert automatischen Kampagnenabschluss nach Phase 1 einer `COMBINED`-Kampagne.
* **`IrmCertificationScheduleService`:**
  * Unterstützt `IrmCampaignType::COMBINED` vollständig (Vorab-Erinnerung & Fresh-Snapshot-Auto-Start analog `Soll-Ist`, 0-Soll-Start erlaubt bei `access_control_status = yes`, Sperre bei `no`, Auto-Hochstufung bei `unknown`, Standard-Fokus auf `yes` + `unknown` im Planungs-Tab).

---

## 6. Controller, Views, Routen & JS

* **Neue Routen (`app/Config/routes.php`):**
  * `POST /irm/certification/{id}/capture-soll` (`CertificationController::captureSoll`)
  * `POST /irm/certification/{id}/add-entitlement` (`CertificationController::addEntitlement`)
  * `POST /irm/certification/{id}/confirm-zero-soll` (`CertificationController::confirmZeroSoll`)
  * `POST /irm/certification/{id}/advance-phase` (`CertificationController::advancePhase`)
  * `POST /cmdb/{id}/access-control` (`CmdbController::updateAccessControl`)
* **Views (`views/irm/certification_show.php`, `views/irm/certification_index.php`, `views/cmdb/{show,edit,index}.php`) & JS (`public/assets/js/modules/irm.js`):**
  * 2-Schritte-Phasen-Stepper, Nacherfassungs-Modal (Stelle/Person + Modus + Begründung) & CI-Berechtigungs-Modal, Null-Soll-Bestätigung, Phase-1→2-Übergangsbanner mit optionaler Snapshot-Wahl, schreibgeschützt aufklappbares Phase-1-Protokoll, CSV-Export mit Spalten *Phase*, *Im Review nacherfasst* und *Aus Phase 1 übernommen*, CI-Berechtigungssystem-Feld & -Filter.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **4AP-Selbstbegünstigungssperre:** Nacherfassung für sich selbst oder für eine vom Prüfer aktiv besetzte Stelle ist strikt blockiert; bestehende F-079-Prüferautorisierung (inkl. Stellvertreter & `approval.override`) gilt über beide Phasen.
- [x] **Phasen-Unveränderlichkeit & Audit-Trail:** Nach Abschluss von Phase 1 sind Phase-1-Einträge serverseitig unveränderlich; jede Nacherfassung, Kataloganlage, Null-Soll-Bestätigung, Phasen-Transition und `yes -> no`-Klassifikationsänderung erzeugt atomar einen `audit_logs`-Eintrag.
- [x] **Fail-Closed & Multi-DBMS:** Strikt ohne User-1-/Admin-Fallbacks; synchrone Migration `090` für MySQL, PostgreSQL und MS SQL Server.

---

## 8. Abnahmekriterien & Testfälle

- [x] Multi-DBMS-Migration `090_add_combined_certification_and_access_control.sql` (MySQL, PostgreSQL, MS SQL Server).
- [x] Unit-/Integrationstests (`tests/Unit/IrmCombinedCertificationAndSollCaptureTest.php`) für Klassifikation (`unknown`/`yes`/`no`, `yes->no`-Guards & Pflichtbegründung, Auto-Hochstufung), Soll-Nacherfassung (Stelle & Person, `document_only` vs. `provision`, 4AP-Selbstsperre inkl. eigener Stelle, Kataloganlage), Soll-Konzept-Pflicht & Null-Soll, zweistufigen Phasenübergang (`CONFORM` auto-bestätigt, zeitstempel-intelligente Entzugs-Behandlung vor/nach Phase 1, 0-Abweichungen-Auto-Abschluss, Turnus-Fortschreibung erst nach Phase 2, Phase-1-Schreibschutz).
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
