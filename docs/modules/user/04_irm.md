# Modul-Handbuch (Benutzer): 04. Identity & Rights Management (IRM / IGA)

> **Version:** 1.4.0  
> **Zielgruppe:** Requester, Approver (Vorgesetzte & Fachverantwortliche), Agent, Teamlead, Revisor, Admin  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::IRM` (`irm`)  
> **Verwandte Dokumente:** [Admin-Handbuch: IRM](../admin/04_irm.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Identity & Rights Management (`irm`)** bildet ein vollwertiges Identity Governance & Administration (IGA) System innerhalb von ServiceAnker. Es verknüpft **organisatorische Stellen** mit **anwendungsbezogenen Soll-Berechtigungskonzepten**, steuert den mehrstufigen Antrags- und Genehmigungsprozess (`IRM#`), automatisiert JML-Prozesse (*Joiner, Mover, Leaver*), gleicht reale Zielsystem-Exporte (Soll-Ist-Abgleich) ab und unterstützt regelmäßige **Rezertifizierungskampagnen** nach ISO 27001 / BAIT / VAIT.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Berechtigungen beantragen (Self-Service)** | `/irm/request` | `AccessRequestController` | Requester, Agent, Teamlead |
| **Meine aktiven Berechtigungen & Anträge** | `/irm/my-access` | `AccessRequestController` | Alle Benutzer |
| **Team-Berechtigungen (Führungskräfte)** | `/irm/team-access` | `AccessRequestController` | Approver (Vorgesetzte), Teamlead |
| **Berechtigungskatalog & Sollkonzepte** | `/irm/entitlements` | `EntitlementController` | Agent, Teamlead, Approver, Revisor |
| **Provisionierungs-Schnittstellen (Webhooks & ServiceAnker)** | `/irm/entitlements/connectors` | `ProvisioningConnectorController` | Teamlead, Revisor (Lesen), Admin |
| **Organisatorische Stellen & Hierarchie** | `/irm/positions` | `PositionController` | Teamlead, Approver, Revisor, Admin |
| **Zielsystem-Import & Soll-Ist-Abgleich** | `/irm/actual-entitlements` | `TargetSystemImportController` | Agent, Teamlead, Revisor, Admin |
| **Rezertifizierungskampagnen (Access Review)** | `/irm/certification` | `CertificationController` | Approver, Teamlead, Revisor, Admin |
| **Provisionierungs-Queue (Umsetzung)** | `/irm/queue` | `ProvisioningQueueController` | Agent, Teamlead, Admin |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Stellenbasiertes Sollkonzept vs. Einzelantrag
* **Organisatorische Stelle (`OrgPosition`):** Jede Stelle im Organigramm (z. B. *Senior Sachbearbeiter Kreditbuchhaltung*) besitzt eine Vorgesetzten-Stelle sowie ein definiertes **Soll-Berechtigungsprofil** (Basisrechte, die jeder Inhaber dieser Stelle automatisch erhält).
* **Anwendungsberechtigung (`Entitlement`):** Einzelrecht innerhalb eines Zielsystems / CMDB-Anwendungs-CIs (z. B. *SAP FI – Zahlungslauf freigeben*) mit Kritikalitätseinstufung (*Niedrig*, *Mittel*, *Hoch*, *Kritisch*) und ggf. Vier-Augen-/SoD-Kennzeichnung (*Segregation of Duties*).
* **Herkunft einer Berechtigung:**
  * `role_based` (Aus dem Sollkonzept der zugewiesenen Stelle)
  * `direct_request` (Individuell beantragtes und genehmigtes Zusatzrecht `IRM#YYYY-MM-DD-lfd.Nummer`).

### 2.2 Der 2-stufige Genehmigungs- & Provisionierungs-Workflow

```mermaid
stateDiagram-v2
    [*] --> pending_manager : Antrag eingereicht (IRM#)
    pending_manager --> pending_owner : 1. Stufe (Linienvorgesetzter) genehmigt
    pending_manager --> rejected : Vorgesetzter lehnt ab
    pending_owner --> approved : 2. Stufe (Fachverantwortlicher / Data Owner) genehmigt
    pending_owner --> rejected : Fachverantwortlicher lehnt ab
    approved --> provisioning : Einreihung in Provisioning-Queue
    provisioning --> active : Automatisch (LDAP/SCIM) oder manuell provisioniert
    active --> revoked : Entzug (Stellenwechsel / Ablaufdatum / Rezertifizierung)
```

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Berechtigungen einsehen & beantragen
1. **Eigene Rechte prüfen (`/irm/my-access`):**
   * Hier siehst du transparent alle dir aktuell zugewiesenen Berechtigungen (getrennt nach Stellen-Sollkonzept und Einzelanträgen) sowie deren Gültigkeitsdauer.
2. **Neue Berechtigung beantragen (`/irm/request`):**
   * Wähle zuerst den **Berechtigungsempfänger** (eine organisatorische Stelle oder eine Einzelperson als Sonderrecht).
   * Wähle anschließend **Anwendung / System** (es werden nur Systeme mit aktiven Berechtigungen gelistet; bereits vollständig abgedeckte Anwendungen erscheinen ausgegraut) und die **gewünschte Berechtigung / Rolle** (verfügbare Rechte stehen oben, bereits im Sollkonzept enthaltene, aktive oder laufend beantragte Rechte erscheinen abgetrennt und ausgegraut darunter; abgelaufene und entzogene Rechte bleiben wieder wählbar).
   * Lege die **Gültigkeitsdauer** (*Dauerhaft* oder *Befristet bis Stichtag*) sowie die **fachliche Begründung** fest (bei Einzelpersonen zusätzlich die gesonderte Begründung für das Sonderrecht).
   * Klicke auf **Berechtigungsantrag einreichen**. Du erhältst eine Vorgangsnummer im Format `IRM#YYYY-MM-DD-lfd.Nummer`.

### 3.2 Für Vorgesetzte & Fachverantwortliche (Approver): Anträge prüfen & rezertifizieren
1. **Zweistufige Antragsfreigabe (`/irm/team-access` bzw. `/orders`):**
   * **Stufe 1 (Disziplinarischer Vorgesetzter):** Prüft die organisatorische Notwendigkeit für den Mitarbeiter.
   * **Stufe 2 (Fachverantwortlicher / Data Owner der Applikation):** Prüft Kritikalität, Lizenzverfügbarkeit und eventuelle Funktionstrennungskonflikte (SoD).
2. **Team-Übersicht nutzen (`/irm/team-access`):**
   * Als Führungskraft siehst du auf einen Blick, welche Mitarbeiter deines Teams über welche Rechte verfügen, und kannst nicht mehr benötigte Einzelrechte jederzeit per **Entzug anfordern** widerrufen.
3. **Rezertifizierungskampagne bearbeiten & Turnus-Planung nutzen (`/irm/certification`):**
   * Öffne im Reiter **Kampagnen** eine laufende Kampagne (z. B. *„Rezertifizierung ERP-System (H1/2026)“*) – inklusive Kennzeichnung, ob sie automatisch aus einem Turnus oder manuell gestartet wurde.
   * Entscheide für jede aufgelistete Berechtigung einzeln oder über die Sammelauswahl: **Bestätigen (Weiterhin erforderlich)** oder **Entziehen** (mit Pflichtkommentar bei Sonderrechts-Prüfungen). Fehlende Soll-Berechtigungen kannst du während eines Soll-Soll-Reviews (bzw. in Phase 1 einer zweistufigen Kombi-Kampagne) direkt über **Soll-Berechtigung nacherfassen** (Stelle oder Einzelperson, nur dokumentieren oder inkl. Provisionierung) ergänzen oder bei Bedarf neue CI-Berechtigungen anlegen; bei leeren Systemen lässt sich alternativ begründet **Null-Soll** bestätigen.
   * Bei zweistufigen **Kombi-Kampagnen (`Soll-Soll + Soll-Ist`)** schließt du nach vollständiger Phase-1-Prüfung den Soll-Soll-Teil verbindlich ab und startest Phase 2 (*Soll-Ist*) gegen den Zielsystem-Snapshot: Phase 1 bleibt schreibgeschützt im Prüfprotokoll erhalten, bestätigte konforme Rechte werden automatisch übernommen, und bei null offenen Abweichungen schließt die Kampagne sofort ab.
   * Bei einem Widerruf erzeugt ServiceAnker automatisch einen Deprovisionierungs-Auftrag in der Queue; nach vollständigem Abschluss einer Kampagne (bei Kombi-Kampagnen nach Phase 2) wird ein hinterlegter Rezertifizierungs-Turnus automatisch auf den nächsten festen Kalender-Stichtag weitergeschaltet.
   * Im Reiter **Turnus-Planung** (`/irm/certification?tab=schedules`) sowie direkt auf der Detailseite jeder Anwendung (`/cmdb/{id}`) siehst du die Compliance-Ampel aller relevanten Systeme (*Ja & Ungeprüft* beim Merkmal *Berechtigungssystem*), kannst Systeme als *Ja / Ungeprüft / Nein* klassifizieren, als Fachverantwortlicher den Prüf-Turnus (quartalsweise, halbjährlich, jährlich) inkl. Kampagnentyp (*Soll-Soll*, *Soll-Ist*, *Kombi*) für eigene Anwendungen pflegen, fällige Kampagnen mit einem Klick starten und den Planungsstand als CSV exportieren.

### 3.3 Für Berechtigungsmanager & IT-Bearbeiter (Agents): Provisionierung & Soll-Ist-Abgleich
1. **Provisionierungs-Queue abarbeiten (`/irm/queue`):**
   * Während LDAP-/Active-Directory-Gruppen und angebundene Anwendungs-Webhooks über den Hintergrund-Worker vollautomatisch geschaltet werden, erzeugen manuelle Zielsystem-Aufträge (Verleihung *Grant* oder Entzug *Revoke*) ein direkt in `/irm/queue` verlinktes Service-Request-Ticket für den Berechtigungsmanager.
   * Schlägt ein automatischer Auftrag fehl, kannst du ihn über **Wiederholen** erneut ausführen oder über **Manuell beauftragen** direkt in ein verlinktes manuelles Arbeitsticket überführen.
2. **Zielsystem-Ist-Daten importieren & abgleichen (`/irm/actual-entitlements`):**
   * Lade einen aktuellen Berechtigungsexport (CSV) aus dem Zielsystem hoch; bestehende Spalten-Mapping-Vorlagen können unter `/irm/actual-entitlements/templates` jederzeit bearbeitet werden.
   * ServiceAnker berechnet sofort das **Delta zwischen Soll (IRM) und Ist (Zielsystem)**:
     * **Schatten-Berechtigungen (Orphaned / Unapproved):** Im Zielsystem vorhanden, aber ohne gültige IRM-Genehmigung → per 1-Klick Entzugs-Auftrag erzeugen oder nachdokumentieren.
     * **Fehlende Berechtigungen (Missing in Target):** Im IRM genehmigt, aber im Zielsystem noch nicht eingerichtet → Nachprovisionierung anstoßen.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Aufträge & Anträge (`15_self_service_orders`):** Alle IRM-Anträge, offenen Freigaben und Provisionierungs-Aufgaben erscheinen gebündelt auch in der schlanken Auftragsansicht `/orders`.
* **CMDB (`03_cmdb`) & Anwendungsbeschaffung (`13_app_procurement`):** Jede Berechtigung ist mit dem jeweiligen Anwendungs-CI in der CMDB verknüpft. Beim Go-Live einer neuen Anwendung aus der Beschaffung können Initial-Berechtigungen direkt im IRM angelegt werden.
* **JML-Lebenszyklus (`/irm/positions` & `cron_irm_lifecycle.php`):** Eintritte (*Joiner*), Stellenwechsel (*Mover*), das Beenden einzelner Zweitstellen sowie Austritte (*Leaver*) werden direkt über die Stellenverwaltung unter `/irm/positions` erfasst. ServiceAnker berechnet sofort das Berechtigungs-Delta, entzieht veraltete Stellenrechte bzw. bei Austritt sämtliche Rechte (inkl. Sonderrechte) und widerruft abgelaufene befristete Rechte über `cron_irm_lifecycle.php` pünktlich zum Stichtag.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum sollte ich Berechtigungen bevorzugt im Stellen-Sollkonzept statt als Einzelantrag pflegen?**  
  Rechte im Sollkonzept einer Stelle (`/irm/positions`) werden bei Neueintritten und Abteilungswechseln vollautomatisch zugewiesen und bei Stellenwechsel automatisch wieder entzogen – das spart manuelle Einzelanträge und verhindert Rechte-Wildwuchs (*Privilege Creep*).
* **Was passiert, wenn das IRM-Modul deaktiviert ist, aber organisatorische Stellen für die Anwendungsbeschaffung benötigt werden?**  
  ServiceAnker stellt in diesem Fall unter `/admin/settings?tab=positions` automatisch eine schlanke Fallback-Verwaltung für organisatorische Stellen bereit.
* **Darf ich meinen eigenen Berechtigungsantrag selbst genehmigen, wenn ich gleichzeitig Data Owner bin?**  
  Nein. Das technische Vier-Augen-Prinzip verhindert jede Selbstfreigabe; in diesem Fall muss dein Stellvertreter oder die nächsthöhere Instanz entscheiden.
