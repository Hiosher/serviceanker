# Modul-Handbuch (Administration): 05. Wissensdatenbank (Knowledge Base)

> **Systemmodul:** `SystemModule::KNOWLEDGE_BASE` (`knowledge_base`)  
> **Modul-Schalter:** `module.knowledge_base.enabled` · `.env`: `MODULE_KNOWLEDGE_BASE_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Knowledge Manager (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/05_knowledge_base.md`](../user/05_knowledge_base.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Wissensdatenbank (`knowledge_base`)** stellt die Infrastruktur für redaktionelle Selbsthilfe-Artikel, interne Support-Runbooks, die **Known Error Database (KEDB)** sowie die **Smart-Search Ticket Deflection Engine (`F-012`)** bereit. Es nutzt die zentrale Kategorienverwaltung (`CategoryService`) und arbeitet bei aktiviertem KI-Modul eng mit dem semantischen Such- und Artikelentwurfs-Assistenten zusammen.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Kategorien & Service-Center-Mapping** | `/admin/categories` | `CategoryController`, `CategoryApiController` | `CategoryService` (`categories`, `category_service_centers`) |
| **Wissensartikel & KEDB-Verwaltung** | `/kb`, `/kb/create`, `/kb/{id}/edit` | `KnowledgeBaseController` | `KnowledgeBaseService` (`kb_articles`, `kb_feedback`) |
| **Ticket-Deflection & Smart-Search API** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | `TicketDeflectionService`, `SmartSearchService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Wissenskategorien & Service-Center-Scopes steuern (`/admin/categories`, `F-044`)
1. Öffne `/admin/categories` und lege Kategorien mit dem Geltungsbereich (**Scope**) `Nur Wissensdatenbank (kb)` oder `Tickets & Wissensdatenbank (both)` an.
2. **Globale vs. Service-Center-spezifische Kategorien:**
   * Aktiviere **„Global gültig (`is_global`)“**, wenn Artikel dieser Kategorie für alle Bereiche sichtbar sein sollen.
   * Oder ordne die Kategorie gezielt einzelnen **Service-Centern** (z. B. *IT Service Desk*, *HR Personalservice*) zu – dadurch erscheinen beim Melden einer Störung in diesem Center vorrangig die fachlich passenden Deflection-Artikel.

### 2.2 Optimierung der Ticket-Deflection-Engine (`F-012`)
Die Deflection-Engine arbeitet zweistufig:
1. **Deterministisches Keyword- & Volltext-Matching (immer aktiv):**  
   Jeder veröffentlichte Artikel und jede Servicekatalog-Leistung verfügt über ein Feld **Keywords / Schlagworte**. Pflegen Redakteure dort typische Synonyme und Fehlercodes, erzielt die Live-Suche bereits ohne KI-Einsatz unmittelbare Treffer mit minimaler Latenz.
2. **Semantische LLM-Erweiterung (optional via `SystemModule::AI_ASSISTANT`):**  
   Ist in `/admin/llm` der Task `search_deflection` aktiviert, analysiert das Sprachmodell zusätzlich die Benutzerabsicht (*Intent*) und mappt umgangssprachliche Beschreibungen auf die vorhandenen Kategorien und Keywords.

### 2.3 Governance für Öffentliche Artikel vs. Interne Runbooks & KEDB
* **`visibility = public`:** Für alle Rollen freigegeben; fließt in die Endanwender-Suche und Ticket-Deflection auf `/tickets/create-incident` ein.
* **`visibility = internal`:** Nur für Bearbeiterrollen sichtbar; wird niemals in Endanwender-Suchergebnissen ausgeliefert.
* **`is_known_error = 1` (KEDB):** Kennzeichnet Artikel, die aus dem Problem Management (`09_problem_management`) stammen und dokumentierte Workarounds für bekannte Infrastruktur- oder Softwarefehler enthalten.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `kb.view` | Öffentliche Wissensartikel lesen und bewerten | Alle Rollen |
| `kb.view_internal` | Interne Support-Runbooks und technische KEDB-Einträge einsehen | `agent`, `teamlead`, `asset_manager`, `revisor`, `admin` |
| `kb.manage` | Wissensartikel und Known Errors erstellen, bearbeiten und veröffentlichen | `agent`, `teamlead`, `admin` |
| `deflection.use` | Live-Lösungsvorschläge (Smart-Search Ticket Deflection) abrufen (`F-018`) | Alle Rollen |
| `categories.manage` | Kategorien und Service-Center-Zuordnungen unter `/admin/categories` pflegen | `admin`, `teamlead` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Das Modul **Wissensdatenbank** arbeitet vollständig synchron im Web- und API-Request-Zyklus und benötigt keinen separaten Hintergrund-Cronjob. Statistische Deflection-Ereignisse (`deflection_logs`) und Artikel-Bewertungen stehen sofort in Echtzeit für das Reporting (`/reports`) bereit.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Revisionssicherheit:** Jede Erstellung, inhaltliche Änderung, Sichtbarkeitsumschaltung (`internal` ↔ `public`) oder Löschung eines Wissensartikels wird im `audit_logs`-Stream protokolliert.
* **Troubleshooting – Ein neu angelegter Artikel erscheint beim Melden einer Störung nicht als Vorschlag:**  
  Prüfe folgende drei Punkte:
  1. Steht der Artikel auf Status **Veröffentlicht (`is_published = 1`)**?
  2. Ist die Sichtbarkeit für Endanwender auf **Öffentlich (`visibility = public`)** gesetzt?
  3. Ist die Kategorie des Artikels entweder als **Global** markiert oder dem gewählten **Service-Center** zugeordnet?
