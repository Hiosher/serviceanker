# Modul-Handbuch (Administration): 11. Textbausteine (Canned Responses) & Aktions-Makros

> **Version:** 1.2.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Service-Desk-Teamleiter (`teamlead`), Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::CANNED_RESPONSES_MACROS` (`canned_responses_macros`) – Schalter: `module.canned_responses_macros.enabled` · `.env`: `MODULE_CANNED_RESPONSES_MACROS_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Textbausteine & Makros](../user/11_canned_responses_macros.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Textbausteine & Aktions-Makros (`canned_responses_macros`)** ermöglicht Administratoren und Teamleitern die zentrale Bereitstellung standardisierter Antwortvorlagen mit Platzhalter-Interpolation sowie transaktionaler 1-Klick-Aktionsketten für die Ticketbearbeitung.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/API-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Textbausteine (Canned Responses) verwalten** | `/admin/canned-responses` | `CannedResponseAdminController` | `CannedResponseService` (`canned_responses`) |
| **1-Klick-Aktions-Makros verwalten** | `/admin/macros` | `MacroAdminController`, `MacroApiController` | `MacroService` (`ticket_macros`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Textbausteine anlegen & Platzhalter nutzen (`/admin/canned-responses`)
1. Öffne `/admin/canned-responses` und klicke auf **Neuer Textbaustein**.
2. Konfiguriere folgende Eigenschaften:
   * **Titel & Kategorie:** Übersichtliche Bezeichnung für das Auswahlmenü.
   * **Slash-Shortcut (`shortcut`):** Eindeutiges Kürzel ohne Leerzeichen (z. B. `begruessung`, `fernwartung`, `pw-reset`), über das Bearbeiter den Baustein im Editor direkt per `/fernwartung` abrufen können.
   * **Geltungsbereich (Service-Center):** Wähle *Global (Alle Service-Center)* oder schränke den Baustein auf ein bestimmtes Service-Center ein.
   * **Inhalt mit dynamischen Variablen:** Nutze die unterstützten Platzhalter `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.status}}`, `{{ticket.priority}}`, `{{ticket.category}}`, `{{ticket.service_center}}`, `{{requester.name}}`, `{{requester.first_name}}`, `{{requester.email}}`, `{{requester.department}}`, `{{agent.name}}`, `{{agent.first_name}}`, `{{agent.email}}` und `{{date.today}}` (abwärtskompatible Aliase wie `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}` und `{{service_center.name}}` werden ebenfalls aufgelöst).
   * Sowohl im Textbaustein- als auch im Makro-Dialog steht eine ausklappbare Platzhalter-Liste zum direkten Einfügen per Klick bereit.

### 2.2 1-Klick-Aktions-Makros konfigurieren (`/admin/macros`)
1. Öffne `/admin/macros` und klicke auf **Neues Makro erstellen**.
2. Vergib Name, Beschreibung und optionalen Service-Center-Scope.
3. Stelle im **Aktions-Konfigurator (`actions_json`)** die gewünschten Einzelschritte zusammen, die beim Ausführen des Makros gemeinsam ausgeführt werden sollen:
   * **Status ändern (`set_status`):** z. B. Wechsel auf `in_progress`, `pending_customer` oder `resolved`.
   * **Zuweisung steuern (`assign_to`):** `current_user` (*Dem ausführenden Bearbeiter zuweisen*), `unassign` (*Zuweisung aufheben*) oder eine feste Bearbeiter-ID.
   * **Priorität / Dringlichkeit anpassen (`set_priority`):** Optionales Anheben oder Absenken.
   * **Kommentar / Notiz anfügen (`add_comment`):** Wahlweise *Öffentlicher Kommentar* oder *Interne Notiz* mit freiem Text oder verknüpftem Textbaustein (inkl. Platzhalter-Auflösung).
   * **Service-Center-Transfer (`transfer_service_center`):** Übergabe an ein definiertes Ziel-Service-Center.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `tickets.edit` | Vorhandene Textbausteine und Makros in Tickets anwenden | `agent`, `teamlead`, `admin` |
| `canned_responses.manage` | Textbausteine und `/`-Shortcuts unter `/admin/canned-responses` verwalten | `admin`, `teamlead` |
| `macros.manage` | 1-Klick-Aktions-Makros unter `/admin/macros` erstellen, bearbeiten und löschen | `admin`, `teamlead` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Textbausteine und Makros werden synchron während der Ticketbearbeitung ausgeführt. Falls ein Makro einen öffentlichen Kommentar oder einen Statuswechsel mit Benachrichtigungspflicht auslöst, reiht der `MacroService` die resultierenden E-Mails automatisch in die asynchrone `mail_queue` (`cli/cron_mail_queue.php`) ein.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Atomare Transaktionssicherheit:** Jede Makro-Ausführung läuft innerhalb einer einzigen PDO-Transaktion des `MacroService` und validiert sämtliche Schritte gegen die aktive `TicketStateMachine`. Schlägt ein Teilschritt fehl (z. B. unerlaubter Statusübergang), wird das gesamte Makro sauber per Rollback zurückgerollt.
* **Audit-Trail:** Im `audit_logs`-Stream wird sowohl die Pflege der Vorlagen (`canned_response.created`, `macro.updated`) als auch jede Anwendung eines Makros auf ein Ticket (`ticket.macro.applied` inkl. `macro_id` und ausgeführten Aktionen) protokolliert.
