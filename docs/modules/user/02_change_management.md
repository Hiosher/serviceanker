# Modul-Handbuch (Benutzer): 02. Enterprise Change Management (ECM)

> **Version:** 1.4.0  
> **Zielgruppe:** Agent, Teamlead, Approver (CAB), Asset Manager, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::CHANGE_MANAGEMENT` (`change_management`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Change Management](../admin/02_change_management.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Enterprise Change Management (`change_management`)** steuert die kontrollierte, risikoarme Planung, Bewertung, Genehmigung und Umsetzung von Änderungen an der IT-Infrastruktur, Applikationen und Services nach ITIL v4 (*Change Enablement*). Es unterstützt verschiedene Change-Modelle, mehrstufige CAB-Abstimmungen (Change Advisory Board), einen visuellen Change-Kalender mit Echtzeit-Kollisionsprüfung sowie die automatische Schaltung von Wartungsfenstern auf der Statusseite.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Change-Übersicht (RFC-Liste)** | `/changes` | `ChangeController` | Agent, Teamlead, Approver, Revisor |
| **Change-Kalender & Wartungsfenster** | `/changes/calendar` | `ChangeController` | Agent, Teamlead, Approver, Revisor |
| **Neuen Änderungsantrag (RFC) anlegen** | `/changes/create` | `ChangeController` | Agent, Teamlead |
| **Change-Detailansicht & Phasensteuerung** | `/changes/{id}` | `ChangeController` | Agent, Teamlead, Approver, Revisor |
| **CAB-Voting (Zustimmen / Ablehnen)** | `/changes/{id}/vote` | `ChangeController` | Approver (CAB), Teamlead |
| **Phasenübergang & PIR dokumentieren** | `/changes/{id}/advance`, `/changes/{id}/pir` | `ChangeController` | Agent, Teamlead |
| **Echtzeit-Kollisionsprüfung (API)** | `/api/changes/conflicts` | `ChangeApiController` | Agent, Teamlead, Approver |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Change-Klassifizierungen & Ausbringungstypen
Jeder Request for Change (`CHG#YYYY-MM-DD-lfd.Nummer`) wird nach Risikoprofil und Änderungsumfang klassifiziert:
* **Standard Change (Vorab genehmigt):** Niedriges Risiko, wiederkehrende Routineänderung auf Basis einer freigegebenen Vorlage – durchläuft kein manuelles CAB-Voting.
* **Normal Change:** Reguläre Änderung (z. B. Release, Datenbank-Upgrade, Firewall-Regelwerk), die eine formale Risikobewertung und Freigabe durch das **Change Advisory Board (CAB)** erfordert.
* **Emergency Change (Notfallpatch):** Dringende Änderung zur Behebung einer kritischen Großstörung oder akuten Sicherheitslücke im beschleunigten Fast-Track-Verfahren (ECAB).
* **Zielbezug (CIs vs. Ausbringungstyp):** Ein Change kann entweder konkreten **CMDB-Assets** (z. B. `srv-erp-01`) oder einem übergreifenden **Ausbringungstyp** (z. B. *Microsoft Intune Rollout*, *Active Directory GPO*, *CI/CD Cloud Pipeline*) zugeordnet werden.

### 2.2 Der 7-Phasen-Lebenszyklus eines Changes (`ChangePhase`)

```mermaid
stateDiagram-v2
    [*] --> draft : RFC angelegt
    draft --> assessment : Einreichen zur Prüfung
    assessment --> cab_approval : Risikobewertung abgeschlossen
    assessment --> scheduled : Standard Change (Auto-Freigabe)
    cab_approval --> scheduled : CAB-Quorum erreicht
    cab_approval --> rejected : CAB-Veto / Ablehnung
    scheduled --> implementation : Wartungsfenster gestartet
    implementation --> pir : Rollout / Rollback beendet
    pir --> closed : PIR dokumentiert & abgeschlossen
```

1. **Entwurf (`draft`):** Ausarbeitung von Umsetzungsplan, Backout-/Rollback-Plan und Zeitfenster.
2. **Risikobewertung (`assessment`):** Technische Prüfung auf Abhängigkeiten, Blast-Radius und Termin-Kollisionen.
3. **CAB-Freigabe (`cab_approval`):** Abstimmung durch die benannten CAB-Mitglieder (oder deren Stellvertreter).
4. **Eingeplant (`scheduled`):** Freigegeben und fest im Change-Kalender terminiert.
5. **In Umsetzung (`implementation`):** Aktive Durchführung während des Wartungsfensters.
6. **Review / PIR (`pir`):** Nachbetrachtung (*Post-Implementation Review*) – Prüfung, ob das Änderungsziel ohne Seiteneffekte erreicht wurde.
7. **Abgeschlossen (`closed`):** Revisionssicher archivierter Change.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Bearbeiter & Change-Einreicher (Agents & Teamleads): RFC erstellen & durchführen
1. **Änderungsantrag erfassen (`/changes/create`):**
   * Wähle optional eine **Change-Vorlage** sowie den **Change-Typ** (*Standard*, *Normal*, *Emergency*) und die Change-Art (*Release*, *Update*, *Wartung*, *Notfallpatch*).
   * Definiere das geplante **Start- und Endzeitfenster** (`scheduled_start`, `scheduled_end`).
   * Wähle die betroffenen **CMDB-Assets** oder den **Ausbringungstyp** aus.
   * **Pflichtangaben für die Qualitätssicherung:** Beschreibe präzise den **Implementierungsplan**, die **Risiko- & Auswirkungsanalyse** sowie den **Rollback-/Backout-Plan** (wie wird der Ursprungszustand bei Fehlschlag innerhalb des Wartungsfensters wiederhergestellt?).
2. **Kollisionsprüfung im Change-Kalender beachten (`/changes/calendar`):**
   * Bereits bei der Terminwahl prüft ServiceAnker automatisch, ob im selben Zeitraum andere Changes auf denselben CMDB-Assets, abhängigen Downstream-Systemen oder innerhalb einer Veränderungssperre (*Change Freeze*) liegen, und zeigt Warnhinweise an.
3. **Umsetzung & Post-Implementation Review (`/changes/{id}`):**
   * Starte zu Beginn des Wartungsfensters die Phase **In Umsetzung (`implementation`)**.
   * Nach Abschluss der Arbeiten wechselst du in die Phase **Review (`pir`)**, wählst das Ergebnis (*Erfolgreich*, *Erfolgreich mit Nacharbeiten* oder *Fehlgeschlagen / Rollback durchgeführt*), dokumentierst die Erkenntnisse und schließt den Change ab (`closed`).

### 3.2 Für CAB-Mitglieder & Genehmiger (Approver): Changes bewerten & abstimmen
1. Öffne den Change über deine Genehmigungs-Übersicht oder den E-Mail-Link (`/changes/{id}`).
2. Prüfe insbesondere:
   * Ist der **Rollback-Plan** realistisch und vollständig beschrieben?
   * Zeigt die **SACM-Topologie / Blast-Radius-Analyse** kritische abhängige Business-Services?
   * Gibt es im **Change-Kalender** Überschneidungen mit anderen Wartungen?
3. Gib im Bereich **CAB-Abstimmung** dein Votum (**Zustimmen** oder **Ablehnen**) inklusive fachlicher Begründung ab. Bei einer begründeten Ablehnung (Veto) wird der Change gestoppt und zur Überarbeitung markiert.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Statusseite & Wartungsfenster (`07_status_page`):** Beim Einplanen eines Changes kann die Option *„Wartungsfenster auf Status-Page veröffentlichen“* aktiviert werden. Während des Fensters pausieren die Netto-SLAs betroffener Tickets automatisch.
* **CMDB & SACM (`03_cmdb`):** Genehmigte Changes können geplante Attributänderungen (z. B. neue Betriebssystem- oder Release-Version) beim Abschluss automatisch in die CMDB und in eine neue SACM-Baseline zurückschreiben (sowie per Outbound-Write-Back an externe CMDBs wie i-doit übertragen). Ist die CMDB deaktiviert, funktionieren Changes vollständig über konfigurierbare Ausbringungstypen.
* **Schwachstellenmanagement (`16_vulnerability_management`):** Auf der Change-Detailseite (`/changes/{id}`) werden verknüpfte Schwachstellen-Findings (`VUL#`) und Patch-Kampagnen (`VCMP#`) entsprechend deiner Berechtigungen und Service-Center-Zuständigkeit direkt angezeigt. Beim erfolgreichen Abschluss eines Changes wechseln verknüpfte Findings automatisch auf *Prüfung ausstehend (Re-Scan)*.
* **Problem Management (`09_problem_management`) & Anwendungsbeschaffung (`13_app_procurement`):** Aus einer abgeschlossenen Ursachenanalyse (Known Error) oder einer freigegebenen Anwendungsbeschaffung lässt sich direkt ein vorausgefüllter RFC erzeugen.
* **Eigenständiger Betrieb & optionale Ticket-Verknüpfung:** Change Management läuft vollständig unabhängig vom Ticketing-Modul. Ist Ticketing zusätzlich aktiv, können Incidents oder Serviceanfragen optional lose mit einem Change verknüpft werden. Aus der Change-Detailseite (`/changes/{id}`) lassen sich zudem direkt E-Mails senden, deren Antworten anhand der `[CHG#...]`-Nummer automatisch wieder dem Change zugeordnet werden. Endanwender können über freigegebene Change-Vorlagen eigene Änderungsanforderungen einreichen und deren Status auch unter `/orders` verfolgen.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Wann darf ein Emergency Change gewählt werden?**  
  Ausschließlich bei akuten P1-Großstörungen oder kritischen Zero-Day-Schwachstellen, bei denen ein Abwarten des regulären CAB-Zyklus unmittelbaren Geschäftsschaden verursachen würde. Auch beim Emergency Change wird die Dokumentation im PIR zwingend nachgeholt.
* **Warum kann ich einen Change nicht in die Phase „CAB-Freigabe“ überführen?**  
  Für Normal Changes prüft ServiceAnker vor dem Phasenwechsel, ob ein **Rollback-Plan**, ein **Implementierungsplan** und ein gültiges **Durchführungszeitfenster** hinterlegt sind.
* **Was passiert bei einer Kollisionswarnung im Change-Kalender?**  
  Eine Kollisionswarnung blockiert das Speichern nicht hart, kennzeichnet den Konflikt jedoch prominent für den Einreicher und alle CAB-Prüfer, damit Wartungsfenster zeitlich entzerrt oder koordiniert werden können.
