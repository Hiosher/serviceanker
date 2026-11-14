# [F-053] SLAs in der Beschaffung, Stakeholder-Zeittracking, Eskalationsmanagement & Prozessmanagement-Reporting

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Portfolio Management, Service Level Management, Continual Improvement
* **Verwandte Features:** F-046 (Anwendungsbeschaffung & Software-Onboarding), F-047 (Test- & QS-Dokumentation), F-048 (Workflow-Benachrichtigungen), F-050 (Service-Center-Einschränkung), F-052 (Standardisiertes PDF-Dossier), M3 (Netto-SLA & Geschäftszeiten)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die Anwendungsbeschaffung (Modul `APP#`) involviert eine Vielzahl paralleler und sequenzieller Stakeholder (z. B. IT-Architektur, Informationssicherheit / ISB, Datenschutz / DSB, Betriebsrat, Einkauf, Risikomanagement sowie das federführende Service-Center). Bislang fehlte für Beschaffungsanträge ein feingranulares Service Level Agreement (SLA)-System:
1. **Unterschiedliche Prozesskomplexität:** Ein vereinfachter Standard-SaaS-Blueprint benötigt völlig andere Durchlaufzeiten als ein unternehmensweiter ERP-Einführungs-Blueprint. Fristen müssen daher blueprintsicher definiert werden können.
2. **Fehlende Stakeholder-spezifische Messung:** Liegt ein Antrag wochenlang bei einer Prüfinstanz, war nicht transparent nachvollziehbar, wer wie viel Netto-Bearbeitungszeit verbraucht hat.
3. **Verzerrung durch Antragsteller-Liegezeiten:** Oft verzögert sich ein Vorgang nicht durch die internen Prüfer, sondern weil der Antragsteller für Rückfragen (`clarifications`) oder eigene Zuarbeiten (z. B. Beibringen von Herstellerdokumenten) Tage oder Wochen benötigt. Diese Wartezeiten dürfen nicht den Fachprüfern angelastet werden.
4. **Fehlende Frühwarnung & Eskalation:** Verzögerungen wurden häufig erst bemerkt, wenn Fristen bereits massiv überzogen waren.
5. **Mangelnde Steuerung für das Prozessmanagement:** Dem federführenden Service-Center sowie dem Prozessmanagement fehlte ein aggregiertes Auswertungs- und Reporting-Werkzeug (KPIs, Bottleneck-Heatmap, Liegezeiten-Analyse, Export).

### User Stories
* **Als Blueprint-Administrator / IT-Governance-Verantwortlicher** möchte ich pro Blueprint ein übergeordnetes Gesamtziel (z. B. 20 Werktage) sowie für jedes Gate individuelle Fristen (z. B. ISB 3 Tage, DSB 5 Tage) und mehrstufige Eskalationsregeln definieren, damit Beschaffungsprozesse messbar und steuerbar sind.
* **Als Fachprüfer (z. B. Datenschutzbeauftragter)** möchte ich jederzeit sehen, wie viel meiner zugewiesenen Bearbeitungszeit bereits verbraucht ist (z. B. "7 von 5 Tagen verbraucht, +2 Tage Verzug") sowie die kumulierte Verzögerung anderer Beteiligter sehen, ohne durch Namensnennungen gegenseitiges Finger-Pointing zu befeuern.
* **Als Prüfer** möchte ich eine Rückfrage an den Antragsteller stellen, woraufhin die SLA-Uhr für mein Gate automatisch stoppt (Stopwatch-Prinzip), während unbeteiligte parallele Gates weiterlaufen.
* **Als Antragsteller** möchte ich transparente Hinweise erhalten, wenn offene Aufgaben oder Rückfragen bei mir liegen und der Gesamtprozess auf meine Zuarbeit wartet.
* **Als Service-Center-Leitung & Prozessmanager** möchte ich ein interaktives KPI-Dashboard aufrufen können, das SLA-Einhaltungsquoten, durchschnittliche Bearbeitungszeiten je Fachbereich, Bottlenecks und Liegezeiten beim Antragsteller visualisiert und als CSV exportierbar macht.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue / Verwendete Permissions |
| :--- | :--- | :--- |
| **Admin** | Konfiguration von SLA-Profilen, Blueprint-Fristen, Eskalationsstufen, globaler Zugriff auf das Reporting | `procurement.manage`, `procurement.reporting`, `system.settings` |
| **Service-Center-Leitung / Teamlead** | Voller SLA-Überblick über alle Beschaffungsanträge des eigenen Service-Centers, Eskalationsempfänger, Zugriff auf SLA-Reporting | `procurement.view_all`, `procurement.reporting` |
| **Prozessmanager** | Globaler Lesezugriff auf Beschaffungskennzahlen, Bottleneck-Analysen und CSV-Exporte | `procurement.reporting` |
| **Agent / Fachprüfer (ISB, DSB, etc.)** | Ansicht des eigenen SLA-Status im Gate, Anzeige eigener Überziehung und aggregierter Fremdüberziehung, Empfang von SLA-Vorwarnungen | `procurement.gate_review` |
| **Requester (Antragsteller)** | Transparente Einsicht in den Gesamtstatus und Anzeige ruhender SLAs bei offenen eigenen Todos/Rückfragen | `procurement.request` |
| **Revisor** | Revisionssicherer Lesezugriff auf SLA-Historie, Eskalationsprotokolle und Durchlaufzeiten | `procurement.audit`, `procurement.reporting` |

### Neue Permission:
* `procurement.reporting`: Berechtigt zur Anzeige des SLA- & Prozessmanagement-Dashboards (`/procurement/reporting`) und zum CSV-Export von Prozesskennzahlen.

---

## 3. Datenbank-Design & Migrationen

Die Datenbankerweiterung erfolgt kompatibel für MySQL/MariaDB und SQL Server (revisionssicher, 3NF, UTC):

```sql
-- Migration: 064_add_procurement_slas_and_reporting.sql

-- 1. Erweiterung der Blueprints um SLA-Konfiguration & Eskalationsstufen
ALTER TABLE app_procurement_blueprints 
    ADD COLUMN target_completion_days INT NULL DEFAULT NULL AFTER default_service_center_id,
    ADD COLUMN sla_profile_id INT NULL DEFAULT NULL AFTER target_completion_days,
    ADD COLUMN escalation_config JSON NULL DEFAULT NULL AFTER sla_profile_id;

-- 2. Erweiterung der Procurement Requests um aggregierte SLA- & Liegezeit-Kennzahlen
ALTER TABLE app_procurement_requests
    ADD COLUMN sla_target_days INT NULL DEFAULT NULL AFTER target_go_live_date,
    ADD COLUMN sla_due_at DATETIME NULL DEFAULT NULL AFTER sla_target_days,
    ADD COLUMN total_applicant_wait_minutes INT NOT NULL DEFAULT 0 AFTER total_sla_pause_minutes,
    ADD COLUMN sla_escalation_level INT NOT NULL DEFAULT 0 AFTER total_applicant_wait_minutes,
    ADD COLUMN last_sla_escalated_at DATETIME NULL DEFAULT NULL AFTER sla_escalation_level;

-- 3. Erweiterung der Gate-Instanzen um detaillierte Zeitstempel & Eskalationsstati
ALTER TABLE app_procurement_gate_instances
    ADD COLUMN target_duration_days INT NULL DEFAULT NULL AFTER sla_target_minutes,
    ADD COLUMN net_processing_minutes INT NOT NULL DEFAULT 0 AFTER sla_pause_minutes,
    ADD COLUMN escalation_level INT NOT NULL DEFAULT 0 AFTER net_processing_minutes,
    ADD COLUMN last_escalated_at DATETIME NULL DEFAULT NULL AFTER escalation_level;

-- 4. Tabelle für feingranulare SLA-Pause-Intervalle je Gate / Antrag (Stopwatch-Prinzip)
CREATE TABLE IF NOT EXISTS app_procurement_sla_pauses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    procurement_id INT NOT NULL,
    gate_instance_id INT NULL,
    pause_reason VARCHAR(50) NOT NULL, -- 'clarification', 'applicant_task', 'maintenance'
    clarification_id INT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    net_paused_minutes INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_proc_sla_pause (procurement_id, gate_instance_id),
    CONSTRAINT fk_proc_pause_req FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_proc_pause_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Neue Permission 'procurement.reporting' registrieren und Rollen zuweisen
INSERT INTO permissions (slug, module, name, description, created_at, updated_at)
VALUES ('procurement.reporting', 'app_procurement', 'Beschaffungs- & Prozess-Reporting einsehen', 'Ermöglicht den Zugriff auf das SLA- und Prozessmanagement-Dashboard sowie Datenexporte', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Rollen-Mapping: admin, service_center_lead, teamlead erhalten procurement.reporting
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE p.slug = 'procurement.reporting' AND r.slug IN ('admin', 'teamlead');
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

### Backed Enums (`App\Enums\*`)
* `App\Enums\ProcurementSlaStatus`: `ON_TRACK` ('on_track'), `WARNING` ('warning'), `BREACHED` ('breached'), `PAUSED` ('paused'), `COMPLETED` ('completed').

### Models (`App\Models\*`)
* `App\Models\AppProcurementSlaPause`: Modell für Pausen-Intervalle.
* Aktualisierung `AppProcurementBlueprint`: Felder `$targetCompletionDays`, `$slaProfileId`, `$escalationConfig`.
* Aktualisierung `AppProcurementRequest`: Felder `$slaTargetDays`, `$slaDueAt`, `$totalApplicantWaitMinutes`, `$slaEscalationLevel`.
* Aktualisierung `AppProcurementGateInstance`: Felder `$targetDurationDays`, `$netProcessingMinutes`, `$escalationLevel`.

### Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* `App\DTOs\ProcurementSlaMetricsDto`:
  * Enthält: `$currentStatus`, `$targetMinutes`, `$elapsedNetMinutes`, `$remainingNetMinutes`, `$consumedPercentage`, `$ownOverdueMinutes`, `$aggregatedOtherOverdueMinutes`, `$isPaused`, `$pauseReason`.
* `App\DTOs\ProcurementReportingFilterDto`:
  * Filter für Zeitraum (`from`, `to`), `serviceCenterId`, `blueprintId`, `status`.
* `App\DTOs\ProcurementKpiSummaryDto`:
  * Enthält Gesamtzahl Anträge, Einhaltungsquote in %, Ø Durchlaufzeit (Werktage), Ø Liegezeit beim Antragsteller, Liste von Gate-Bottlenecks.

---

## 5. Service-Layer & Geschäftslogik

### Services (`App\Services\*`)
1. **`App\Services\AppProcurementSlaService`**:
   * Zentrale Berechnungslogik unter Nutzung des bestehenden `SlaCalculatorService` (Mo–Fr Geschäftszeiten, Feiertagskalender).
   * **Stopwatch-Pausierung:**
     * Wird eine Rückfrage (`clarification`) erstellt: Anlage eines `app_procurement_sla_pauses`-Eintrags für das jeweilige Gate. Das Gate-SLA stoppt.
     * Wird die Rückfrage beantwortet: Schließen des Pausenintervalls, Berechnung der Netto-Pausenminuten anhand des Geschäftszeitenkalenders, Aufrechnung auf `total_applicant_wait_minutes`.
     * Zuweisung an Antragsteller: Gates mit `assignee_type = 'applicant'` pausieren die Fachprüfer-SLAs und zählen als Antragsteller-Wartezeit.
   * **Transparenz-Berechnung (Aggregierte Abweichung):**
     * Berechnet für jeden Prüfer:
       - Eigene Netto-Bearbeitungszeit vs. Soll-Zeit des Gates.
       - Summe aller Überschreitungstage aller anderen abgeschlossenen oder überfälligen Gates (anonymisiert ohne Namensnennung).
   * **Zyklische Eskalationsprüfung (`checkAndEscalateProcurementSlas`):**
     * Ausgeführt über CLI-Worker alle 15 Minuten.
     * Prüft aktive Anträge und offene Gates gegen die im Blueprint definierte mehrstufige Eskalationsmatrix (`escalation_config`).
     * Erzeugt Mail-Queue-Einträge bei Erreichen von Vorwarnstufen (z. B. 80%) und SLA-Brüchen (100% bzw. +X Tage).
2. **`App\Services\AppProcurementReportingService`**:
   * Aggregiert Prozesskennzahlen für das Prozessmanagement:
     - SLA-Compliance-Rate (%) aufgeteilt nach Blueprints.
     - Durchschnittliche Netto-Bearbeitungsdauer je Gate/Fachbereich.
     - Bottleneck-Heatmap: Identifikation von Gates mit der höchsten Überziehungsfrequenz (in „Engpässe nach Prüfschritt“ werden ausschließlich Prüfschritte mit mindestens einer Fristüberschreitung `overdue_count > 0` ausgewiesen).
     - Liegezeit-Verhältnis: Bearbeitungszeit interne Fachprüfer vs. Wartezeit auf Antragsteller.
     - Generierung von CSV-Exporten für Excel-/BI-Tools.

---

## 6. Controller, Views & GUI-Integration

### Web-Controller & Routen
* **Admin-Blueprint-Konfiguration:**
  * Erweiterung von `views/admin/procurement_blueprints/form.php`:
    - Eingabe übergeordnetes SLA (Ziel-Durchlaufzeit in Tagen).
    - Auswahl des SLA-Profils (Arbeitszeitkalender).
    - Fristeingabe (in Tagen) direkt im Gate-Designer pro Gate.
    - Konfiguration der Eskalationsstufen (Schwellenwerte in % / Tagen und E-Mail-Empfänger).
* **Gate-Review-Dialog & Detailseite (`views/procurement/show.php` & `review_modal.php`):**
  * Farbindikator-Badge (Grün / Gelb / Rot / Pause-Blau).
  * Netto-Zeitzähler für das aktive Gate.
  * **Transparenz-Banner:**
    * *„Ihre Bearbeitungszeit: 7 von 5 Werktagen (+2 Tage Verzug). Kumulierte Verzögerung anderer Beteiligter im Vorgang: +3 Tage. Gesamtabweichung des Antrags: +5 Tage.“*
  * Ruhende SLA-Meldung bei offenen Rückfragen an den Antragsteller.
* **Prozessmanagement-Reporting (`/procurement/reporting` & `/app-procurement/reporting`):**
  * `GET /app-procurement/reporting`: Interaktives KPI-Dashboard mit Chart-Kacheln, Filterleiste und Heatmap.
  * `GET /app-procurement/reporting/blueprint/{id}`: Dedizierte Drill-Down-Detailanalyse für eine Prozessvorlage mit chronologischer Prüfschritt-Auswertung aller im Blueprint definierten Phasen und Gates (Soll-Vorgabe, Prüfungen, Eingehalten, Überfällig, Quote, Ø Ist-Durchlaufzeit) unter Übernahme aktiver Zeitraum- und Service-Center-Filter.
  * `GET /app-procurement/reporting/export`: Direkter CSV-Download der gefilterten Antrags- und Gate-Durchlaufzeiten.

---

## 7. CLI-Worker & Cronjobs

* **Neuer Cronjob: `cli/cron_procurement_sla_check.php`**:
  * Läuft alle 15 Minuten analog zu `cron_sla_check.php`.
  * Verwendet `flock`-Überlappungsschutz.
  * Ruft `AppProcurementSlaService::checkAndEscalateProcurementSlas()` auf.
  * Protokolliert geprüfte Anträge, versandte Vorwarnungen und SLA-Brüche.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen PHP-Dateien.
- [x] Fristen werden exakt nach dem zugewiesenen SLA-Profil (Geschäftszeiten, Wochenenden, Feiertage) berechnet.
- [x] Rückfragen (`clarifications`) an den Antragsteller pausieren ausschließlich das anfragende Gate.
- [x] Liegezeiten beim Antragsteller fließen nicht in die Netto-Bearbeitungszeit der Prüfer ein, werden aber im Reporting als `applicant_wait_minutes` transparent dargestellt.
- [x] Stakeholder sehen im Gate-Review die eigene Zeit sowie die aggregierte Fremdverzögerung ohne Namensnennung anderer Fachbereiche.
- [x] Das mehrstufige Eskalationssystem versendet E-Mails via `mail_queue` bei definierten Schwellenwerten (Vorwarnung, Bruch, Nachlauf).
- [x] Das Service-Center hat einen vollständigen Überblick über alle Fristen aller Anträge.
- [x] Das Reporting-Dashboard (`/procurement/reporting`) visualisiert SLA-Quoten, Gate-Durchlaufzeiten und exportiert saubere CSV-Dateien.
- [x] `php bin/verify_docs.php` schließt fehlerfrei ab.
