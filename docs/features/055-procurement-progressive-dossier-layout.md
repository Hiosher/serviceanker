# [F-055] Anwendungsbeschaffung: Progressives Dossier-Layout, Intake-Konsolidierung & LIFO-Phasen-Verlagerung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Architecture Management, Information Security Management, Continual Improvement
* **Verwandte Features:** F-046 (Anwendungsbeschaffung Core), F-047 (Test- & QS-Dokumentation), F-048 (Workflow-Benachrichtigungen), F-049 (Neuantrag aus Vorlage), F-052 (PDF-Freigabedossier), F-053 (SLA & Prozess-Reporting)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Anwendungsbeschaffungsverfahren (`/app-procurement/{id}`) waren die vom Antragsteller eingegebenen Angaben bisher unübersichtlich über die Seite verteilt: Basis-Stammdaten (Titel, Hersteller, Rollen) standen im Kopfbereich, während der strukturierte Fachfragebogen (Intake-Felder) erst ganz unten am Ende der Seite aufgeführt wurde. Zudem blieben alle Prüfphasen (auch bereits vor Wochen entschiedene) im unteren Arbeitsbereich stehen, was bei mehrstufigen Beschaffungsprozessen zu langen Scrollwegen führte und den Fokus von den aktuell aktiven Prüf-Gates ablenkte.

Mit F-055 wird das Dossier in ein **progressiv wachsendes Freigabedossier** transformiert:
1. **Intake-Konsolidierung:** Alle Antrags- und Fragebogendaten des Antragstellers werden direkt im oberen Dossier-Kopfbereich gebündelt. Die redundante untere Intake-Box entfällt.
2. **Prioritäres Prüfer-Cockpit:** Das Fachprüfer-Cockpit („Mein Prüf-Fokus“) wird ganz oben als prominenter Action-Banner platziert, sobald dem angemeldeten Benutzer ein aktives Gate zugewiesen ist.
3. **Progressive Phasen-Verlagerung:** Sobald eine Prüfphase vollständig entschieden ist (freigegeben, mit Auflagen freigegeben oder abgelehnt), verlässt sie den unteren Arbeitsbereich und wandert chronologisch in den Dossier-Körper des Kopfbereichs. Dort steht der schreibgeschützte Prüfbericht mit Fokus auf den erfassten fachlichen Inhalten und Formularwerten sowie dezentem Prüfer-Vermerk.
4. **LIFO-Wiedereröffnung (Last-In-First-Out):** Um Prozessbrüche zu verhindern, darf immer nur die **zuletzt geschlossene Phase** wiedereröffnet werden. Bei Wiedereröffnung wandert die Phase sofort automatisch aus dem oberen Dossierbereich zurück nach unten in den aktiven Arbeitsbereich.
5. **Konsolidierte Kommunikation:** Allgemeine Verfahrenskommunikation und Netto-SLA-Klärungsschleifen werden am Seitenende in einem zusammenhängenden Kommunikationsbereich vereint.

### User Stories
* **Als Fachprüfer** möchte ich meine anstehenden Aufgaben sofort ganz oben als Aktions-Banner sehen und im Dossier-Kopf alle bisherigen Angaben und Phasenberichte kompakt nachvollziehen können, damit ich meine Prüfung ohne langes Scrollen durchführen kann.
* **Als Antragsteller & Revisor** möchte ich alle Angaben des Antrags (Stammdaten + Intake) sowie das schrittweise wachsende Gesamtdossier übersichtlich von oben nach unten lesen können.
* **Als Prozessverantwortlicher / Admin** möchte ich verhindern, dass ältere Vorstufen willkürlich wiedereröffnet werden, während nachfolgende Fachprüfungen bereits abgeschlossen sind (strikte LIFO-Garantie).

---

## 2. Rollen & Berechtigungen (RBAC)

Das Feature nutzt das bestehende RBAC- und Berechtigungssystem von ServiceAnker; es werden keine neuen Permission-Slugs benötigt.

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff, Einsicht aller Phasen, Gate-Wiedereröffnung (unter Beachtung der LIFO-Regel) | `procurement.manage`, `procurement.gate.reopen` |
| **Teamlead** | Einsicht aller Vorgänge des Service-Centers, Gate-Bearbeitung, Wiedereröffnung | `procurement.view`, `procurement.gate.reopen` |
| **Agent / Prüfer** | Prominenter Action-Banner bei zugewiesenen Gates, Einsicht des wachsenden Dossiers | `procurement.view`, `procurement.gate.decide` |
| **Requester** | Vollständige Einsicht in eigene Antragsdaten (oben) und Prüfhistorie | `procurement.view` (eigene Vorgänge) |
| **Revisor** | Lesender Zugriff auf das chronologische Prüfprotokoll und Audit-Trail | `procurement.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Es sind **keine Schema-Änderungen an der Datenbank** erforderlich. Sämtliche erforderlichen Informationen existieren bereits in:
* `app_procurements.intake_data` (JSON-Feld für strukturierte Antragsdaten)
* `app_procurement_gate_instances` (Phasen, Status, Formularwerte, Entscheidungen, Bearbeiter, Timestamps)
* `app_procurement_clarifications` (Rückfragen & SLA-Pausen)
* `app_procurement_comments` (Verfahrenskommunikation & Historie)

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Enums (`App\Enums\*`):**
  * Bestehende Enums `ProcurementStatus`, `ProcurementGateStatus`, `ProcurementAction` bleiben unverändert in Nutzung.
* **Models (`App\Models\*`):**
  * `AppProcurementRequest`: Hält Stammdaten und `intakeData`.
  * `AppProcurementGateInstance`: Stellt Methoden wie `isDecided()`, `isActionable()`, `isSatisfied()`, `isReopened()` bereit.
* **Data Transfer Objects (`App\DTOs\*`):**
  * `ReopenGateDto`: Unverändert für die Wiedereröffnung mit Pflichtbegründung.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

### Anpassung in `AppProcurementService::reopenGate` (LIFO-Regel)
1. **LIFO-Validierung:**
   Vor dem Ausführen der Wiedereröffnung prüft der Service anhand der Gates und Phasen-Reihenfolge (`stage_order`), ob es sich bei der Phase des betroffenen Gates um die **zuletzt geschlossene Phase** handelt:
   * Gibt es nachgelagerte Phasen (`stage_order > targetStageOrder`), die bereits abgeschlossen oder in Bearbeitung sind, wird die Wiedereröffnung mit einer `ValidationException` abgelehnt:  
     *„Es kann nur die zuletzt geschlossene Phase wiedereröffnet werden. Nachgelagerte Phasen müssen zuvor zurückgesetzt werden.“*
2. **DAG-Aktualisierung & Statusanpassung:**
   * Nach der Wiedereröffnung des Gates in der zuletzt geschlossenen Phase wird dieses wieder `PENDING`.
   * Der Zustand der Phase wechselt von „abgeschlossen“ zu „in Bearbeitung“.
   * Die Phase verlässt dadurch automatisch den oberen Dossierbereich und wird im View unten wieder als aktive Arbeitsphase dargestellt.
3. **Audit-Trail (`AuditLogRepository`):**
   * Die Wiedereröffnung wird weiterhin atomar in derselben Transaktion im Audit-Log mit `procurement.gate.reopened` inklusive Begründung und Reopen-Zähler protokolliert.

---

## 6. Controller, Views & GUI-Architektur

### Web-Controller (`App\Controllers\AppProcurementController`)
* In `show()`: Aufbereitung der Phasen in zwei strukturierte Gruppen:
  1. `$completedStages`: Vollständig entschiedene Phasen (chronologische Liste für das obere Dossier).
  2. `$activeOrPendingStages`: Noch offene, wartende oder gerade aktive Phasen (für den unteren Arbeitsbereich).
  3. `$latestClosedStageKey`: Identifikation der zuletzt geschlossenen Phase zur selektiven Aktivierung der Reopen-Aktion im UI.

### View-Layout (`views/procurement/show.php`)
1. **Ganz oben (Vor Kopfkarte):**
   * Prominentes `Fachprüfer-Cockpit` (`alert alert-info` / Callout), wenn der aktuelle Benutzer aktive Gates hat.
2. **Dossier-Kopfkarte:**
   * Basis-Metadaten (Nummer, Titel, Version, Hersteller, Status).
   * Verantwortliche Rollen (Antragsteller, Business Owner, Fachl./Techn. Admin).
   * **Neu:** Einklappbarer Bereich `Stammdaten & Fachfragen des Antragstellers (Intake)`.
   * **Neu:** Unterbereich `Abgeschlossene Phasen & Prüfberichte`:
     * Chronologische Darstellung aller bisher abgeschlossenen Phasen.
     * Fokus auf den erfassten Informationen, Checklistenwerten und Auflagen.
     * Kompakter Vermerk: Wer hat wann entschieden?
     * Reopen-Formular nur an der zuletzt geschlossenen Phase (sofern Berechtigung vorhanden und Vorgang nicht terminal).
     * Abgelehnte Phasen mit deutlicher roter Signalisierung der Ablehnungsbegründung.
3. **Zentraler Bereich:**
   * Konsolidierte Betriebsauflagen (falls vorhanden).
   * Zentraler Dokumentenpool (TOMs, AVV, Zertifikate).
4. **Unterer Arbeitsbereich:**
   * Nur noch die **aktiven, wartenden oder wiedereröffneten Phasen** mit interaktiven Prüf- und Freigabeformularen.
5. **Seitenabschluss:**
   * Bündelung von **Dokumentierte Rückfragen (Klärungsschleifen)** und **Verfahrenskommunikation & Kommentare** in einem gemeinsamen Kommunikations-Abschnitt.
   * Die alte redundante Intake-Box ganz unten entfällt.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen PHP-Dateien.
- [x] Intake-Fragen und -Werte werden oben im Dossier-Kopfbereich vollständig mit Labels dargestellt.
- [x] Die redundante Box ganz unten ist entfernt.
- [x] Aktive Prüf-Gates des angemeldeten Benutzers erscheinen ganz oben als Aktions-Banner.
- [x] Vollständig entschiedene Phasen wandern in die Dossier-Kopfkarte; unten erscheinen nur noch offene/aktive Phasen.
- [x] Abgelehnte Phasen wandern ebenfalls nach oben mit roter Hervorhebung der Ablehnungsbegründung.
- [x] LIFO-Regel: Nur Gates der zuletzt geschlossenen Phase bieten eine Wiedereröffnung an. Ältere Phasen können nicht wiedereröffnet werden (Validierungsfehler im Service).
- [x] Bei Wiedereröffnung eines Gates wandert die Phase sofort zurück nach unten in den aktiven Arbeitsbereich.
- [x] Unit-Tests unter `tests/Unit/AppProcurementProgressiveDossierTest.php` verifizieren die LIFO-Logik und Phasen-Gruppierung.
- [x] `php bin/verify_docs.php` meldet Erfolg (Exit-Code 0).
