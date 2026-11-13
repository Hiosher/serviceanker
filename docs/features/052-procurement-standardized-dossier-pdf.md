# [F-052] Standardisierung des Beschaffungs- & Compliance-PDF-Dossiers (Zentralisierte Governance & Vollständigkeitsstandard)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Architecture Management, Information Security Management, Supplier Management, Continual Improvement
* **Verwandte Features:** F-046 (Anwendungsbeschaffung & Software-Onboarding), F-047 (Test- & QS-Dokumentation), F-048 (E-Mail-Benachrichtigungsworkflow)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang konnten in einzelnen Beschaffungs-Blueprints individuelle Layout- und Kapitel-Optionen für das generierte PDF-Dossier konfiguriert werden (z. B. Ein-/Ausschalten des Intake-Fragebogens, der Gate-Details, der Betriebsauflagen oder des Signaturblocks). Dies führte in der Praxis zu heterogenen Dokumentationsständen und uneinheitlichen Revisionsnachweisen zwischen verschiedenen Fachabteilungen und Software-Klassen. Zudem waren manuelle Unterschriftszeilen im Dossier vorhanden, obwohl Freigaben und Quoren bereits digital und revisionssicher mit kryptografischen Prüfwerten dokumentiert sind.

Mit dieser Erweiterung wird die Erzeugung des PDF-Dossiers vereinheitlicht:
1. **Fester Vollständigkeitsstandard:** Jedes generierte PDF-Dossier wird nach einem standardisierten, maximal ausführlichen Schema mit lückenloser Dokumentation erzeugt (inkl. Steckbrief, Intake, allen Phasen & Gates inkl. übersprungener Prüfungen mit Bedingungsnachweis, konsolidierten Auflagen, Quorum-Einzelstimmen, Testprotokollen, Klärungsschleifen, verknüpften Folge-Artefakten, Anlagenverzeichnis mit SHA-256 Hashes sowie einer lückenlosen Chronologie/Audit-Historie der Statuswechsel).
2. **Entfall manueller Unterschriftenblöcke:** Analoge Signaturzeilen entfallen vollständig zugunsten des digitalen, revisionssicheren Prüfnachweises mit SHA-256 Integritätssiegel.
3. **Zentralisierung redaktioneller Metadaten:** Dokumententitel, Untertitel und Fußzeilentext werden nicht mehr pro Blueprint, sondern zentral in den allgemeinen Systemeinstellungen (`/admin/settings?tab=procurement`) gepflegt.
4. **Bereinigung des Blueprint-Designers:** Bereich 5 im Blueprint-Designer wird von PDF-Checkboxen befreit und fokussiert als „Abschluss & Benachrichtigungen“ auf die Empfängerliste der automatischen Dossier-Zustellung (`completion_recipients`).

### User Stories
* **Als Revisor / Informationssicherheitsbeauftragter (ISB)** möchte ich mich darauf verlassen können, dass jedes Beschaffungsdossier im System ausnahmslos denselben lückenlosen, maximal detaillierten Prüfungs- und Revisionsumfang aufweist, damit Compliance- und Audit-Anforderungen stets erfüllt sind.
* **Als IT-Administrator** möchte ich Dokumententitel, Untertitel und Fußzeilen des PDF-Dossiers zentral für die gesamte Organisation in den Systemeinstellungen definieren können, statt diese in dutzenden einzelnen Blueprints redundant pflegen zu müssen.
* **Als Prozessverantwortlicher / Blueprint-Designer** möchte ich im Blueprint-Formular von layoutbezogenen PDF-Details entlastet werden und mich ausschließlich auf Phasen, Gates und Benachrichtigungsempfänger konzentrieren.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Zentrale Konfiguration der Dossier-Texte unter `/admin/settings?tab=procurement` (`system.settings`) | – *(bestehende Berechtigung `system.settings`)* |
| **Teamlead** | Blueprint-Pflege ohne PDF-Schalter | – |
| **Agent** | Vorgangsbearbeitung & PDF-Export | – *(bestehende Berechtigung `procurement.pdf.export`)* |
| **Approver** | Gate-Entscheidung & Einsicht | – |
| **Requester** | Antragsansicht & Dossier-Download | – |
| **Revisor** | Vollständige Einsicht in auditierte Dossiers & PDF-Export | – *(bestehende Berechtigung `procurement.pdf.export`)* |

---

## 3. Datenbank-Design & Migrationen

Es sind keine neuen Tabellen erforderlich. Die zentralen redaktionellen Werte werden über die bestehende Tabelle `system_settings` persistiert:
* `procurement.pdf_document_title` (Standard: *Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung*)
* `procurement.pdf_document_subtitle` (Standard: *Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) & DSGVO*)
* `procurement.pdf_footer_text` (Standard: *ServiceAnker Compliance-Dossier | Vorgang: {request_number}*)

In bestehenden Blueprints bleibt das Feld `pdf_config_json` in der Datenbank erhalten (Speicherung von `completion_recipients` zur Abwärtskompatibilität).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **DTOs (`App\DTOs\Procurement\*`):**
  * `SaveProcurementBlueprintDto`: Bleibt mit `$pdfConfig` abwärtskompatibel, transportiert künftig standardmäßig `completion_recipients`.
* **Services / Helper:**
  * `AppProcurementPdfService`: Zentrale Standardisierung der Dossier-Generierung, Auslesen der Systemeinstellungen via Repository/Service, Entfernung der Signaturblöcke, Hinzufügen der Status-Chronologie (`AuditLogRepository`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Services\AppProcurementPdfService`:**
  * Liest System-Defaults aus `system_settings`.
  * Generiert stets alle 10 Standard-Abschnitte:
    1. Titelbanner & Metadaten
    2. Steckbrief & Rahmendaten (Executive Summary inkl. TCO, Zuständigkeiten)
    3. Fachliche Bedarfsbegründung & Eingangsangaben (Intake- und Governance-Felder)
    4. Fach-, Sicherheits- & Compliance-Prüfungen (Gates nach Phasen strukturiert, inkl. übersprungener Gates mit Begründung, Checklisten, Notizen und Auflagen)
    5. Konsolidierte Betriebsauflagen
    6. Revisionssichere Freigabe- & Entscheidungstabelle inkl. Einzelstimmen
    7. Test- & Qualitätssicherungs-Protokoll (mit Revisionsvermerk bei leerem Stand)
    8. Dokumentierte Klärungsschleifen & Netto-SLA-Pausen (mit Revisionsvermerk bei leerem Stand)
    9. Verknüpfte Betriebs-Artefakte & Anlagenverzeichnis mit SHA-256 Hashes (mit Revisionsvermerk bei leerem Stand)
    10. Chronologie & Audit-Trail der Statuswechsel (aus `audit_logs`)
  * Schließt mit kryptografischem Integritätssiegel (SHA-256) und Erzeugungszeitstempel ab.
  * Kein Signaturblock.
* **`App\Controllers\Admin\SystemSettingsController`:**
  * Neuer Endpunkt `POST /admin/settings/procurement-pdf` zum Speichern der Standardtexte inkl. `AuditLogRepository`-Protokollierung (`system_settings`).

---

## 6. Controller, Views & API-Endpunkte

* **`App\Controllers\Admin\SystemSettingsController`:**
  * Erweiterung um Anzeige und Speichern der Procurement-PDF-Einstellungen im Tab `procurement`.
* **`views/admin/settings/index.php`:**
  * Neuer Tab `tab-procurement` („Beschaffung & Compliance-PDF“) mit Formular für Titel, Untertitel und Fußzeile.
* **`views/admin/procurement_blueprints/form.php`:**
  * Bereich 5 umbenannt zu „5. Abschluss & Benachrichtigungen“.
  * Checkboxen und Footer-Feld entfernt; ausschließlich Empfängerliste für Dossier-Zustellung.
* **`app/Config/routes.php`:**
  * Route `POST /admin/settings/procurement-pdf` registrieren.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen betroffenen PHP-Dateien.
- [x] Blueprint-Designer speichert erfolgreich ohne PDF-Checkboxen.
- [x] Systemeinstellungen `/admin/settings?tab=procurement` persistieren Titel, Untertitel und Fußzeilentext revisionssicher im Audit-Log.
- [x] Maximale Detailtiefe & Gestaltungsqualität im PDF-Dossier: Automatische Datenbank- und Blueprint-Fallbacks garantieren, dass Testfälle (inkl. Soll-Verhalten, Ist-Ergebnis, Bildnachweisen und QS-Statistiken), Prüfentscheidungen, Auflagen und Klärungsschleifen auch bei unvollständigen Aufrufparametern lückenlos im Dokument gerendert werden. Die visuelle Gestaltung folgt den Design-Tokens aus `docs/gui_guidelines.md` (Farbpalette, semantische Status-Badges, Kartenrahmen, Zebra-Steckbriefzeilen) und bricht überlange Eingabewerte in allen Kapiteln dynamisch mehrzeilig um (ohne Abschneiden durch `truncate`).
- [x] Das generierte PDF-Dossier enthält stets alle 10 Kapitel inklusive Statuswechsel-Chronologie.
- [x] Es wird kein manueller Signaturblock mehr gerendert.
- [x] `php bin/verify_docs.php` läuft erfolgreich ohne Fehler durch.
