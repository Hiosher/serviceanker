# ServiceAnker – Handbuch für Ticketbearbeiter & Support-Teams (Desk & Agents)

> **Version:** 1.8.0  
> **Zielgruppe:** First- & Second-Level Support (Agents), Service Desk Dispatcher, Teamleiter (Teamleads) & IT-Personal  
> **Gültigkeitsbereich:** Ticket-Bearbeitung, Zuweisungs- und Statussteuerung, SLA-Management, Kommunikation, Makros & KI-Assistenz  
> **Verwandte Dokumente:** [Benutzer-Handbuch (Gesamtreferenz)](../USER_MANUAL.md) · [Modul-Handbuch: Ticketing](../modules/user/01_ticketing.md) · [Modul-Handbuch: Textbausteine & Makros](../modules/user/11_canned_responses_macros.md) · [Leitfaden Endanwender](01_requester_guide.md)

---

## Inhaltsverzeichnis

1. [Ticket-Warteschlangen, Aktivitätstracking & Ergonomie der Ticket-Übersicht](#1-ticket-warteschlangen-aktivitätstracking--ergonomie-der-ticket-übersicht)
2. [Ticket übernehmen & Zuweisung steuern](#2-ticket-übernehmen--zuweisung-steuern)
3. [Der ITIL-Ticket-Lebenszyklus, Statusübergänge & Rollenberechtigungen](#3-der-itil-ticket-lebenszyklus-statusübergänge--rollenberechtigungen)
    - 3.1 [Status-Übergangsdiagramm](#31-status-übergangsdiagramm)
    - 3.2 [Erlaubte Statusübergänge je Rolle und Modus (ITIL vs. Praxis / Individuell)](#32-erlaubte-statusübergänge-je-rolle-und-modus-itil-vs-praxis--individuell)
    - 3.3 [Pflichtfelder & Bedingungen bei Statuswechseln](#33-pflichtfelder--bedingungen-bei-statuswechseln)
    - 3.4 [Automatische Statusübergänge durch Nebenaktionen](#34-automatische-statusübergänge-durch-nebenaktionen)
    - 3.5 [Vollständige Matrix der Ticket-Berechtigungen nach Rolle (RBAC)](#35-vollständige-matrix-der-ticket-berechtigungen-nach-rolle-rbac)
4. [Ergonomische Schnellaktions-Fußzeile & Einklappbare Seitenleiste](#4-ergonomische-schnellaktions-fußzeile--einklappbare-seitenleiste)
5. [Netto-SLA-Fristen & automatisches Pausieren](#5-netto-sla-fristen--automatisches-pausieren)
6. [Öffentliche Kommentare vs. Interne Notizen](#6-öffentliche-kommentare-vs-interne-notizen)
7. [Verlauf-Ergonomie: Einklappbare Einträge & Fokus auf die letzte Nachricht](#7-verlauf-ergonomie-einklappbare-einträge--fokus-auf-die-letzte-nachricht)
8. [E-Mails direkt aus dem Ticket versenden, beantworten & weiterleiten](#8-e-mails-direkt-aus-dem-ticket-versenden-beantworten--weiterleiten)
9. [Konflikterkennung (Agent Collision Detection)](#9-konflikterkennung-agent-collision-detection)
10. [Teilaufgaben (Subtasks) abhaken & verwalten](#10-teilaufgaben-subtasks-abhaken--verwalten)
11. [Master-/Child-Tickets & Workarounds verknüpfen](#11-master-child-tickets--workarounds-verknüpfen)
12. [Tickets zwischen Service-Centern übergeben (Transfer) & Umklassifizieren](#12-tickets-zwischen-service-centern-übergeben-transfer--umklassifizieren)
13. [Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros](#13-textbausteine-canned-responses--1-klick-aktions-makros)
14. [Wissensartikel & Known Errors verfassen](#14-wissensartikel--known-errors-verfassen)
15. [KI-Assistenzfunktionen im Bearbeiter-Alltag (Human-in-the-Loop)](#15-ki-assistenzfunktionen-im-bearbeiter-alltag-human-in-the-loop)
16. [Häufige Fragen & Troubleshooting für Bearbeiter](#16-häufige-fragen--troubleshooting-für-bearbeiter)

---

## 1. Ticket-Warteschlangen, Aktivitätstracking & Ergonomie der Ticket-Übersicht

In der Ticket-Übersicht (`/tickets`, `TicketController`) haben Bearbeiter stets die volle Transparenz über aktuelle Aktivitäten und ausstehende Rückmeldungen:

* **Einheitliches Suchfeld links oben (mit Such-Historie & Session-Persistence):**
  * Direkt links in der oberen Seiten-Aktionsleiste suchst du über ein einziges Feld nach Ticketnummer, Betreff oder Beschreibung (`Enter` startet die Suche).
  * **Session-Persistence & Historie:** Der zuletzt eingegebene Suchbegriff bleibt während deiner Arbeitssitzung erhalten; kürzliche Suchbegriffe werden automatisch vorgeschlagen.
  * **Schnelles Zurücksetzen & Shortcut:** Über den `×`-Button direkt im Suchfeld oder den Such-Chip wird die Suche sofort aufgehoben. Drücken von `/` fokussiert das Suchfeld direkt (`Strg + K` bleibt für das globale Spotlight reserviert).
* **Sichtbarkeits-konforme Kennzahlenleiste mit 1:1-Direkt-Drilldown:**
  * Die einzeilige Kennzahlenleiste (*Tickets gesamt*, *Offene Störungen*, *Offene Anfragen*, *Frist pausiert*) zählt strikt nur Tickets deines Sichtbarkeitsbereichs (zugewiesene Service-Center bzw. das aktuell gewählte Service-Center).
  * Jeder Bereich ist direkt klickbar und filtert die Tabelle exakt auf die gezählte Ticketmenge.
* **1-Klick-Filter in den Spaltenköpfen & aktive Filter-Chips:**
  * Über das Filter-Icon direkt im Spaltenkopf filterst du mit einem Klick nach **Service-Center** (ab zwei Centern), **Typ**, **Priorität**, **Status** (inkl. *Alle offenen* und *Frist pausiert*) sowie **Bearbeiter** (*Alle*, *Mir zugewiesen*, *Nicht zugewiesen* oder einzelne Bearbeiter).
  * Aktive Filter erscheinen als einzeln abwählbare Chips unter dem Tabellenkopf (inkl. **„Alle zurücksetzen“**) – auch dann, wenn eine gefilterte Spalte ausgeblendet wurde.
* **Individualisierbare Spalten (Sichtbarkeit & Reihenfolge):**
  * Über **„Spalten“** rechts im Tabellenkopf blendest du Spalten ein oder aus (inkl. optionaler Spalte *Erstellt am*; *Nummer* und *Betreff* bleiben als Pflichtspalten erhalten) und änderst ihre Reihenfolge per **Drag & Drop** oder **Hoch-/Runter-Buttons**. Deine Konfiguration wird an deinem Benutzerkonto gespeichert und lässt sich jederzeit auf **„Standard“** zurücksetzen.
* **Sortierbare Spaltenköpfe (Click-to-Sort):**
  * Spaltenköpfe (*Nummer*, *Priorität*, *Status & Aktivität*, *Frist*, *Erstellt am*, *Aktualisiert*) können direkt per Klick aufsteigend und absteigend sortiert werden.
* **Ganze Zeile klickbar & Visueller SLA-Dringlichkeitsstreifen:**
  * Ein Klick auf eine beliebige Stelle der Tabellenzeile öffnet direkt das Ticket (barrierefrei mit Tastatur-Navigation).
  * Ein 3,5px breiter Farbstreifen am linken Zeilenrand signalisiert sofort die Dringlichkeit (Rot = Frist überschritten / Notfall, Gelb/Orange = Warnung vor Fristablauf / Pausiert).
* **Standardsortierung nach letzter Aktivität (`updated_at`):** Tickets mit kürzlichen Änderungen, neuen Kundenantworten oder internen Updates stehen automatisch ganz oben.
* **Aktivitäts-Schnellfilter (Ansichts-Tabs mit Session-Persistence):**
  * **Persistente Ansichtswahl:** Die gewählte Ansicht (*Alle Tickets*, *Aktion erforderlich*, *Warten auf Rückmeldung*, *Ungelesen*) im Tabellenkopf bleibt während der gesamten Arbeitssitzung erhalten – z. B. wenn du ein Ticket öffnest, bearbeitest und zur Liste zurückkehrst.
  * **Alle Tickets:** Gesamter Arbeitsvorrat deines Sichtbarkeitsbereichs (hebt die Ansichtsbeschränkung wieder auf).
  * **Aktion erforderlich:** Hebt alle Tickets hervor, bei denen eine neue Kundenrückmeldung eingegangen ist, ungelesene Änderungen vorliegen oder eine **Wiedervorlage fällig** ist. Tickets mit zukünftiger Wiedervorlage werden hier bis zur Fälligkeit gezielt ausgeblendet (Snooze).
  * **Warten auf Rückmeldung:** Zeigt Tickets im Status *„Warten auf Kunde“* oder *„Warten auf Drittanbieter“*, bei denen der Ball noch beim Anfragenden liegt.
  * **Ungelesen:** Filtert auf Vorgänge mit seit deinem letzten Aufruf ungesehenen Updates.
  * **Wiedervorlagen:** Listet alle fälligen und geplanten internen Wiedervorlagen auf (*Meine & unzugewiesene* oder *Alle im Service-Center* für Vertretungen/Teamleads). In der Detailansicht setzt, verschiebst oder erledigst du Wiedervorlagen über die Fußzeile (*„Wiedervorlage“*), die Seitenleisten-Karte, direkt beim Statuswechsel auf *Warten*, beim E-Mail-Versand oder per Massenaktion und Makro. Bei Fälligkeit erfolgt eine einmalige E-Mail-Erinnerung sowie auf Wunsch ein stiller Rückwechsel auf *In Bearbeitung* ohne Melder-E-Mail.
* **Visuelle Antwort- & Ungelesen-Indikatoren:**
  * **Blauer Punkt:** Kennzeichnet Tickets mit neuen, von dir noch nicht geöffneten Aktivitäten.
  * **Badge `Kundenantwort`:** Signalisiert sofort, dass der Melder auf eine Rückfrage geantwortet hat – ideal, um aus mehreren pausierten Tickets sofort diejenigen mit neuem Klärungsstand zu erfassen.
  * **Badge `Warten auf Antwort`:** Signalisiert, dass das Ticket auf die Zuarbeit des Melders wartet.

---

## 2. Ticket übernehmen & Zuweisung steuern

* **Ticket übernehmen:** In der fixen Schnellaktions-Fußzeile am unteren Bildschirmrand genügt ein Klick auf **„Mir zuweisen“**. Das Ticket wird sofort atomar auf dein Benutzerkonto gebucht.
* **Weiterleiten:** Wähle in der Fußzeile unter *Zuweisung* den gewünschten Kollegen aus und klicke auf **„Zuweisen“**.
* **Service-Center wechseln:** Über die Schaltfläche **„Center wechseln ▾“** in der Fußzeile öffnet sich das Transfer-Panel. Nach Auswahl des Ziel-Centers und Eingabe einer Begründung wird das Ticket an den zuständigen Fachbereich übergeben.

---

## 3. Der ITIL-Ticket-Lebenszyklus, Statusübergänge & Rollenberechtigungen

ServiceAnker steuert den Ticket-Lebenszyklus über die [`TicketStateMachine`](../../app/Services/TicketStateMachine.php). In den **Systemeinstellungen (`/admin/settings?tab=transitions`)** kann der Administrator festlegen, ob das System dem **strikten ITIL-v4-Regelwerk (`itil`)** folgt oder **individuell steuerbare Statusübergänge (`custom`)** (z. B. das *Praxis-/KMU-Preset*) nutzt.

### 3.1 Status-Übergangsdiagramm

```mermaid
stateDiagram-v2
    [*] --> New: Ticket erstellt
    New --> Assigned: Zuweisung an Bearbeiter/Gruppe
    New --> InProgress: Direkte Bearbeitung begonnen
    Assigned --> InProgress: Bearbeitung begonnen
    InProgress --> PendingCustomer: Warten auf Kundenrückmeldung (SLA pausiert)
    PendingCustomer --> InProgress: Kunde antwortet
    InProgress --> PendingVendor: Warten auf Drittanbieter (SLA pausiert)
    PendingVendor --> InProgress: Drittanbieter liefert
    InProgress --> Resolved: Lösung hinterlegt (Pflichtfeld!)
    Resolved --> Closed: Kunde bestätigt / Auto-Close
    Resolved --> InProgress: Kunde öffnet wieder
    Closed --> [*]
```

### 3.2 Erlaubte Statusübergänge je Rolle und Modus (ITIL vs. Praxis / Individuell)

Die [`TicketStateMachine`](../../app/Services/TicketStateMachine.php) unterscheidet bei Statusübergängen nach vier Rollengruppen. Wichtig: Im operativen Ticketbetrieb teilen sich **Agent (`agent`)**, **Teamleiter (`teamlead`)**, **Asset-Manager (`asset_manager`)** und **Administrator (`admin`)** dieselbe Bearbeiter-Übergangsmatrix (IT-Staff).

| Aktueller Status | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Striktes ITIL-Regelwerk (`itil`)** | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Praxis / KMU-Preset (`custom`)** | Melder / Endanwender (`requester`)<br>*(nur eigene Tickets)* | Freigeber (`approver`) & Prüfer (`revisor`) |
| :--- | :--- | :--- | :--- | :--- |
| **Neu (`new`)** | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Gelöst`<br>*(Kein direkter Wechsel auf „Warten auf Kunde“ oder „Geschlossen“)* | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Zugewiesen (`assigned`)** | &rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst` | &rarr; `Neu`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **In Bearbeitung (`in_progress`)** | &rarr; `Zugewiesen`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst` | &rarr; `Neu`<br>&rarr; `Zugewiesen`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Warten auf Kunde (`pending_customer`)** | &rarr; `In Bearbeitung`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` *(z. B. nach Timeout)* | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | &rarr; `In Bearbeitung`<br>*(durch Rückmeldung/Antwort)* | *Keine Statusänderung möglich* |
| **Warten auf Drittanbieter (`pending_vendor`)** | &rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Gelöst` | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Gelöst (`resolved`)** | &rarr; `In Bearbeitung` *(Reopen)*<br>&rarr; `Geschlossen` | &rarr; `In Bearbeitung` *(Reopen)*<br>&rarr; `Warten auf Kunde`<br>&rarr; `Geschlossen` | &rarr; `Geschlossen` *(Lösung bestätigen)*<br>&rarr; `In Bearbeitung` *(Wiedereröffnen)* | *Keine Statusänderung möglich* |
| **Geschlossen (`closed`)** | **Endstatus** *(keine Änderung mehr möglich)* | &rarr; `In Bearbeitung` *(Wiedereröffnung durch IT-Personal möglich)* | **Endstatus** *(im individuellen Modus optional freischaltbar)* | *Keine Statusänderung möglich* |

### 3.3 Pflichtfelder & Bedingungen bei Statuswechseln

Je nach Zielstatus prüft die [`TicketStateMachine`](../../app/Services/TicketStateMachine.php) fachliche Pflichtangaben:

| Ziel-Status / Übergang | Bedingung / Pflichtfeld im Standard | Hintergrund |
| :--- | :--- | :--- |
| &rarr; **Gelöst (`resolved`)** oder **Geschlossen (`closed`)** | **Lösungstext (`resolution_summary`) ist Pflicht** *(Ausnahme: der Übergang `resolved` &rarr; `closed`, da der Lösungstext bereits hinterlegt wurde)*. | Nachvollziehbare Dokumentation der Fehlerbehebung für Melder, Wissensdatenbank und Revision. |
| &rarr; **Warten auf Kunde (`pending_customer`)** oder **Warten auf Drittanbieter (`pending_vendor`)** | **Kommentar / Rückfrage (`comment`) ist Pflicht** | Begründung, auf welche Zuarbeit oder Rückmeldung gewartet wird, da die Netto-SLA-Uhr in diesem Status pausiert. |
| **Gelöst (`resolved`) / Geschlossen (`closed`)** &rarr; **Offener Status (Reopen)** | **Kommentar (`comment`) ist Pflicht** | Begründung, warum die bereitgestellte Lösung das Problem noch nicht behoben hat. Zudem werden `resolved_at` und `closed_at` automatisch zurückgesetzt. |

> [!IMPORTANT]
> **Pflichtfeld bei Lösungsabschluss:**  
> Ein Statuswechsel zu **Gelöst (Resolved)** erfordert im Standard zwingend das Ausfüllen des Feldes **Lösungstext (Resolution Summary)**. Bei Auswahl von *Gelöst* in der Schnellaktions-Leiste öffnet sich automatisch der Aktions-Drawer zur Eingabe der Lösung. Zudem müssen alle obligatorischen Teilaufgaben (Subtasks) erledigt sein!

### 3.4 Automatische Statusübergänge durch Nebenaktionen

Um Doppelarbeit zu vermeiden, führt ServiceAnker bei bestimmten Benutzerinteraktionen und Fristen automatische Statusübergänge aus:
* **Antwort des Melders, verifizierter Kontakte oder eingehende E-Mail:** Befindet sich ein Ticket im Status `pending_customer` (Warten auf Rückmeldung) oder `resolved` (Gelöst) und der Hauptmelder oder ein aktiver Mitmelder sendet einen öffentlichen Kommentar im Portal oder es geht eine verifizierte E-Mail-Antwort ein, wechselt das Ticket **vollautomatisch zurück auf `in_progress`** (In Bearbeitung – bei `resolved` gemäß Melder-Übergangsmatrix; öffentliche Bearbeiter-Kommentare im Portal eröffnen ein gelöstes Ticket nicht wieder). Im Status `pending_vendor` (Warten auf Drittanbieter) lösen zudem aktiv über den Ticket-E-Mail-Ausgang angeschriebene Thread-Kontakte die automatische Fortsetzung aus. Eingehende E-Mails unbekannter Dritter bei nicht-vertraulichen Service-Centern werden aus Sicherheitsgründen strikt als interne Notiz (und ggf. interner Anhang) erfasst, ohne Status oder Benachrichtigungen zu verändern; bei vertraulichen Service-Centern oder verdächtigen Absendern landen unautorisierte Nachrichten in der Ingest-Quarantäne. Die SLA-Pausierung wird nur bei berechtigten Antworten beendet und das Support-Team benachrichtigt.
* **Automatisches Schließen gelöster Tickets (`resolved` → `closed`):** Gelöste Tickets aktivierter Ticket-Typen werden nach Ablauf der unter `/admin/transitions` konfigurierten Kalendertage (optional nach einer einmaligen Vorwarn-E-Mail) automatisch per Systemkommentar geschlossen, sofern keine Sperre (offene Genehmigungen, Zuarbeiten, Unteraufgaben oder offene Child-Tickets) vorliegt. Über die Schaltfläche **„Automatisches Schließen aussetzen“** am Ticket können berechtigte Bearbeiter einzelne Tickets dauerhaft von der Automatik ausnehmen.
* **Erstzuweisung eines neuen Tickets:** Wird ein Ticket im Status `new` erstmals einem Bearbeiter zugewiesen (z. B. über den Button *„Mir zuweisen“*), wechselt der Status im strikten ITIL-Modus automatisch auf `assigned` (bzw. im Praxis-Modus direkt auf `in_progress`).

### 3.5 Vollständige Matrix der Ticket-Berechtigungen nach Rolle (RBAC)

Die Berechtigungsprüfung im Ticketbetrieb basiert auf feingranularen Rechten (eine vollständige Gesamtreferenz aller **133 Systemberechtigungen** über sämtliche 22 Module hinweg findest du in [`docs/PERMISSIONS.md`](../PERMISSIONS.md)):

| Fachfunktion / Berechtigung | Permission-Key | Melder (`requester`) | Freigeber (`approver`) | Agent (`agent`) | Teamleiter (`teamlead`) | Revisor (`revisor`) | Administrator (`admin`) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Eigene Tickets einsehen** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Alle Tickets des Centers / Systems einsehen** | `ticket.view.all` | ❌ | ✅ *(lesend)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Störung / Anfrage erfassen** | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Ticket operativ bearbeiten & Status ändern** | `ticket.work` | ⚠️ *(nur eigene Rückmeldung / Bestätigung / Reopen)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Öffentlichen Kommentar verfassen** | *(Ersteller oder `ticket.work`)* | ✅ *(eigene)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Interne Notizen lesen & verfassen** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(nur lesen)* | ✅ |
| **E-Mails direkt aus Ticket senden** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket sich selbst zuweisen („Mir zuweisen“)** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket an beliebige Bearbeiter zuweisen** | `ticket.assign` | ❌ | ❌ | ❌ *(nur Selbstzuweisung)* | ✅ | ❌ | ✅ |
| **Ticket in anderes Service-Center verschieben** | `ticket.transfer_center` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket zwischen Anfrage und Störung umklassifizieren** | `ticket.reclassify` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Priorität / SLA manuell übersteuern** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Major Incident ausrufen / verwalten** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(Beitrag)* | ✅ | ❌ | ✅ |
| **Textbausteine & 1-Klick-Makros anwenden** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Genehmigungen (Approvals / CAB) entscheiden** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Statusübergangs-Regeln konfigurieren** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

---

## 4. Ergonomische Schnellaktions-Fußzeile & Einklappbare Seitenleiste

Um langes Scrollen bei umfangreichen Ticket-Verläufen zu vermeiden:
* **Permanente Schnellaktions-Fußzeile (Sticky Action Bar):** Bleibt beim Scrollen immer am unteren Bildschirmrand fixiert. Ermöglicht sofortigen Zugriff auf **Statuswechsel**, **Zuweisung** inkl. 1-Klick-Button **„Mir zuweisen“**, **Umklassifizierung** sowie **Service-Center-Transfer**.
* **Aktions-Drawer für Folgeangaben:** Über die Schaltfläche *„Details ▾“* bzw. automatisch bei Statusübergängen mit Pflichtfeldern (z. B. Lösungstext bei *Gelöst* oder Pausierungsbegründung) öffnet sich oberhalb der Fußzeile ein kompakter Drawer für erweiterte Eingaben und interne Notiz-Optionen.
* **Einklappbare Seitenleisten-Karten (Collapsible Cards):** Die Informationskarten in der rechten Leiste (*Fristen*, *Melder & Mitmelder*, *Teilaufgaben*, *Klassifizierung*, *Großstörungen*, *Dateianhänge*) sind im Standard eingeklappt. Kompakte Badges in den Kopfzeilen (z. B. SLA-Verbrauch in %, Anzahl Mitmelder, offener Teilaufgaben oder Anhänge) liefern sofort Orientierung; per Klick klappt die Karte auf. In **Melder & Mitmelder** verwaltest du bis zu 20 aktive Mitmelder (in vertraulichen Centern nach ausdrücklicher Bestätigung) und wechselst bei offenen Tickets bei Bedarf den Hauptmelder (optional unter Beibehaltung des bisherigen Hauptmelders als Mitmelder); im E-Mail-Composer werden aktive Mitmelder bei Auswahl von *Melder* automatisch ins `CC` übernommen, und beim Transfer in ein vertrauliches/restriktives Ziel-Center entscheidest du explizit über deren Entfernung oder Beibehaltung.

---

## 5. Netto-SLA-Fristen & automatisches Pausieren

* Das System berechnet Fristen exakt nach den im SLA-Profil hinterlegten Geschäftszeiten (z. B. Mo–Fr 08:00–17:00).
* **Automatisches Pausieren:** Setzt du den Status auf `pending_customer` oder `pending_vendor`, wird die SLA-Uhr **gestoppt**. Die Frist verlängert sich automatisch um die Dauer der Pause.
* **Wiederaufnahme:** Sobald der Kunde antwortet oder du den Status zurück auf `in_progress` setzt, läuft die SLA-Uhr weiter.
* **Fristfreie Vorgänge:** Wurde ein Ticket auf Basis einer Vorlage erstellt, bei der Fristen deaktiviert sind, gilt der Vorgang als **fristfrei** (`is_sla_exempt`). In der Fristen-Karte der Seitenleiste wird neutral *„Keine Frist vereinbart“* angezeigt, und in der Ticket-Liste erscheint in der Fristenspalte ein neutraler Strich `–`. Es erfolgen keine Eskalationen oder SLA-Vorwarnungen.
* **Optionale SLA-Reaktivierung & Teamleitungs-Mandat:** Wenn du die Berechtigung `sla.override` sowie ein aktives Teamleitungs-Mandat im jeweiligen Service-Center besitzt, kannst du Prioritäten und Fristen begründet überschreiben sowie bei fristfreien Vorgängen über die Checkbox *„Fristen & SLA für dieses Ticket aktivieren“* ein reguläres SLA-Profil zuweisen.
* **Gezielte SLA-Eskalation:** Bei drohenden oder eingetretenen SLA-Überschreitungen benachrichtigt ServiceAnker automatisch die aktiven Teamleitungen des zuständigen Service-Centers (gemäß persönlicher Benachrichtigungspräferenzen).

---

## 6. Öffentliche Kommentare vs. Interne Notizen

Beim Hinzufügen eines Kommentars kannst du den Sichtbarkeitsmodus wählen:
* **Öffentlicher Kommentar:** Für den Kunden im Portal sichtbar und wird per E-Mail an den Kunden versendet.
* **Interne Notiz (Gelb hinterlegt):** **Nur für Support-Mitarbeiter sichtbar!** Nutze interne Notizen für technische Abstimmungen mit Kollegen, Lieferanten-Tickets oder Dokumentation interner Zwischenschritte.

---

## 7. Verlauf-Ergonomie: Einklappbare Einträge & Fokus auf die letzte Nachricht

Für maximale Übersichtlichkeit in langen Kommunikationsverläufen ist der Ticket-Verlauf als intelligentes Akkordeon aufgebaut:
* **Standard-Ansicht:** Beim Aufrufen eines Tickets sind ältere Verlaufseinträge im Standard eingeklappt. Lediglich der **letzte (aktuellste) Eintrag** ist standardmäßig geöffnet, sodass sofort ersichtlich ist, was zuletzt besprochen wurde.
* **Kompakte Textvorschau (Snippet):** Eingeklappte Karten zeigen direkt im Kopfbereich neben Absender, Rolle, Badge (*Öffentlich*, *Intern* oder *E-Mail*) und Uhrzeit eine dezent gekürzte Textvorschau des Nachrichteninhalts.
* **Individuelles Auf- & Zuklappen:** Ein Klick auf die Kopfzeile eines beliebigen Eintrags klappt diesen auf bzw. zu.
* **Zentraler Schalter „Alle aufklappen“ / „Alle einklappen“:** Bei mehr als einem Eintrag steht im Kopfbereich des Verlaufs ein Button zur Verfügung, mit dem sich der gesamte Verlauf mit einem Klick vollständig öffnen oder minimieren lässt.
* **Aktionssicherheit:** Klicks auf Schnellaktionen wie *Antworten* oder *Weiterleiten* lösen direkt die entsprechende E-Mail-Aktion aus, ohne den Einklappzustand der Karte ungewollt zu verändern.

---

## 8. E-Mails direkt aus dem Ticket versenden, beantworten & weiterleiten

Über den Tab **„E-Mail“** bzw. die Schnellaktionen im Ticketverlauf (`/tickets/{id}`):
* **Allgemeine E-Mail verfassen:** Verfasse E-Mails an den Melder oder externe Dienstleister über die autorisierte Absenderadresse des zuständigen Service-Centers.
* **Auf eingegangene E-Mails antworten (Reply):**
  * Klicke bei einer eingegangenen E-Mail im Verlauf oder in der Ticket-Erstanfragebox auf **„Antworten“**.
  * Das System wechselt automatisch zum E-Mail-Formular, wählt den korrekten Empfänger (Melder oder externer Dritter) aus, ergänzt den Betreff um `Re:` (unter Beibehaltung des Ticket-Tags z. B. `[INC#2026-10-27-0001]`) und zitiert den ursprünglichen E-Mail-Text sauber mit Absender- und Datumszeile.
  * Der Cursor wird sofort am Textanfang positioniert, und die RFC-5322-Threading-Header (`In-Reply-To`, `References`) verknüpfen deine Antwort nahtlos im E-Mail-Programm des Empfängers.
* **Eingegangene E-Mails weiterleiten (Forward):**
  * Klicke auf **„Weiterleiten“**, um eine E-Mail an Kollegen oder externe Partner (z. B. 2nd-Level-Support, Hersteller-Techniker) weiterzusenden.
  * Das System stellt den Empfängermodus auf *Externer Empfänger*, leert das Adressfeld zur Eingabe der Zieladresse, setzt das Betreff-Präfix `WG:` und fügt den vollständigen Weiterleitungs-Header ein.
* **Kontext-Banner & Zurücksetzen:** Ein Hinweisbanner oberhalb des Formulars zeigt den aktiven Antwort- oder Weiterleitungs-Kontext an. Über *„Zurücksetzen“* kann das Formular jederzeit wieder in den Standardmodus zurückgeführt werden.
* **Absender-Zuordnung im Verlauf:** Antworten vom Melder erscheinen unter dessen Namen mit dem Badge `Melder`. Weicht die eingehende E-Mail-Adresse vom Melder ab (z. B. Antwort eines externen Dritten oder Herstellers), wird der Verlaufseintrag automatisch mit dem Absendernamen der E-Mail (bzw. der E-Mail-Adresse) und dem Badge `Extern` gekennzeichnet. Ausgehende Antworten und Weiterleitungen werden im Verlauf explizit als `[E-Mail-Antwort an ...]` bzw. `[E-Mail-Weiterleitung an ...]` protokolliert.

---

## 9. Konflikterkennung (Agent Collision Detection)

Öffnen zwei Agenten gleichzeitig dasselbe Ticket im Browser, erscheint ein Warnhinweis:
> *„Achtung: Kollege Max Mustermann betrachtet/bearbeitet dieses Ticket ebenfalls gerade.“*
Dies verhindert, dass Agenten versehentlich an derselben Störung arbeiten oder sich gegenseitig Änderungen überschreiben.

---

## 10. Teilaufgaben (Subtasks) abhaken & verwalten

Für komplexe Tickets können strukturierte Teilaufgaben hinterlegt sein:
* Hake erledigte Schritte per Checkbox ab.
* Das Ticket kann erst gelöst werden, wenn alle obligatorischen Subtasks abgeschlossen sind.

---

## 11. Master-/Child-Tickets & Workarounds verknüpfen

Bei Großstörungen (z. B. Ausfall des Firmennetzwerks mit 50 gleichartigen Kunden-Tickets):
1. Bestimme das primäre Ticket als **Master-Ticket**.
2. Verknüpfe die übrigen Tickets als **Child-Tickets**.
3. **Lösungsvererbung:** Wird das Master-Ticket gelöst, werden alle verknüpften Child-Tickets automatisch mit demselben Lösungstext geschlossen.
4. **Workarounds:** Existiert ein temporärer Workaround, kann dieser mit einem Klick auf alle verknüpften Vorfälle angewendet werden.

---

## 12. Tickets zwischen Service-Centern übergeben (Transfer) & Umklassifizieren

Wurde ein Ticket im falschen Service-Center gemeldet (z. B. IT statt Facility Management):
* Nutze die Funktion **„In anderes Service-Center übergeben“**.
* Wähle das Ziel-Center und trage eine Übergabebegründung ein. Das Ticket wird umgebucht und im Audit-Log dokumentiert.

Wurde eine Störung irrtümlich als Service-Anfrage (`SRQ#`) eingereicht – oder umgekehrt eine Anforderung als Störung (`INC#`) gemeldet:
* Öffne in der Fußzeile **„Umklassifizieren“** (oder in der Seitenleisten-Karte **„Klassifizierung“**, Berechtigung `ticket.reclassify`).
* Das Ticket erhält eine neue typkonforme Vorgangsnummer, während die alte Nummer dauerhaft als **Nummern-Alias** aktiv bleibt (inkl. E-Mail-Zuordnung, Suche und Direktlink `/tickets/ref/{nummer}`). Ursprüngliche Katalog-Zusatzfelder bleiben schreibgeschützt erhalten, und bei `SRQ → INC` werden zuvor fristfreie SLAs automatisch gemäß Auswirkung × Dringlichkeit aktiviert.
* **Geführte Eskalation & Change-Sichtbarkeit:** In der Seitenleisten-Karte **„Eskalation & Verknüpfungen“** lassen sich auch Service-Anfragen direkt in einem Schritt als Störung umklassifizieren und sofort als **Großstörung (Major Incident)** ausrufen oder mit einem **Problem (RCA)** verknüpfen. Zudem listet die Karte alle verknüpften **Change Requests (`CHG#`)** und bietet direkten Einstieg zur Change-Erstellung.

---

## 13. Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros

Ist das Modul **Textbausteine & Aktions-Makros** aktiviert, stehen Bearbeitern in der Ticket-Detailansicht zwei ergonomische Schnellwerkzeuge zur Verfügung:
* **Textbausteine im Kommentar- & E-Mail-Editor einfügen:**
  * Über das Auswahl-Dropdown **„+ Textbaustein einfügen...“** oberhalb des Kommentar- oder E-Mail-Textfelds oder durch Eingabe eines Schrägstrichs `/` direkt im Textfeld (z. B. `/pwdreset`, `/asklogs`) lässt sich eine passende Antwortvorlage auswählen.
  * Alle enthaltenen Platzhalter (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}` usw.) werden bereits beim Einfügen automatisch mit den echten Ticket- und Bearbeiterdaten aufgelöst und können vor dem Absenden frei angepasst werden.
* **1-Klick-Aktions-Makros in der Sticky Action Bar:**
  * In der fixierten Fußzeile am unteren Bildschirmrand können Bearbeiter im Bereich **Makro** ein vorkonfiguriertes Aktionsbündel auswählen und per Klick auf **„Makro ausführen“** starten (`/tickets/{id}/apply-macro`).
  * Das Makro führt alle hinterlegten Schritte (z. B. Ticket übernehmen + Status auf *Warten auf Kundenrückmeldung* setzen + Rückfrage-Kommentar/E-Mail absenden) in einem einzigen, untrennbaren Arbeitsschritt aus.

---

## 14. Wissensartikel & Known Errors verfassen

Hast du eine wiederkehrende Lösung erarbeitet:
* Klicke im gelösten Ticket auf **„In Wissensartikel umwandeln“**.
* Das System übernimmt Titel und Lösungstext in einen Entwurf unter `/kb`.

---

## 15. KI-Assistenzfunktionen im Bearbeiter-Alltag (Human-in-the-Loop)

ServiceAnker stellt Bearbeitern spezialisierte KI-Assistenten zur Verfügung. Gemäß den verbindlichen KI-Leitlinien gilt stets das **Human-in-the-Loop-Prinzip**: Die KI führt **niemals** selbstständige Aktionen, Statusänderungen oder E-Mail-Versendungen aus, sondern dient rein als intelligenter Zuarbeiter.

> [!NOTE]
> **Bereichs-Governance:**  
> Ist für ein Service-Center die Option *„KI-Unterstützung aktivieren“* durch den Administrator deaktiviert (z. B. in sensiblen Bereichen wie HR oder Legal), werden für dessen Tickets automatisch alle KI-Funktionen ausgeblendet.

* **15.1 Intelligente 3-Punkte-Ticketzusammenfassung (`ticket_summary`):**
  * Oberhalb des Ticketverlaufs findest du die Karte **„KI-Zusammenfassung“**.
  * Ein Klick auf **„Zusammenfassen“** generiert eine prägnante 3-Punkte-Übersicht (1. Kernproblem/Anliegen, 2. Bisheriger Stand/Maßnahmen, 3. Nächster offener Schritt).
  * Die Zusammenfassung wird am Ticket zwischengespeichert (Caching). Gehen nach der Generierung neue Nachrichten oder Kommentare ein, signalisiert ein Badge *„Veraltet“*, dass die Übersicht per Klick aktualisiert werden kann.

* **15.2 Formulierungshilfe & Antwortvorschläge (`ticket_reply`):**
  * Im Tab **„E-Mail“** steht dir die Leiste **„KI-Formulierungshilfe“** mit Intent-Vorlagen zur Verfügung:
    * *Lösung erläutern* (erklärt die Behebung verständlich für den Melder)
    * *Rückfrage stellen* (formuliert gezielte, höfliche Fragen zu fehlenden Informationen)
    * *Zwischenstand melden* (informiert sachlich über die laufende Analyse)
  * Nach Klick auf eine Vorlage wird der Entwurf direkt in das Nachrichtenfeld übertragen. Du kannst den Text vor dem Absenden beliebig anpassen oder verfeinern.
  * Beim Versenden wird im Audit-Trail vermerkt, dass die Antwort KI-gestützt verfasst wurde (`ai_assisted: true`).

* **15.3 Triage- & Klassifikationsempfehlungen (`ticket_triage`):**
  * In der rechten Seitenleiste unter **„Klassifizierung“** kannst du über **„KI-Vorschlag laden“** eine Analyse des Tickets anfordern.
  * Die KI analysiert Titel, Erstanfrage und Service-Center und empfiehlt Vorgangstyp, Priorität, Kategorie und Begründung.
  * Über **„1-Klick Anwenden“** werden die vorgeschlagenen Werte direkt übernommen.

* **15.4 Wissensartikel aus gelösten Tickets entwerfen (`kb_draft`):**
  * Bei Tickets im Status *Gelöst* oder *Geschlossen* steht im Lösungs-Drawer die Aktion **„Wissensartikel entwerfen (KI)“** bereit.
  * Das System extrahiert Problembeschreibung und Lösungstext, maskiert personenbezogene Daten (PII-Filter) und erstellt einen strukturierten Entwurf.

---

## 16. Häufige Fragen & Troubleshooting für Bearbeiter

### Warum kann ein Ticket nicht auf „Gelöst“ gesetzt werden?
**Antwort:** 
1. Ist das Feld **Lösungstext (Resolution Summary)** ausgefüllt?
2. Sind alle obligatorischen Teilaufgaben (Subtasks) erledigt?
3. Befindet sich das Ticket im Status *Neu* und das System nutzt das strikte ITIL-Profil? Dann muss es erst zugewiesen oder auf *In Bearbeitung* gesetzt werden.

### Warum läuft die SLA-Zeit bei manchen Tickets nicht weiter?
**Antwort:** Das Ticket befindet sich im Status `pending_customer` oder `pending_vendor` (Netto-SLA pausiert) oder das Ticket basiert auf einer fristfreien Vorlage (`is_sla_exempt`).

### Warum erscheint eine Kollisionswarnung?
**Antwort:** Ein Kollege betrachtet oder bearbeitet das Ticket zeitgleich. Stimme dich ab, um Überschreiben zu verhindern.

