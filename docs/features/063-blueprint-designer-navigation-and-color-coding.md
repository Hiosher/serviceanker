# [F-063] Blueprint-Designer: Farbkodierte Phasen-/Gate-Karten, Einklappbarkeit & Sticky Strukturübersicht

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Portfolio Management, Architecture Management, Continual Improvement
* **Verwandte Features:** F-046 (Anwendungsbeschaffung Core), F-056 (Flexibler Blueprint-Workflow & Triage-Engine), F-057 (Ausklappbare rechte Beschaffungsakte), F-061 (Dark-Mode), F-062 (Globale Farbschemata)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Beim Erstellen und Bearbeiten umfangreicher Beschaffungs-Blueprints (`/admin/app-procurement/blueprints/create` bzw. `/admin/app-procurement/blueprints/{id}/edit`) mit vielen Phasen, parallelen Fach-Gates, Bedingungs-Regeln, Checklisten und Standard-Testfällen verliert man im visuellen Designer schnell den räumlichen Überblick:
* Alle Phasen- und Gate-Karten teilen denselben neutralen Rahmen, wodurch Phasen- und Gate-Grenzen beim Scrollen schwer voneinander zu unterscheiden sind.
* Alle Phasen und Gates sind dauerhaft vollständig ausgeklappt, sodass lange Formularseiten entstehen.
* Es fehlt eine kompakte, permanent sichtbare Strukturübersicht, die auf einen Blick zeigt, welche Phasen und Gates existieren und an welcher Stelle man sich gerade befindet.

Mit **F-063** wird der visuelle Blueprint-Designer um gezielte Orientierungs- und Ergonomiefunktionen erweitert:
1. **Farbkodierte linke Kartenränder für Phasen & Gates (Design-Token-basiert):**
   * **Phasen (`.bp-stage-card`):** Erhalten einen `5px` breiten linken Akzentrand in einer zyklischen 4-Farben-Rotation auf Basis bestehender Design-Tokens (`--primary`, `--revisor`, `--success`, `--warning`), sodass aufeinanderfolgende Phasen visuell klar abgegrenzt sind – kompatibel mit Hell-, Dunkel-Modus (`F-061`) und allen Corporate-Farbschemata (`F-062`).
   * **Gates (`.bp-gate-card`):** Erhalten einen `4px` breiten linken Rand im abwechselnden Zweifarben-Rhythmus innerhalb jeder Phase (gerade Positionen im Akzentton der übergeordneten Phase `var(--bp-stage-accent)`, ungerade Positionen im neutralen Schiefer-Kontrastton `var(--text-muted)`).
2. **Sticky Strukturübersicht auf der rechten Seite (`.bp-outline-sidebar`):**
   * Neben dem Visuellen Designer (Bereiche 2–5) wird auf Desktop-Ansichten (`>= 1201px`) eine fixierte (`position: sticky`) Strukturübersicht auf der rechten Seite eingeblendet (im JSON-Editor-Modus automatisch ausgeblendet).
   * Zeigt kompakt die Hauptabschnitte (1. Stammdaten, 2. Governance & Budget, 3. Fachfragebogen, 4. Phasen & Prüfschritte, 5. Abschluss) inklusive Mengenzählern sowie darunter den vollständigen Phasen- und Gate-Baum mit denselben Farbpunkten/-indikatoren wie an den Kartenrändern.
   * Titeländerungen an Phasen und Gates aktualisieren die Übersicht **live beim Tippen**.
   * **Kombiniertes Scrollspy- & Fokus-Tracking:** Beim Scrollen in `.app-scroll-area` werden aktiver Abschnitt, aktive Phase und aktives Gate automatisch hervorgehoben; beim Klick/Fokus in ein Eingabefeld springt die Markierung direkt auf die fokussierte Karte.
   * **Direktsprung & Aktions-Fuß:** Ein Klick auf einen Eintrag in der Übersicht klappt eingeklappte Ziele automatisch wieder auf, scrollt weich zur Zielkarte und hebt diese kurz visuell hervor. Im Aktions-Fuß stehen *„Alle zuklappen / Alle aufklappen“* sowie ein sekundärer *„Speichern“*-Button direkt aus jeder Scroll-Position bereit.
3. **Einklappbare Schritte 2 & 3 sowie Phasen- & Gate-Karten + Responsivität (`<= 1200px`):**
   * Schritt 2 (Verantwortlichkeiten, Mengengerüst & Budget), Schritt 3 (Fachlicher & regulatorischer Fragebogen) sowie alle Phasen- und Gate-Karten bleiben standardmäßig aufgeklappt, erhalten aber je einen kompakten Einklapp-Schalter (mit Mengenzähler-Badge bzw. kompakter Gate-Kopfzeile im eingeklappten Zustand), während alle Formularfelder im DOM erhalten bleiben (`syncFromDom()`). Über *„Alle zuklappen / Alle aufklappen“* in der Strukturübersicht werden Schritte 2 & 3 sowie alle Phasen gemeinsam gesteuert; ein Direktsprung klappt eingeklappte Abschnitte automatisch wieder auf.
   * Auf schmaleren Bildschirmen (`<= 1200px`) wandert die Übersicht als kompaktes, einklappbares Panel oberhalb von Bereich 2–5, sodass Formularfelder volle Breite behalten.

### User Stories
* **Als Prozess-Architekt / Administrator** möchte ich Phasen und Gates über farblich abwechselnde linke Kartenränder sofort visuell voneinander trennen können, damit ich mich beim Scrollen in komplexen Blueprints nicht verliere.
* **Als Prozess-Architekt / Administrator** möchte ich auf der rechten Seite eine kompakte Live-Übersicht mit aktueller Positionsmarkierung, Direktsprung und Ein-/Ausklappen haben, damit ich gezielt zu einzelnen Gates navigieren und den Blueprint direkt aus jeder Scroll-Position speichern kann.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungen benötigt; der Blueprint-Designer erfordert unverändert `procurement.blueprint.manage`.

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Voller Zugriff auf den erweiterten visuellen Blueprint-Designer | `procurement.blueprint.manage` |
| **Teamlead / Agent / Requester / Approver / Revisor** | Keine neue Berechtigung (Zugriff gemäß `F-046`) | – |

---

## 3. Datenbank-Design & Migrationen

Für dieses rein client- und view-seitige Ergonomie-Feature sind **keine Datenbank-Migrationen** erforderlich.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an PHP-Enums, Models, DTOs oder Repositories notwendig.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Die Speicher-, Validierungs- und Audit-Logik im `AppProcurementBlueprintService` sowie `AppProcurementBlueprintController` bleibt vollständig unverändert.

---

## 6. Controller, Views & GUI-Architektur

### View-Architektur (`views/admin/procurement_blueprints/form.php`)
* Feste Abschnitts-IDs `#bp-section-1` bis `#bp-section-5` auf den 5 Konfigurationskarten.
* Einführung des Split-Wrappers `#bp-designer-split` (`.bp-designer-split`) rund um `#visual-designer-sections` und die neue Seitenleiste `<aside id="bp-outline-sidebar" class="bp-outline-sidebar">`.
* Header- und Footer-Struktur von `#bp-outline-sidebar` vollständig frei von Inline-Scripts, Inline-Styles, `#hex`-Werten oder Emojis (Icons über `svg_icon(...)` aus `App\Core\IconHelper`).

### CSS-Design (`public/assets/css/components.css`)
* `.bp-designer-split`, `.bp-outline-sidebar`, `.bp-outline-header`, `.bp-outline-body`, `.bp-outline-footer` und aktive Scrollspy-/Fokus-Klassen (`.is-active`, `.bp-jump-highlight`).
* `.bp-stage-accent-0` bis `.bp-stage-accent-3` (`--bp-stage-accent`), `.bp-gate-card`, `.bp-gate-even`, `.bp-gate-odd`, `.bp-gate-header`, `.bp-stage-card.is-collapsed`, `.bp-gate-card.is-collapsed`.
* Responsive Medienabfrage `<= 1200px` für einklappbare Platzierung oberhalb von Bereich 2–5 sowie `@media print`.

### JavaScript-Modul (`public/assets/js/modules/procurement_blueprint_designer.js`)
* Erweiterung von `renderStages()` um Phasen-Akzentklassen (`sIdx % 4`), abwechselnde Gate-Klassen (`gIdx % 2`), kompakte Gate-Kopfzeilen sowie `WeakSet`-gestützten Einklappzustand (`collapsedStageObjs`, `collapsedGateObjs`), sodass Umsortierungen und DOM-Synchronisierung (`syncFromDom()`) verlustfrei bleiben.
* `renderOutline()`: Live-Rendering der Abschnitts-, Phasen- und Gate-Übersicht inklusive Live-Titel-Synchronisierung auf `input`.
* Kombiniertes Scrollspy- (`.app-scroll-area`) & `focusin`-Tracking, Smooth-Scroll mit automatischem Aufklappen eingeklappter Ziele, „Alle zuklappen / Alle aufklappen“-Umschalter und Ausblendung von `#bp-designer-split` im JSON-Editor-Modus.

---

## 7. Abnahmekriterien & Testfälle

- [x] Phasen-Karten zeigen zyklisch abwechselnde linke Akzentränder (4 Design-Tokens); Gate-Karten wechseln innerhalb jeder Phase zweifarbig (Phasen-Akzent vs. neutraler Kontrastton).
- [x] Rechte Strukturübersicht (`.bp-outline-sidebar`) ist im Visuellen Designer (`>= 1201px`) sticky sichtbar, zeigt Abschnitte 1–5 sowie alle Phasen/Gates mit passenden Farbindikatoren und verschwindet im JSON-Modus.
- [x] Aktive Position wird kombiniert via Scrollspy (`.app-scroll-area`) und Fokus-Tracking markiert; Klick springt weich zum Ziel, klappt eingeklappte Karten automatisch auf und hebt das Ziel kurz hervor.
- [x] Phasen- und Gate-Karten lassen sich einzeln sowie global („Alle zuklappen / Alle aufklappen“) ein- und ausklappen, ohne dass `syncFromDom()` oder Formular-Speichern Daten verlieren.
- [x] Unter `<= 1200px` wandert die Übersicht als kompaktes, einklappbares Panel oberhalb von Bereich 2–5.
- [x] Strikte Einhaltung von `docs/gui_guidelines.md` sowie fehlerfreie Ausführung von `php bin/verify_docs.php` und der Unit-Tests.
