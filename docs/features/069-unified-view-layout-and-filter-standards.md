# [F-069] Einheitliches View-Layout: Seiten-Aktionsleisten, Such-/Filterleisten & Button-Platzierung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Service Design
* **Verwandte Features:** F-040, F-041, F-061, F-062

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Zuge des modularen Ausbaus von ServiceAnker sind über 125 PHP-Views entstanden, in denen zentrale Bedienelemente an unterschiedlichen Stellen sitzen und über modul-spezifische CSS-Duplikatklassen (`proc-toolbar`, `irm-page-toolbar`, `adm-cr-header`, `adm-int-toolbar`, `content-header`, `adm-cr-filter-bar`, `adm-cat-filter-bar`, `data-filter-bar` etc.) gestylt werden:
* Primäre Aktions-Buttons (z. B. *„+ Neuer Vertrag“*, *„+ Neues Gerät“*, *„Störung melden“*, *„+ Neuer Benutzer“*) stehen je nach Modul mal in einer freistehenden Leiste, mal im `.card-header` der Filter-Karte, mal im `.card-header` der Tabelle oder im rechten Teil einer einklappbaren `<details>`-Zeile.
* Such- und Filterleisten unterscheiden sich in Container (immer offen vs. `<details>`), Überschrift (mit/ohne `<h2>`), Feldreihenfolge (Suche links vs. rechts), Kontrollgröße (`.form-control` vs. `.form-control-sm`), Labels (sichtbar vs. nur Placeholder), Auto-Submit-Attribut (`data-submit-on-change` vs. `data-auto-submit`) und Sichtbarkeit von *„Zurücksetzen“*.
* Formular-Footer (`.form-actions` vs. `.form-actions-end`) und Tabellenzeilen-Aktionen variieren in Ausrichtung und Button-Reihenfolge.

Dieses Feature schafft einen **verbindlichen, einheitlichen Layout- und Komponenten-Standard** über alle Listen-, Detail-, Formular- und Administrationsansichten hinweg und sichert ihn automatisiert über `bin/verify_docs.php` und `DocumentationIntegrityTest` ab.

### User Stories
* **Als Bearbeiter oder Administrator** möchte ich, dass Primär- und Sekundäraktionen auf jeder Seite an exakt derselben Position oben rechts (`.page-toolbar`) stehen, damit ich mich modulübergreifend blind zurechtfinde.
* **Als Anwender** möchte ich in jeder Listenansicht eine sofort sichtbare, einheitlich aufgebaute Such- und Filterleiste (Suchfeld links, Dropdowns mit Sofort-Filterung, Filter-Buttons rechts), ohne erst Filterbereiche aufklappen oder unterschiedliche Bedienmuster lernen zu müssen.
* **Als Entwickler** möchte ich zentrale CSS-Komponenten (`.page-toolbar`, `.filter-card`, `.filter-bar`, `.form-actions`, `.table-actions`) und automatische Prüfregeln in `verify_docs.php`, damit neue Views niemals wieder abweichende Muster einführen.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Berechtigungs-Slugs erforderlich. Alle bestehenden Sichtbarkeits- und Berechtigungsprüfungen (`Session::hasPermission(...)`) in den Views bleiben unverändert erhalten.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Alle Admin- & Fach-Views im einheitlichen Layout | – |
| **Teamlead** | Alle Fach- & Reporting-Views im einheitlichen Layout | – |
| **Agent** | Alle Bearbeiter-Views im einheitlichen Layout | – |
| **Approver** | Freigabe- & Beschaffungs-Views im einheitlichen Layout | – |
| **Requester** | Self-Service-, Ticket- & Profil-Views im einheitlichen Layout | – |
| **Revisor** | Read-Only- & Audit-Views im einheitlichen Layout | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Änderungen oder Migrationen erforderlich (reines Frontend-/Layout-Standardisierungs-Feature).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an Enums, Models, DTOs oder Repositories erforderlich.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Keine Änderungen an Services oder Audit-Trail-Logik erforderlich.

---

## 6. Controller, Views, CSS & Verifikation

### 6.1 Verbindliche Layout-Architektur (Standard-Komponenten)
1. **Vertikale Seiten-Reihenfolge:**
   1. `.page-toolbar` (immer ganz oben als fester Ankerpunkt, über allen Karten)
   2. Optional: KPI-/Kennzahlen-Leiste (`.stat-bar`, `.grid-stats`)
   3. Optional: Such- & Filterleiste (`.card.filter-card`)
   4. Hauptinhalt (Tabellen-Karte, Detail-Grid, Formular-Karte)
2. **Seiten-Aktionsleiste (`.page-toolbar`):**
   * **Listen-Ansichten:** Links optional Schnellansichts-Tabs oder kompakter Zähler-Badge (`.badge-neutral`); rechts `.action-group` mit Sekundäraktionen und genau einem `.btn-primary` ganz außen rechts.
   * **Detail- & Formular-Ansichten:** Links `← Zurück`-Button (`.btn-outline.btn-sm`); rechts `.action-group` mit kontextuellen Aktionen (destruktive Aktionen links in der Gruppe, Hauptaktion `.btn-primary` ganz außen rechts).
3. **Such- & Filterleiste (`.card.filter-card` + `.filter-bar`):**
   * Immer offen sichtbar als kompakte Karte **ohne** eigenen `<h2>`-Header und **nicht** als einklappbares `<details>`.
   * Reihenfolge: Suchfeld immer links (`.filter-field-search`, flexibel breit), danach Dropdown-Filter (`.filter-field`), ganz rechts `.filter-actions`.
   * Einheitlich kompakt: `.form-control-sm` (32px) und `.btn-sm` mit kurzen `<label>`-Elementen darüber.
   * Interaktion: Dropdowns nutzen einheitlich `data-submit-on-change="true"` (ersetzt das duplizierte `data-auto-submit="true"`). Rechts stehen `Filtern` (`.btn-secondary.btn-sm`) sowie – ausschließlich bei mindestens einem aktiven Filter – `Zurücksetzen` (`.btn-outline.btn-sm`).
4. **Formular-Footer (`.form-actions`):**
   * Einheitlich rechtsbündig (`justify-content: flex-end`), Reihenfolge: zuerst `Abbrechen` (`.btn-outline` / `.btn-secondary`), ganz rechts die Hauptaktion (`Speichern` / `Anlegen` als `.btn-primary`).
5. **Tabellenzeilen-Aktionen (`.table-actions`):**
   * Aktionsspalte immer rechtsbündig (`<th class="text-right">` / `<td class="table-actions">`), kompakte `.btn-sm` / `.btn-outline`, destruktive Aktionen (`.text-danger`) stets ganz rechts in der Zeile.

### 6.2 Zentrale CSS- & JS-Anpassungen
* `public/assets/css/components.css`: Definition der kanonischen Komponenten `.page-toolbar`, `.page-toolbar-left`, `.page-toolbar-right`, `.filter-card`, `.filter-bar`, `.filter-field-search`, `.filter-field`, `.filter-actions`, `.form-actions`, `.table-actions` und Ablösung modul-spezifischer Duplikat-Klassen.
* `public/assets/js/modules/forms.js` & `public/assets/js/modules/procurement.js`: Einheitliche Nutzung von `data-submit-on-change="true"` (global delegiert in `forms.js`).

### 6.3 Automatisierte Durchsetzung
* `docs/gui_guidelines.md`: Verankerung der Layout- & Filter-Standards inkl. Aktualisierung von § 4 und § 5.
* `bin/verify_docs.php` & `tests/Unit/DocumentationIntegrityTest.php`: Prüfung 11 erkennt verbotene Alt-Klassen (`proc-toolbar`, `irm-page-toolbar`, `adm-cr-header`, `adm-macro-header`, `adm-int-toolbar`, `adm-scim-toolbar`, `adm-mail-page-header`, `adm-mail-hub-header`, `adm-cr-filter-bar`, `adm-cat-filter-bar`, `adm-mail-filter-form`, `data-filter-bar`, `content-header`) sowie veraltetes `data-auto-submit`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Zentrale CSS-Komponenten (`.page-toolbar`, `.filter-card`, `.filter-bar`, `.form-actions`, `.table-actions`) in `public/assets/css/components.css` vorhanden und responsiv (Desktop & Mobil, Hell- & Dark-Mode).
- [x] Alle Listen-, Detail-, Formular- und Admin-Views auf den einheitlichen Standard umgestellt.
- [x] Keine Verwendung mehr von `data-auto-submit` (überall einheitlich `data-submit-on-change="true"`).
- [x] `docs/gui_guidelines.md` und `docs/roadmap.md` vollständig synchronisiert.
- [x] `php bin/verify_docs.php` (`Alle 11 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler.
