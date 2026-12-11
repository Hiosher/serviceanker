# Modul-Handbuch (Benutzer): 11. Textbausteine (Canned Responses) & Aktions-Makros

> **Version:** 1.1.0  
> **Zielgruppe:** Agent, Teamlead, Revisor, Admin  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::CANNED_RESPONSES_MACROS` (`canned_responses_macros`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Textbausteine & Makros](../admin/11_canned_responses_macros.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Textbausteine & Aktions-Makros (`canned_responses_macros`)** beschleunigt wiederkehrende Kommunikations- und Bearbeitungsschritte im Service Desk erheblich. Es kombiniert **wiederverwendbare Antwortvorlagen (Canned Responses)** mit dynamischen Platzhaltern (aufrufbar per Slash-Befehl `/kürzel` oder Auswahlmenü) und **1-Klick-Aktions-Makros**, die mehrere Ticket-Operationen (z. B. Statuswechsel + Kommentar + Zuweisung + Service-Center-Transfer) in einer einzigen atomaren Transaktion ausführen.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Textbaustein-Auswahl & `/`-Suche im Ticket** | `/tickets/{id}` | `TicketController`, `MacroApiController` | Agent, Teamlead |
| **1-Klick-Aktions-Makro auf Ticket anwenden** | `/tickets/{id}/apply-macro`, `/api/macros/*` | `TicketController`, `MacroApiController` | Agent, Teamlead |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Textbausteine (Canned Responses) & Dynamische Platzhalter
Ein Textbaustein ist eine geprüfte Formulierung für häufige Standardsituationen (z. B. *Bitte um Terminvorschlag für Fernwartung*, *Rückfrage nach Screenshot*, *Standard-Lösungsbestätigung Passwort-Reset*).
Beim Einfügen in das Kommentar- oder E-Mail-Feld ersetzt ServiceAnker folgende **Platzhalter-Variablen** automatisch durch die echten Kontextdaten des aktuellen Tickets:
* `{{ticket.number}}` – Formatierte Ticketnummer (z. B. `INC#2026-11-13-0042`)
* `{{ticket.title}}` – Betreff des Tickets
* `{{ticket.status}}` – Aktueller Statusname
* `{{requester.name}}` – Vollständiger Name des Melders
* `{{requester.email}}` – E-Mail-Adresse des Melders
* `{{agent.name}}` – Name des aktuell angemeldeten Bearbeiters
* `{{ticket.service_center}}` – Name des zuständigen Service-Centers (Alias: `{{service_center.name}}`)

### 2.2 1-Klick-Aktions-Makros (`Macro`)
Während ein Textbaustein lediglich Text in deinen Editor einfügt, führt ein **Makro** auf Knopfdruck eine vordefinierte **Aktionskette** aus, beispielsweise:
1. Ticket an den ausführenden Bearbeiter zuweisen (`assign_to = current_user`)
2. Öffentlichen Kommentar oder interne Notiz mit einem Textbaustein anlegen
3. Ticketstatus auf *Warten auf Rückmeldung (`pending_customer`)* setzen (wodurch auch die Netto-SLA pausiert)
4. Optional: Priorität anpassen oder Ticket an ein anderes Service-Center übergeben.

### 2.3 Scopes nach Service-Center
Sowohl Textbausteine als auch Makros sind entweder **global** (für alle Service-Center verfügbar) oder **Service-Center-spezifisch** (z. B. nur für *IT Service Desk* oder nur für *HR Personalservice*) freigegeben. In einem Ticket siehst du automatisch nur die Vorlagen, die zum jeweiligen Service-Center passen.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Bearbeiter & Teamleads (Agents & Teamleads): Textbausteine im Editor nutzen
1. **Per Tastenkürzel (Slash-Command `/`):**
   * Klicke in das Kommentar- oder E-Mail-Textfeld im Ticket (`/tickets/{id}`).
   * Tippe einen Schrägstrich gefolgt vom Kürzel ein, z. B. **`/fernwartung`** oder **`/info`**.
   * Wähle den gewünschten Baustein mit den Pfeiltasten `↑`/`↓` und bestätige mit `Enter` oder `Tab`.
   * Der Text wird sofort mit fertig aufgelösten Platzhaltern (`Hallo Max Mustermann, zu deinem Ticket INC#...`) in den Editor übernommen und kann vor dem Absenden noch individuell ergänzt werden.
2. **Über das Auswahl-Dropdown:**
   * Klicke in der Werkzeugleiste oberhalb des Textfelds auf **„Textbaustein einfügen“**, wähle die Vorlage aus der nach Kategorien gruppierten Liste und füge sie ein.

### 3.2 Für Bearbeiter & Teamleads: 1-Klick-Aktions-Makro ausführen
1. Öffne in der Ticket-Detailansicht (`/tickets/{id}`) in der unteren Schnellaktions-Fußzeile (Sticky Action Bar) oder im Aktionsbereich das Dropdown **„Makro ausführen…“**.
2. Wähle das passende Makro aus (z. B. *„Rückfrage an Melder + SLA pausieren“* oder *„Standard-Lösung & Schließen“*).
3. **Vorschau & Bestätigung:** Ein modaler Bestätigungsdialog zeigt dir transparent alle Einzelschritte an, die dieses Makro ausführen wird.
4. Bestätige mit **Makro anwenden**. Alle Aktionen werden atomar ausgeführt und im Ticketverlauf sowie im Audit-Log protokolliert.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** Makros respektieren ausnahmslos die konfigurierte **Ticket-Statusmaschine (`TicketStateMachine`)**. Ist ein Statusübergang laut Regelwerk aktuell nicht zulässig (z. B. weil noch offene Pflicht-Subtasks bestehen), bricht das Makro sauber mit einer sprechenden Validierungsmeldung ab.
* **Netto-SLA & Benachrichtigungen:** Setzt ein Makro den Status auf `pending_customer` oder fügt einen öffentlichen Kommentar hinzu, greifen die SLA-Pausierung und der E-Mail-Versand exakt so wie bei einer manuellen Einzelaktion.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Wann nutze ich einen Textbaustein und wann ein Makro?**  
  Nutze einen **Textbaustein**, wenn du ein Standardskelett in deine Antwort einfügen, darin aber noch individuelle technische Details oder Fragen ergänzen möchtest. Nutze ein **Makro**, wenn ein kompletter Standardvorgang (z. B. *Ersteingangsbestätigung + Übernahme* oder *Eskalation an 2nd-Level*) ohne manuellen Zwischenschritt in einem Klick erledigt werden soll.
* **Wer kann neue Textbausteine oder Makros für unser Team anlegen?**  
  Neue Vorlagen und Makros werden zentral unter `/admin/canned-responses` und `/admin/macros` angelegt und gepflegt (siehe [Admin-Handbuch Textbausteine & Makros](../admin/11_canned_responses_macros.md)).
