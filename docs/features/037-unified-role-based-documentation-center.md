# [F-037] Einheitliches, rollenbasiertes Dokumentations-Center & dynamische Link-Standardisierung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Knowledge Management, Continual Improvement
* **Verwandte Features:** F-004 (User Role & Permission Management), F-012 (Smart Search & Ticket Deflection), F-019 (Modular Architecture)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher waren Systemdokumentation und Handbücher über verschiedene Routen verteilt (`/admin/documentation`, `/admin/settings/documentation`, `/kb/manual/user`, `/kb/manual/admin`). 
Beim Rendern von Markdown-Dateien wurden relative Verlinkungen wie `[Härtung](hardening.md)` nicht konvertiert, wodurch Browser sie relativ zum aktuellen Pfad auflösten (z. B. unzulässiges `http://localhost:8080/admin/hardening.md` mit 404-Fehler). Zudem gab es keine Trennung zwischen Administrationsdokumentation und rollenspezifischer Benutzerdokumentation innerhalb des modernen 2-Spalten-Explorers.

Ziel dieser Erweiterung ist:
1. **Einheitliche Link-Standardisierung im Renderer (`MarkdownHelper`):** Alle Markdown-Referenzen (`*.md`) und historischen Pfade werden view-seitig dynamisch in die Zielroute des Dokumentations-Centers umgewandelt (`/documentation/admin?doc=...` bzw. `/documentation/user?doc=...`), ohne die Markdown-Dateien selbst modifizieren zu müssen.
2. **Saubere Routentrennung:** 
   - `/documentation/admin` für Administratoren und Revisoren.
   - `/documentation/user` für Melder, Fach- und Bearbeiterrollen mit rollenbasierter Filterung der sichtbaren Dokumente.
   - `/documentation` als zentrale Einstiegsweiche mit intelligenter rollenbasierter Weiterleitung.
3. **Zentralisierung in der Wissensdatenbank:** Die bisherigen zwei getrennten Kacheln in `/kb` werden durch eine einheitliche Kachel „Dokumentations-Center & Handbücher“ ersetzt.
4. **Ergonomischer Sidebar-Footer-Einstieg:** Der statische Text „ServiceAnker“ in der Sidebar wird zu einem klickbaren Schnellzugriff „ServiceAnker Dokumentation“ veredelt, der sich im eingeklappten Zustand nahtlos in ein passendes SVG-Icon verwandelt.

### User Stories
* **Als Administrator** möchte ich über `/documentation/admin` vollumfänglichen Zugriff auf alle Master-, Architektur-, Richtlinien- und Feature-Dokumente haben, wobei alle internen Links zuverlässig funktionieren.
* **Als Melder / Endanwender** möchte ich über `/documentation/user` das Benutzer-Handbuch einsehen können, ohne mit technischen Entwicklungs- oder Sicherheitsdokumenten überfrachtet zu werden.
* **Als Bearbeiter oder Prüfer** möchte ich im Dokumentations-Center genau die Dokumente vorfinden, die für meine Aufgabenstellung relevant sind.
* **Als Anwender** möchte ich aus jedem Dokument heraus auf Querverweise klicken können, ohne auf fehlerhafte Pfade wie `/admin/hardening.md` zu laufen.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Erlaubte Dokumente im Katalog | Standard-Startdokument | Einstiegsroute |
| :--- | :--- | :--- | :--- |
| **Requester** (Melder) | `USER_MANUAL.md` | `USER_MANUAL.md` | `/documentation/user` |
| **Agent / Teamlead / Approver / Asset Manager** | `USER_MANUAL.md`, `PERMISSIONS.md`, `roadmap.md` | `USER_MANUAL.md` | `/documentation/user` |
| **Revisor** (Prüfer / Audit) | `USER_MANUAL.md`, `ADMIN_MANUAL.md`, `PERMISSIONS.md`, `hardening.md`, `architecture_decisions.md` | `ADMIN_MANUAL.md` | `/documentation/admin` |
| **Admin** (oder Inhaber von `system.settings`) | **Alle Dokumente** (Master, Architektur, Richtlinien, Features) | `TECHNICAL_DOCUMENTATION.md` | `/documentation/admin` |

---

## 3. Datenbank-Design & Migrationen

*Keine Datenbank-Migration erforderlich, da Dokumentationsdaten via Documentation-as-Code aus dem Dateisystem (`/docs`) bezogen werden und bestehende RBAC-Rollen (`UserRole`) und Session-Berechtigungen genutzt werden.*

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* `App\Core\MarkdownHelper`: Erweiterung der Rendering-Pipeline um einen kontextsensitiven `$docBasePath` Parameter zur dynamischen Rewriting-Logik aller `.md`- und Handbuch-Hyperlinks.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* `DocumentationService` (optional bzw. gekapselt in `DocumentationController`): Ermittelt und filtert den Dokumentenkatalog anhand der Benutzerrolle (`UserRole`) und Berechtigungen (`system.settings`).

---

## 6. Controller, Views & API-Endpunkte

* **`App\Controllers\DocumentationController`:**
  * `GET /documentation`: Zentrale Weiche (Redirect je nach Rolle).
  * `GET /documentation/admin`: Admin- & Revisor-Dokumentations-Center.
  * `GET /documentation/user`: Rollenbezogenes Endanwender- und Bearbeiter-Dokumentations-Center.
  * `GET /admin/documentation`: Kompatibilitäts-Weiterleitung auf `/documentation/admin`.
  * `GET /kb/manual/user`: Kompatibilitäts-Weiterleitung auf `/documentation/user?doc=USER_MANUAL.md`.
  * `GET /kb/manual/admin`: Kompatibilitäts-Weiterleitung auf `/documentation/admin?doc=ADMIN_MANUAL.md`.
* **Views & Layout:**
  * `views/admin/settings/documentation.php` & `views/partials/doc_explorer_sidebar.php`: Zentraler, responsiver 2-Spalten-Dokumentations-Explorer (geteilt mit `/admin/settings?tab=documentation`) mit einklappbarer Navigations-Sidebar (`localStorage`), auf-/zuklappbaren Kategorien mit Zähler-Badges und intelligentem Startzustand, mehrzeiligen bereinigten Kurztiteln (ohne redundante Kategorie-/Modulnummern-Präfixe via `DocumentationLocaleService::formatSidebarEntryTitle()`), kompaktem Feature-ID-Kennzeichen, mehrwortfähiger Live-Suche inkl. Auto-Expand und mobilem Kompakt-Startzustand (`<= 992px`).
  * `views/kb/index.php`: Vereinheitlichte Kachel für das Dokumentations-Center.
  * `views/partials/sidebar.php` & `public/assets/css/main.css`: Klickbarer Footer-Link mit SVG-Icon (eingeklappt und ausgeklappt).

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen PHP-Dateien.
- [x] Relative Links wie `hardening.md`, `docs/hardening.md` oder `../hardening.md` führen nie zu 404 `/admin/hardening.md`, sondern zu `/documentation/admin?doc=hardening.md` bzw. `/documentation/user?doc=hardening.md`.
- [x] Unberechtigte Dokumenten-Aufrufe (`?doc=...`) werden abgewehrt und mit Fehlermeldung auf das Standarddokument umgeleitet.
- [x] Wissensdatenbank `/kb` besitzt eine einheitliche Kachel zum Dokumentations-Center.
- [x] Sidebar-Footer ist responsiv und eingeklappt als Icon sichtbar.
- [x] `php bin/verify_docs.php` schließt mit Exit-Code 0 ab.
- [x] Alle Unit- und Integrationstests laufen fehlerfrei durch.
