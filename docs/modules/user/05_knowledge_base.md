# Modul-Handbuch (Benutzer): 05. Wissensdatenbank (Knowledge Base)

> **Systemmodul:** `SystemModule::KNOWLEDGE_BASE` (`knowledge_base`)  
> **Zielgruppe:** Alle Rollen (Requester, Agent, Teamlead, Approver, Asset Manager, Revisor, Admin)  
> **Korrespondierendes Admin-Handbuch:** [`docs/modules/admin/05_knowledge_base.md`](../admin/05_knowledge_base.md)  
> **Gesamtreferenz:** [`docs/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Wissensdatenbank (`knowledge_base`)** bündelt geprüfte Selbsthilfe-Anleitungen (FAQs), technische Lösungsleitfäden (Runbooks) und bekannte Fehlerbilder (**Known Error Database – KEDB**) nach ITIL v4 (*Knowledge Management*). Durch die nahtlose Integration in den Melder-Einstieg (*Smart-Search Ticket Deflection*) hilft es Endanwendern, Probleme sofort selbst zu lösen, bevor überhaupt ein Ticket entsteht.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Wissensdatenbank-Portal & Suche** | `/kb` | `KnowledgeBaseController` | Alle Benutzer |
| **Wissensartikel lesen & bewerten** | `/kb/{id}` | `KnowledgeBaseController` | Alle Benutzer |
| **Neuen Artikel / Known Error verfassen** | `/kb/create` | `KnowledgeBaseController` | Agent, Teamlead |
| **Artikel bearbeiten & veröffentlichen** | `/kb/{id}/edit` | `KnowledgeBaseController` | Agent, Teamlead |
| **Live-Lösungssuche (Ticket Deflection)** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | Alle Benutzer |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Sichtbarkeitsebenen & Artikeltypen
* **Öffentliche Selbsthilfe-Artikel (`visibility = public`):** Für alle angemeldeten Endanwender (Requester) sichtbar. Geschrieben in klarer, verständlicher Sprache mit Schritt-für-Schritt-Anleitungen (z. B. *„VPN-Verbindung unter Windows 11 einrichten“*).
* **Interne Bearbeiter-Runbooks (`visibility = internal`):** Ausschließlich für Support-Mitarbeiter (`Agent`, `Teamlead`, `Asset Manager`, `Revisor`, `Admin`) einsehbar. Enthalten technische Diagnoseschritte, Serverpfade oder Admin-Prozeduren.
* **Known Error Database (`is_known_error = 1` / KEDB):** Dokumentiert bestätigte Fehlerursachen (Root Causes) aus dem Problem Management inklusive eines sofort anwendbaren **Workarounds**, bis der Fehler durch einen Change endgültig behoben ist.

### 2.2 Kategorien-Scopes & Schlagworte (`F-012`, `F-044`)
* Jeder Wissensartikel ist einer zentralen Kategorie zugeordnet, die über Scopes (`kb` oder `both`) und optionale Service-Center-Zuordnungen gesteuert wird.
* Über hinterlegte **Keywords / Tags** (z. B. `outlook, zertifikat, passwort, vpn`) wird der Artikel sowohl bei exakter Stichwortsuche als auch über die optionale semantische KI-Absichtserkennung sofort gefunden.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Lösungen finden & Selbsthilfe nutzen
1. **Direktsuche im Wissensportal (`/kb`):**
   * Gib deine Frage oder Fehlermeldung in das zentrale Suchfeld ein oder filtere nach Kategorien (z. B. *Arbeitsplatz & Hardware*, *Netzwerk & VPN*, *E-Mail & Kollaboration*).
   * Das System schlägt dir simultan passende **Wissensartikel** zur Selbsthilfe sowie passende **Servicekatalog-Leistungen** vor.
2. **Smart-Search während der Störungsmeldung (`/tickets/create-incident`):**
   * Sobald du beim Melden einer Störung den Betreff eintippst, blendet ServiceAnker passende Artikel ein.
   * Klicke auf einen Vorschlag, um die Anleitung direkt im Seitenpanel zu lesen. Konnte dein Anliegen damit behoben werden, klicke auf **„Problem gelöst (kein Ticket nötig)“** – dieser Erfolg wird anonymisiert als *Ticket Deflection* gezählt.
3. **Artikel-Feedback geben (`/kb/{id}`):**
   * Klicke am Ende eines Artikels auf **„War dieser Artikel hilfreich? Ja / Nein“**, damit das Redaktionsteam veraltete Anleitungen schnell erkennt.

### 3.2 Für Bearbeiter & Spezialisten (Agents & Teamleads): Wissen erfassen & pflegen
1. **Neuen Artikel anlegen (`/kb/create`):**
   * Wähle **Kategorie** und **Sichtbarkeit** (*Öffentlich für alle* vs. *Nur intern für Support*).
   * Hinterlege prägnante **Schlagworte (Keywords)** für die Deflection-Engine.
   * Verfasse den Inhalt in strukturiertem Markdown (Überschriften, nummerierte Listen, Codeblöcke).
   * Handelt es sich um einen bekannten Fehler mit Zwischenlösung, aktiviere **„Als Known Error (KEDB) markieren“** und trage Symptom, Ursache sowie den konkreten **Workaround** ein.
2. **KI-gestützter KB-Artikelentwurf aus gelösten Tickets (`F-028`):**
   * Ist in einem Ticket eine nachhaltige Lösung dokumentiert, klicke in der Ticket-Ansicht auf **„KI: KB-Artikelentwurf generieren“**.
   * Der KI-Assistent abstrahiert das Problem und die Lösung (unter Entfernung personenbezogener Daten) zu einem strukturierten Entwurf, den du im Editor prüfen, anpassen und veröffentlichen kannst (*Human-in-the-Loop*).

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** Bearbeiter können Wissensartikel und Known-Error-Workarounds direkt mit einem Ticket verknüpfen (`/tickets/{id}/link`), sodass der Lösungstext im Ticketverlauf referenziert wird.
* **Problem Management (`09_problem_management`):** Aus jedem untersuchten Problem (`PRB#`) lässt sich mit einem Klick ein KEDB-Eintrag in der Wissensdatenbank erzeugen oder aktualisieren.
* **Globale Spotlight-Suche (`00_base`):** Über `Strg + K` werden veröffentlichte Wissensartikel von jeder Stelle der Anwendung aus in Echtzeit durchsucht.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Tipp für hohe Ticket-Deflection-Raten:** Verwende im Titel und in den Keywords genau die Begriffe und Fehlercodes, die Endanwender typischerweise in ihre Störungsmeldung eintippen (z. B. *„Fehler 0x800f0922“* oder *„Netzlaufwerk fehlt“*).
* **Sehen Endanwender interne Runbooks oder technische Workarounds?**  
  Nein. Artikel mit der Sichtbarkeit *Intern (`internal`)* werden auf Serverebene vor der Auslieferung an die Rolle `requester` strikt herausgefiltert – sowohl im Portal `/kb` als auch in der Live-Suche.
* **Wo finde ich die System- und Modul-Handbücher von ServiceAnker?**  
  Über die hervorgehobene Kachel **„System- & Benutzerhandbücher“** oben im Wissensportal (`/kb`) oder über den Link im Fußbereich der linken Seitenleiste gelangst du direkt in das Dokumentations-Center (`/documentation`).
