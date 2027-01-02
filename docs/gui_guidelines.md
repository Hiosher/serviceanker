# ServiceAnker – GUI Design- & Gestaltungsrichtlinien

> **Version:** 1.8.1  
> **Zielgruppe:** Frontend- & Backend-Entwickler, UI-/UX-Designer, Reviewer & KI-Coding-Agenten  
> **Gültigkeitsbereich:** Verbindliche Design-, CSS-Token-, Komponenten-, Barrierefreiheits-, Tonalitäts- und View-Richtlinien der WebGUI  
> **Verwandte Dokumente:** [Architektur- & Projektregeln](architecture_decisions.md) · [Technische Gesamtdokumentation](TECHNICAL_DOCUMENTATION.md) · [Benutzer-Handbuch](USER_MANUAL.md)

---

Dieses Dokument definiert die verbindlichen Gestaltungs-, Layout- und Usability-Regeln für die Benutzeroberfläche (**WebGUI**) von **ServiceAnker**.
Ziel ist eine ruhige, aufgeräumte, barrierefreie und intuitive Arbeitsumgebung für Melder, Bearbeiter und Administratoren – ohne visuelle Überladung, ohne Framework-Ballast und mit schnellen Ladezeiten.

---

## 1. Grundprinzipien & Design-Philosophie

1. **Klarheit und Zweckmäßigkeit (Noise Reduction):**
   * Die GUI ist ein Arbeitswerkzeug für den IT-Service. Jedes visuelle Element muss einen konkreten Arbeitszweck erfüllen.
   * Keine dekorativen Füllelemente, Werbe- oder Marketingtexte.
   * Erklärabsätze unter Titeln und überflüssige Hilfetexte unter Formularfeldern werden vermieden.
2. **Konsistenz:**
   * Gleiche Funktionen sehen überall gleich aus, nutzen dieselben CSS-Klassen und stehen an vorhersehbaren Stellen.
3. **Kein externer Framework-Ballast:**
   * Reines semantisches HTML5, modernes CSS mit Custom Properties (CSS-Variablen), Flexbox und CSS-Grid.
   * Kein Bootstrap-, Tailwind- oder Icon-CDN. Dadurch 100% DSGVO-konform (kein Drittanbieter-Tracking), offlinefähig und minimaler Datenverkehr.
4. **Desktop-First mit solider Mobil-Nutzbarkeit:**
   * Optimiert für Desktop-Arbeitsplätze im Service Desk (1920×1080 / 1440×900), responsiv bedienbar auf Tablets und Smartphones (z. B. QR-Barcode-Scan im Lager).

---

## 2. Design-Tokens & Farbpalette (`public/assets/css/main.css`)

Alle Farben und Basismaße sind zentral über CSS Custom Properties definiert. Direkte Hex-Farbwerte (`#...`) in View-Dateien oder Inline-Styles sind verboten.

### 2.1 CSS-Variablen im Überblick

```css
:root {
    /* Hintergründe & Oberflächen */
    --bg-body:       #f1f5f9;  /* Kühles Hellgrau für den Seitenhintergrund */
    --bg-surface:    #ffffff;  /* Reines Weiß für Karten, Tabellen und Eingabefelder */
    --bg-sidebar:    #0f172a;  /* Dunkles Schieferblau für maximale Sidebar-Trennung */
    --border-color:  #e2e8f0;  /* Dezent abgrenzende Linien und Rahmen */

    /* Text & Typografie */
    --text-main:     #0f172a;  /* Fast Schwarz für optimalen Kontrast */
    --text-muted:    #64748b;  /* Sekundäre Metadaten, Beschriftungen und Hints */

    /* Marken- & Primärfarben */
    --primary:       #2563eb;  /* ServiceAnker Blau (Hauptaktionen, aktive Links) */
    --primary-hover: #1d4ed8;  /* Interaktionszustand bei Hover/Fokus */

    /* Semantische Statusfarben */
    --success:       #16a34a;  /* Grün: Erledigt, Gelöst, Im Zeitplan, Aktiv */
    --warning:       #d97706;  /* Bernstein: Wartend, Warnstufe, Pausiert */
    --danger:        #dc2626;  /* Rot: Störung P1, Frist überschritten, Fehler, Löschen */
    --revisor:       #7c3aed;  /* Violett: Revisions- & Prüfstatus */

    /* Geometrie & Tiefenwirkung */
    --radius:        8px;      /* Standard-Eckenabrundung für Cards & Panels */
    --shadow-sm:     0 1px 3px rgba(15, 23, 42, 0.08); /* Feiner, weicher Schatten */
}
```

### 2.2 Dark-Mode, Dreistufiger Darstellungs-Umschalter (`F-061`) & Globale Farbschemata (`F-062`)
* **Drei Darstellungsmodi (`F-061`):** ServiceAnker unterstützt pro Benutzer die Modi **System** (`data-theme="system"`, Standard – folgt automatisch der Betriebssystemeinstellung via `@media (prefers-color-scheme: dark)`), **Hell** (`data-theme="light"`) und **Dunkel** (`data-theme="dark"`).
* **Globale Corporate-Farbschemata & Typografie-Farben (`F-062`):** Administratoren wählen unter `/admin/settings?tab=appearance` das instanzweite Farbschema (`data-color-scheme="blue|teal|emerald|indigo|amber|slate|custom"` am `<html>`-Wurzelelement). Neben den 6 kuratierten Paletten (inkl. harmonisch abgestimmter Schriftfarben) in `public/assets/css/main.css` erzeugt `App\Services\ColorSchemeService` für eigene Marken- und Schriftfarben (`custom`: Primärfarbe, Sidebar-Hintergrund sowie Haupttext-, Sidebar-Schrift- und Button-Schriftfarbe) automatisch alle Hell-/Dunkel-Nuancen in `storage/appearance/custom-scheme.css` (ausgeliefert über `/appearance/custom-scheme.css`, ohne `<style>`-Tags oder Hex-Literale in Views).
* **Slate-Dark-Farbpalette (`html[data-theme="dark"]`):**
  * `--bg-body: #0f172a` (Seitenhintergrund), `--bg-surface: #1e293b` (Karten, Tabellen, Modale), `--bg-sidebar: #090d16` (abgesetzte Sidebar), `--bg-input: #0f172a` (Eingabefelder).
  * `--text-main: #f1f5f9`, `--text-secondary: #cbd5e1`, `--text-muted: #94a3b8`, `--border-color: #334155`.
  * Gedämpfte semantische Status- und Badge-Hintergründe (`rgba(...)`) mit aufgehellten Akzenttexten für lückenlose Lesbarkeit nach WCAG 2.1 AA.
* **Flackerfreies Server-Rendering (Zero-FOUC):** Die Helligkeitspräferenz wird über `public/assets/js/modules/theme.js` synchron in `localStorage` und im Cookie `serviceanker_theme` gespeichert; das globale Farbschema wird über `storage/appearance.json` durch `App\Core\View` bereitgestellt und bereits serverseitig in `views/layouts/app.php` und `views/layouts/guest.php` auf `<html data-theme="..." data-color-scheme="...">` gerendert. Druckansichten (`@media print`) erzwingen stets das helle Standard-Drucklayout.

### 2.3 Barrierefreiheit & Kontraste (WCAG 2.1 AA)
* Fließtext auf Flächen muss mindestens ein Kontrastverhältnis von **4.5:1** aufweisen.
* Status-Badges und Icons müssen mindestens **3:1** gegen ihren Hintergrund kontrastieren.
* Text niemals ausschließlich über Farbe vermitteln: Status-Badges kombinieren immer Farbe mit klarem Text (z. B. grün + „Im Zeitplan“).

---

## 3. Typografie & Schriftregeln

### 3.1 System-Font-Stack
Um externe Anfragen (Google Fonts) zu vermeiden und native Rendering-Geschwindigkeit zu gewährleisten, nutzt ServiceAnker den nativen Betriebssystem-Font-Stack:
```css
font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
```
Für technische Kennungen (Ticketnummern `INC#2026-0001`, Asset-Tags, GUIDs, IP-Adressen, JSON) gilt der Monospace-Stack:
```css
font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
```

### 3.2 Typografische Hierarchie

| Ebene | Element / Klasse | Schriftgröße | Schriftschnitt | Verwendung |
|---|---|---|---|---|
| **Titel 1** | `h1`, `.topbar-title h1` | 1.20rem – 1.35rem | Fett (700) | Einmalig pro Seite in der oberen Leiste |
| **Titel 2** | `h2`, `.card-header h2` | 1.05rem – 1.15rem | Halbfett (600) | Abschnitts- und Kartenüberschriften |
| **Titel 3** | `h3` | 0.95rem – 1.00rem | Halbfett (600) | Unterabschnitte in Formularen oder Modalen |
| **Fließtext** | `p`, `td`, `input`, `select` | 0.90rem – 0.95rem | Normal (400) | Standardtext, Tabellenzeilen, Formulare |
| **Labels** | `label`, `.stat-label`, `th` | 0.80rem – 0.85rem | Halbfett (600) | Feldbezeichner, Tabellenköpfe |
| **Metadaten** | `.text-muted`, `.user-role` | 0.75rem – 0.80rem | Normal (400) | Datumsangaben, Zähler, Fußzeilen |
| **Badges** | `.badge` | 0.72rem – 0.78rem | Halbfett (600) | Statuskennzeichnungen |

---

## 4. Layout-Architektur & Rastersystem

Das Layout gliedert sich in zwei Hauptbereiche:
```
+---------------------------------------------------------------------------------+
| Sidebar (260px / einklappbar) | Topbar (Standortanzeige links, Hilfe & Profil rechts) |
| - Logo & Marke                +-------------------------------------------------+
| - Hauptkategorien mit Icons   | Haupt-Arbeitsbereich (.app-content, 100% Breite)|
| - Einklapp-Toggle             | - Optionale Status-Banner (nur bei Störung)     |
| - Footer                      | - Suchschlitz & Wegweiser-Kacheln / Tabellen    |
+---------------------------------------------------------------------------------+
```

### 4.1 Topbar (Kopfzeile), Schnellzugriffe & Benutzer-Menü
* **Linksbündige Standortanzeige & Pin-Aktion (`.topbar-location`):**
  * Zeigt dem Anwender immer unmissverständlich, in welchem Bereich er sich aktuell befindet (z. B. „Startseite“, „Support“, „Tickets > Störung melden“).
  * Über das Pin-Icon (`svg_icon('pin')`) neben dem Seitentitel sowie die anschließende Schnellzugriffsleiste (`UserQuickLinkController`, `F-040`) können bis zu 8 häufig genutzte Ansichten angeheftet und über den `+`-Dialog verwaltet werden.
  * Klare, schnörkellose Typografie ohne redundante Untertitel.
  * **Keine redundante Seitenüberschrift im Inhaltsbereich:** Da der Seitentitel bereits prominent als `<h1>` in der Topbar angezeigt wird, darf er in der View nicht erneut als (fast) identisches `<h2>` in einer Toolbar oder im Kopf der Hauptkarte wiederholt werden. Zähler werden stattdessen als kompaktes `.badge-neutral` dargestellt und Aktions-Buttons rechtsbündig (`.justify-content-end`) ausgerichtet. `<h2>` bleibt echten, voneinander abgegrenzten Unterabschnitten vorbehalten.
* **Zentrierte Globale Schnellsuche (`Strg + K` / Spotlight, `GlobalSearchController`):**
  * Öffnet per Klick oder Tastenkürzel `Strg + K` (`Cmd + K`) das modulübergreifende Suchfenster (`public/assets/js/modules/topbar_ergonomics.js`).
* **Rechtsbündige Schnellaktionen (Icon-basiert):**
  * **Hilfe-Icon (`?`):** SVG-Icon (`svg_icon('help-circle')`) führt direkt zur Wissensdatenbank oder öffnet ein Kontext-Hilfe-Panel.
  * **Benutzer-Avatar & Kompaktes Dropdown:** Ein klickbarer Avatar-Button mit SVG-Icon (`svg_icon('user')`), der ein kompaktes Flyout-Dropdown öffnet.
  * **Inhalt des Benutzer-Dropdowns:**
    * Name und Rolle des angemeldeten Benutzers (z. B. „Max Mustermann (Melder)“).
    * Trennlinie.
    * Link zu „Mein Profil & Kennwort“ (inkl. MFA, Benachrichtigungen und Stellvertreter).
    * Trennlinie.
    * 3-Wege Segmented Control (`.theme-segmented-control`) zur sofortigen Umschaltung des Darstellungsmodus (**System**, **Hell**, **Dunkel** mit den Icons `workstation`, `sun`, `moon`, `F-061`).
    * Trennlinie.
    * Abmelde-Formular („Abmelden“).
  * Dadurch bleibt die Kopfzeile extrem ruhig und aufgeräumt.

### 4.2 Sidebar (Navigation)
* **Standardbreite:** ca. 260px mit dunklem Schiefer-/Mitternachtsblau (`--bg-sidebar`).
* **Icons vor Hauptkategorien:**
  * Jeder oberste Hauptmenüpunkt bzw. jede aufklappbare Gruppe (`.nav-section`) erhält links ein zugehöriges SVG-Icon (z. B. `grid` für Übersicht, `ticket` für Tickets, `book-open` für Wissen, `shield` für IRM, `settings` für Administration).
  * Aktive Menüpunkte werden mit einer abgerundeten, kontraststarken Hervorhebung (Pill-Highlight in `--primary`) markiert.
* **Einklappbarkeit (Collapsible Sidebar / Icon-Rail):**
  * Die Sidebar ist optional über den Toggle-Button im Kopfbereich der Sidebar auf eine schlanke Icon-Leiste (Icon-Rail, `72px`) reduzierbar.
  * Bei reduzierter Sidebar werden die Text-Unterpunkte innerhalb der Leiste ausgeblendet; beim Hovern oder Klicken auf ein Kategorie-Icon öffnet sich rechts daneben ein schwebendes Flyout-Menü (`.sidebar-flyout`) mit dem Kategorienamen und allen zugehörigen Unterpunkten.
  * Zustand wird im Browser-LocalStorage gespeichert.

### 4.3 Spacing-Skala & Verbindliches ServiceAnker-Utility-Set
Abstände zwischen Komponenten folgen festen Werten:
* `0.25rem` (4px): Minimaler Abstand zwischen Label und Eingabefeld (Token `xs`).
* `0.50rem` (8px): Abstand zwischen Buttons oder Badges (Token `sm`).
* `0.75rem` (12px): Innenabstand (Padding) von Tabellenzellen und Inputs.
* `1.00rem` (16px): Standard-Lücke in Formularen (`.form-stack`, Token `md`).
* `1.25rem` – `1.50rem` (20–24px): Padding von Karten (`.card`) und Raster-Abstände (`gap: 1.25rem`, Token `lg`).
* `1.75rem` – `2.00rem` (28–32px): Hauptabstand der Arbeitsfläche (`.app-content`, Token `xl`).

**Verbindliche ServiceAnker-Utility-Klassen (`public/assets/css/main.css`):**
Bootstrap-Utility-Klassen (`d-none`, `d-flex`, `d-inline-flex`, `d-block`, `d-inline`, `flex-wrap`, `align-items-*`, `justify-content-*`, `gap-0..5`, `m*-0..5`, `p*-0..5`, `fw-*`, `font-weight-bold`, `fs-1..6`, `small`, `h1..h6`, `row`, `col-*`, `badge-secondary`, `btn-warning/info/success`) sind in Views, JS und CSS strikt untersagt und werden durch `bin/verify_docs.php` sowie `DocumentationIntegrityTest` blockiert. Stattdessen sind ausschließlich folgende lokal definierte ServiceAnker-Utilities zulässig (und jede genutzte Utility-Klasse aus diesen Namensräumen muss als Selektor in `main.css` oder `components.css` existieren):
* **Spacing:** `.m-none`, `.mt-none`, `.mt-xs`, `.mt-sm`, `.mt-md`, `.mt-lg`, `.mt-xl`, `.mb-none`, `.mb-xs`, `.mb-sm`, `.mb-md`, `.mb-lg`, `.mb-xl`, `.mr-xs`, `.mr-sm`, `.p-none`, `.p-xs`, `.p-sm`, `.p-md`, `.p-lg`, `.pt-xs`, `.pt-sm`, `.pt-md`, `.pb-xs`, `.pb-sm`, `.py-lg`.
* **Layout, Flex & Gap:** `.flex-between`, `.flex-row`, `.flex-inline`, `.flex-wrap-items`, `.flex-center`, `.flex-end`, `.inline-cluster`, `.items-center`, `.items-start`, `.items-end`, `.gap-xs`, `.gap-sm`, `.gap-md`, `.gap-lg`.
* **Sichtbarkeit & Display:** `.is-hidden` (einheitlich für HTML & JS statt `d-none`), `.is-block`, `.is-inline`.
* **Typografie & Formularhinweise:** `.text-xs`, `.text-sm`, `.text-base`, `.text-bold`, `.text-muted`, `.text-mono`, `.text-center`, `.text-right`, `.text-pre-wrap`, `.text-danger`, `.text-success`, `.text-warning`, `.text-primary`, `.text-info`, `.bg-subtle`, `.form-hint`.
* **Komponenten & Modifikatoren (ServiceAnker-Design-System):** `.card`, `.card-header`, `.card-body`, `.btn`, `.btn-primary`, `.btn-secondary`, `.btn-danger`, `.btn-outline`, `.btn-ghost`, `.btn-link`, `.btn-sm`, `.badge`, `.badge-*`, `.alert`, `.alert-*`, `.form-group`, `.form-control`, `.form-control-sm`, `.table-responsive`, `.table-sm`, `.page-toolbar`, `.filter-card`, `.action-group`, `.grid-*`.

### 4.4 Standard-Rasterklassen
* `.grid-stats`: Dynamisches Kachel-Raster für Kennzahlen:
  `display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 1.25rem;`
* `.grid-two-col`: Zweispaltige Formulare und Gegenüberstellungen:
  `display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 1.25rem;`
* `.grid-action-tiles`: Mehrspaltiges Kachel-Raster über die volle verfügbare Breite (`width: 100%`) für Wegweiser auf Portalseiten.
* `.grid-admin-users`: Haupttabelle mit kompaktem Detail-/Aktions-Seitenpanel:
  `display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 1.5rem;`
* Alle direkten Grid-Kinder sowie `.card`-Container erhalten `min-width: 0; max-width: 100%;`, damit breite Tabellen in `.table-responsive` innerhalb ihrer Spalte horizontal scrollen, anstatt das Grid über den Bildschirmrand hinaus auszudehnen.

### 4.5 Breakpoints & Responsivität
* **`<= 1200px`:** Mehrspaltige Admin- und Detail-Layouts (`.grid-admin-users`, `.grid-ticket-detail`) brechen in eine einspaltige Ansicht (`minmax(0, 1fr)`) um.
* **`<= 768px`:** Sidebar wird eingeklappt (Off-Canvas-Menü mit Hamburger-Button), Tabellen erhalten horizontales Scrolling (`overflow-x: auto`), Formulare laufen einspaltig.

### 4.6 Einheitliche Seiten-Architektur & Seiten-Aktionsleiste (`.page-toolbar`, `F-069`)
Jede Arbeitsansicht (Listen-, Detail-, Formular- und Administrationsansicht) folgt einer **verbindlichen vertikalen Reihenfolge**, sodass Aktions-Buttons und Filter auf jeder Seite an exakt demselben visuellen Ankerpunkt liegen:

1. **Seiten-Aktionsleiste (`.page-toolbar`):** Steht **immer ganz oben** direkt über allen Karten.
   * **Listen-Ansichten:** Links optional ein kompaktes Suchfeld (`.ticket-toolbar-search`), Schnellansichts-Tabs oder kompakter Zähler-Badge (`.badge-neutral`); rechts `.action-group` mit Sekundäraktionen und genau einem `.btn-primary` ganz außen rechts.
   * **Detail- & Formular-Ansichten:** Links der `← Zurück`-Button (`.btn-outline.btn-sm`); rechts `.action-group` mit kontextuellen Aktionen (destruktive Aktionen links in der Gruppe, Hauptaktion `.btn-primary` ganz außen rechts).
2. **Optionale KPI-/Kennzahlen-Leiste:** `.stat-bar` oder `.grid-stats` direkt unterhalb der `.page-toolbar`.
3. **Optionale Such- & Filterleiste (`.card.filter-card`):** Immer offen sichtbar direkt oberhalb der Tabelle/Liste.
4. **Hauptinhalt:** Tabellen-Karte (`.card`), Detail-Grid oder Formular-Karte.

```html
<!-- Standard-Kopf einer Listen-Ansicht -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral">42 Einträge</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/modul/export" class="btn btn-outline btn-sm">Exportieren</a>
        <a href="/modul/create" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> Neuer Eintrag</a>
    </div>
</div>
```

Modul-spezifische Duplikat-Klassen für Seitenköpfe (`proc-toolbar`, `irm-page-toolbar`, `adm-cr-header`, `adm-macro-header`, `adm-int-toolbar`, `adm-scim-toolbar`, `adm-mail-page-header`, `adm-mail-hub-header`, `content-header`) sind untersagt und werden automatisiert durch `bin/verify_docs.php` blockiert.

---

## 5. Komponenten-Standards

### 5.1 Karten (`.card`)
Karten strukturieren die Arbeitsfläche in logische Einheiten.
* **Aufbau:**
  ```html
  <div class="card">
      <div class="card-header flex-between">
          <h2>Überschrift</h2>
          <!-- Optionale Aktions-Buttons -->
      </div>
      <div class="card-body">
          <!-- Inhalt -->
      </div>
  </div>
  ```
* **Regel:** Kein Fließtext-Absatz `<p class="text-muted">` unter `<h2>` in Kartenheadern, es sei denn, eine Erklärung ist unverzichtbar.

### 5.2 Formulare & Eingabeelemente
* **Vertikales Standardlayout:**
  ```html
  <div class="form-group">
      <label for="title">Betreff *</label>
      <input type="text" id="title" name="title" class="form-control" required placeholder="z. B. VPN-Verbindung bricht ab">
  </div>
  ```
* **Kennzeichnung von Pflichtfeldern:** Immer ein einheitlich **rotes Asterisk `*`** im `<label>` (`<span class="text-danger">*</span>` bzw. automatische Hervorhebung von `*` in Labels).
* **Hilfetexte (`<small class="text-muted">`):**
  * Verboten, wenn sie nur das Offensichtliche wiederholen (z. B. „Gib deinen Namen ein“).
  * Erlaubt nur bei echten technischen Einschränkungen: `max. 10 MB`, `Format: YYYY-MM-DD`.
* **Fokus-Zustand:** Alle interaktiven Felder müssen beim Fokussieren einen deutlichen blauen Rahmen mit feinem Schatten erhalten (`outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.15)`).

#### 5.2.1 Suchbare Auswahllisten & Dropdowns (`.searchable-select`)
Um das Auswählen bei umfangreichen Datenbeständen (z. B. Inventar/Geräte, Benutzer/Zuweisung, Vorlagen, Services) zu vereinfachen, setzt ServiceAnker auf eine schlanke, **vollständig abhängigkeitsfreie Vanilla-JS-Komponente** (`public/assets/js/modules/searchable_select.js`).

* **Einheitliches Grunddesign (Native & Suchbare Selects):**
  * Sowohl native Browser-Auswahllisten (`select.form-control`) als auch suchbare Listen (`.searchable-select-control`) teilen dasselbe Grunddesign: identische Mindesthöhe (42px bzw. 32px bei `-sm`), identische Zeilenhöhe (`1.5`), dieselbe Typografie (`0.92rem`), Rahmen, Innenabstände und dasselbe 16px-Chevron-Icon auf exakt gleicher Position (`0.75rem` vom rechten Rand).
  * Filterleisten und Formulare wirken dadurch pixelgenau harmonisch, unabhängig davon, ob ein Feld nativ oder suchbar ist.
* **Karten-Überlauf & Herausklappen:**
  * Eingeklappte Karten (`details.card-collapsible`) nutzen `overflow: hidden`, öffnen sich im aufgeklappten Zustand (`[open]`) jedoch mit `overflow: visible` und einem übergeordneten Z-Index.
  * Dadurch klappen Auswahllisten mit Suche genau wie native Browser-Selects barrierefrei aus der Filterkarte heraus und überlagern nachfolgende Tabellen und Inhalte sauber, ohne abgeschnitten zu werden.
* **Progressive Enhancement:**
  * In PHP-Views werden standardmäßige, semantische `<select>`-Elemente gerendert.
  * Das JavaScript-Modul synchronisiert Auswahlen in beide Richtungen mit dem nativen Element. Formular-Submissions, HTML5-Validierung (`required`) und bestehende Event-Handler (`change`, `onTemplateSelect`) funktionieren ohne Sonderlogik im Backend.
* **Aktivierungsregeln & Schwellenwert:**
  * **Automatisch:** Jedes `<select>` mit **$\ge 7$ Optionen** oder gesetztem `multiple`-Attribut wird beim Laden der Seite automatisch in eine suchbare Auswahlliste transformiert.
  * **Kleine Listen bleiben nativ:** Kompakte Listen mit weniger als 7 Optionen (z. B. *Priorität: Niedrig / Mittel / Hoch* oder *Status*) bleiben als Standard-Dropdown erhalten, um die Oberfläche ruhig und frei von unnötigen Suchfeldern zu halten.
  * **Gezielt erzwingen:** Über `data-searchable="true"` oder die Klasse `.searchable` kann die Suche auch für kurze Listen aktiviert werden.
  * **Gezielt deaktivieren:** Über `data-no-search="true"` oder die Klasse `.no-search` bleibt das native Browser-Dropdown immer erhalten.
* **HTML-Attribute zur Anpassung:**
  ```html
  <!-- Standard-Dropdown (wird ab 7 Optionen automatisch suchbar) -->
  <select id="user_id" name="user_id" class="form-control" data-placeholder="– Bearbeiter wählen –">
      <option value="">– Bearbeiter wählen –</option>
      ...
  </select>

  <!-- Suche explizit erzwingen -->
  <select id="template_id" name="template_id" class="form-control" data-searchable="true" data-search-placeholder="Vorlage filtern...">
      ...
  </select>

  <!-- Natives Browser-Dropdown erzwingen (keine Suche) -->
  <select id="simple_status" name="status" class="form-control" data-no-search="true">
      ...
  </select>
  ```
* **Bedienung & Barrierefreiheit (a11y):**
  * **Infix-Live-Filterung:** Findet Textteile unabhängig von Groß-/Kleinschreibung (z. B. findet „laser“ auch „HP LaserJet Raum 204“).
  * **Tastatursteuerung:** `Pfeil Hoch` / `Pfeil Runter` zur Navigation, `Enter` zur Auswahl, `Escape` zum Schließen, `Tab` zum Verlassen.
  * **Multi-Select:** Bei `<select multiple>` werden ausgewählte Optionen als Tag-Badges mit Entfern-Button (`×`) dargestellt.
  * **Dropup-Erkennung:** Reicht der Platz nach unten nicht aus (< 280px zum Viewport-Ende), klappt das Dropdown automatisch nach oben auf.
  * **Dynamische Inhalte:** Bei asynchron nachgeladenen Formularen oder Dialogen kann die Initialisierung gezielt aufgerufen werden:
    ```javascript
    window.ServiceAnker.initSearchableSelect(modalElement);
    ```

### 5.3 Buttons, Such-/Filterleisten & Formular-Footer (`F-069`)
* **Hierarchie:**
  * `.btn-primary`: Hauptaktion der Seite (z. B. „Speichern“, „Störung melden“). Maximal **ein** Primärbutton pro Formular oder Arbeitsbereich, stets **ganz außen rechts** in seiner Aktionsgruppe.
  * `.btn-secondary`: Filter-Bestätigung („Filtern“) sowie sekundäre Arbeitsaktionen.
  * `.btn-danger`: Unumkehrbare Aktionen (z. B. „Löschen“, „Sperren“).
  * `.btn-outline`: Dezente Sekundär-, Navigations- („← Zurück“, „Abbrechen“, „Zurücksetzen“) oder Tabellenaktionen mit Rahmen; bei destruktiven Nebenaktionen kombinierbar als `.btn-outline.text-danger`.
* **Größen- & Text-Varianten:**
  * `.btn-sm` / `.btn-xs`: Kompakte Buttons für Seiten-Toolbars, Filterleisten, Tabellenzeilen und Inline-Aktionen.
  * `.btn-ghost` / `.btn-link`: Rahmenlose Icon- bzw. Inline-Text-Buttons (keine Bootstrap-Farbklassen wie `.btn-success`, `.btn-warning` oder `.btn-info`).
* **Beschriftung:** Kurz, prägnant, Verb + Objekt (1–3 Wörter). Keine Füllwörter.
* **Ladezustand:** Bei Klick auf asynchrone Aktionen (z. B. Verbindungstest) wird der Button sofort `disabled = true` geschaltet und erhält einen Ladehinweis („Verbindung wird geprüft...“).

#### 5.3.1 Einheitliche Such- & Filterleiste (`.card.filter-card` & `.filter-bar`)
Such- und Filterleisten folgen in allen Listen- und Admin-Views exakt demselben Aufbau:
* **Container:** Immer offen sichtbare, kompakte Karte `<div class="card filter-card mb-lg">` **ohne** eigenen `<h2>Filter & Suche</h2>`-Header und **nicht** als einklappbares `<details>`.
* **Feldreihenfolge:** Suchfeld immer **links** (`.filter-field-search`, flexibel breit), danach die Dropdown-Filter (`.filter-field`), ganz **rechts** `.filter-actions`.
* **Kompakte Maße & Labels:** Durchgängig `.form-control-sm` (32px) und `.btn-sm` mit kurzen `<label>`-Elementen direkt über jedem Feld.
* **Interaktion:** Alle Filter-Dropdowns nutzen einheitlich `data-submit-on-change="true"` (sofortige Filterung bei Auswahl; das veraltete `data-auto-submit` ist untersagt). Rechts stehen `Filtern` (`.btn-secondary.btn-sm`) sowie – **ausschließlich bei mindestens einem aktiven Filter** – `Zurücksetzen` (`.btn-outline.btn-sm`).

```html
<div class="card filter-card mb-lg">
    <form method="get" action="/modul" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter-q">Suche</label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Suchen…" value="<?= e($q) ?>">
        </div>
        <div class="form-group filter-field">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">Alle Status</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/modul" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>
```

#### 5.3.2 Einheitlicher Formular-Footer (`.form-actions`)
* Formular- und Modal-Abschlussaktionen liegen immer **rechtsbündig** in `.form-actions` (`justify-content: flex-end`): zuerst `Abbrechen` (`.btn-outline`), ganz außen rechts die Hauptaktion `Speichern` / `Anlegen` (`.btn-primary`).

### 5.4 Tabellen (`.table`)
* Tabellenzeilen nutzen `.table-hover` für optische Führung.
* Spaltenüberschriften (`<th>`) sind dezent, kompakt und in Großbuchstaben oder klarem Text formatiert.
* Ausrichtung:
  * Text und Namen: **linksbündig**.
  * IDs, Asset-Tags, Datumsangaben: **linksbündig** in Schriftart Monospace.
  * Beträge und Kennzahlen: **rechtsbündig**.
  * Status-Badges: **zentriert**.
  * Tabellenzeilen-Aktionen (Spalte „Aktionen“): **rechtsbündig** (`<th class="text-right">` / `<td class="table-actions">`) mit kompakten `.btn-sm` / `.btn-outline`; destruktive Aktionen (`.text-danger`) stehen stets ganz rechts in der Zeile.
* **Leere Zustände:** Ist eine Liste leer, wird kein leeres Tabellengerüst angezeigt, sondern eine saubere Hinweiszelle:
  ```html
  <tr>
      <td colspan="5" class="text-center text-muted" style="padding: 2rem;">Keine Tickets vorhanden.</td>
  </tr>
  ```
* **Spaltenkopf-Filter & individualisierbare Spalten für datenintensive Tabellen (`/tickets`, `F-076`):**
  * Für datenintensive Arbeitslisten (wie `/tickets`) dürfen Auswahllisten-Filter als kompakte 1-Klick-Popovers (`.th-filter-btn` + `.ticket-popover.th-filter-popover`) direkt in die Spaltenköpfe integriert werden, sodass die separate `.filter-card` entfällt und das einheitliche Suchfeld links oben in `.page-toolbar-left` sitzt.
  * Aktive Filter werden in diesem Muster direkt unter dem Tabellen-`.card-header` als einzeln abwählbare Filter-Chips (`.ticket-active-filters` / `.ticket-filter-chip`) inkl. **„Alle zurücksetzen“** angezeigt – so bleiben aktive Filter auch bei ausgeblendeten Spalten jederzeit transparent.
  * Benutzerkonfigurierbare Spalten (`.ticket-columns-picker` mit Ein-/Ausblenden, Drag & Drop sowie barrierefreien Hoch-/Runter-Buttons und „Standard“-Reset) werden serverseitig pro Benutzerkonto in `users.ui_preferences` gespeichert und flackerfrei (Zero-FOUC) gerendert. Schwebende Popovers nutzen viewport-geklemmtes `position: fixed`, um Overflow-Clipping innerhalb von `.table-responsive` zuverlässig zu vermeiden.
* **Einheitlicher 2-Stufen-Tabellenstandard: Paginierung, Viewport-Rahmen, schlanke Fußleiste & Vollbildmodus (`.table-pagination-bar`, `.table-footer-bar`, `.table-viewport-card`, `.is-table-fullscreen`, `F-101`, `F-102`, `F-121`, `F-129`):**
  * Jede Datentabelle in ServiceAnker folgt verbindlich einem **2-Stufen-Standard** (automatisiert geprüft über `bin/verify_docs.php` und `DocumentationIntegrityTest`), sodass sämtliche Datentabellen einen einheitlichen Abschlussbalken (`.table-pagination-bar`) und den identischen Tabellen-Vollbildmodus bieten:
    * **Stufe 1 – Vollständige Paginierung + Vollbild (`views/partials/pagination.php`):** Alle wachsenden operativen Listen, Warteschlangen, Audit-/Reporting-/Health-Ansichten sowie durchsuchbaren Admin-Listen nutzen serverseitige Paginierung über `App\DTOs\PaginationDto` (echtes SQL `COUNT(*)`/`LIMIT`/`OFFSET` für unbegrenzt wachsende Daten/Queues wie Tickets, Changes, `/orders` Changes & Bereitstellungs-Warteschlange, `/admin/webhooks` Zustellungs-Warteschlange; `PaginationDto::paginateArray()` für mittelgroße Admin-Stammdaten und aggregierte Berichte). Die Leiste zeigt links die lokalisierte Bereichsanzeige (*„Zeige 1–25 von 184“* via `format_number()`) und rechts den Seitengrößen-Umschalter (`Auto | 25 / 50 / 100` in Einzel-Tabellen-Views, `Auto | 50 / 100 / 250 / 500` in Audit-/Revisor-Protokollen, bzw. `10 / 25 / 50` in Mehr-Tabellen-Berichten), bei Datentabellen den Vollbild-Button (`svg_icon('maximize-2')`/`svg_icon('minimize-2')`) sowie bei mehr als einer Seite die barrierefreie Seitennavigation (`aria-current="page"`, Seitenzahlen mit Ellipsis auf Desktop, kompakte `Seite X von Y`-Anzeige mobil, `svg_icon('chevron-left')`/`svg_icon('chevron-right')`). Multi-Tab-Ansichten binden `page`/`per_page` an den aktiven Tab (`?tab=...`) bzw. nutzen getrennte `*_page`/`*_per_page`-Parameter mit `#anker`, sobald mehrere paginierte Tabellen im selben Tab erscheinen.
    * **Stufe 2 – Schlanke Fußleiste + Vollbild ohne Paginierung (`views/partials/table_footer.php`):** Feste/kleine Stammdaten- und Konfigurationstabellen, clientseitig per JS gefilterte oder manuell sortierbare (`sort_order`) Tabellen, kompakte Detail-Subtabellen (z. B. in Ticket-, Change-, Problem-, CI-, Vertrags-, Lizenz-, Schwachstellen-, PIR- und Positions-Detailansichten), sekundäre Tabellen in teilpaginierten Ansichten sowie `/status` und `/profile/deputies` binden das zentrale Partial `views/partials/table_footer.php` ein. Es nutzt exakt die `.table-pagination-bar`-Optik (`.table-pagination-bar.table-footer-bar`, sichtbar ab 1 Eintrag bzw. optional stets über `$tableFooterAlwaysShow = true`), zeigt links die kompakte Eintragsanzahl (*„1 Eintrag“* / *„{count} Einträge“*, bei clientseitiger Filterung mit `$tableFooterLiveCount = true` dynamisch *„{visible} von {total} Einträgen“* via `MutationObserver` / Event `serviceanker:table-filtered`) und rechts den identischen Vollbild-Button – ohne Seitengrößen-Auswahl, ohne Seitennavigation und im normalen Seitenfluss ohne Desktop-Viewport-Lock. Detail-Tabellen innerhalb von `<details class="card card-collapsible">` kapseln `.table-responsive` und `table_footer.php` in einem `.table-fs-subpanel`-Container (`data-table-fullscreen-card="true" data-fs-key="..." data-fs-title="..."`).
  * **Viewport-Tabellenrahmen & `Auto` als Standard (`F-102`, `F-129`):** Eigenständige Einzel-Tabellen-Views der Stufe 1 (inkl. einspaltiger Admin-Listen wie Kategorien, Makros, Textbausteine, Ticket-Vorlagen, Mail-Konten, CMDB-API-Keys, Externe CMDB, CMDB-Vorlagen, Beschaffungs-Blueprints sowie Daten-Vorlagen, Provisioning-Konnektoren, Blueprint-Reporting und `/orders?tab=queue`) sowie bedingte Gruppe-B-Views ohne aktive Zusatzsektion nutzen die View-Helper `table_viewport_class($pagination)` und `table_viewport_attrs($pagination)` auf der Tabellen-Card. Ab Desktop-Viewport (`min-width: 993px` und `min-height: 700px`) füllt `.table-viewport-card` exakt den verbleibenden Platz bis zum Footer mit sticky `<thead>` und permanent sichtbarer `.table-pagination-bar`; das ES6-Modul `public/assets/js/modules/table_viewport.js` passt die Zeilenanzahl im Standardmodus `Auto` dynamisch an die gemessene Netto-Höhe an (Cookie `sa_vp_rows`, `ResizeObserver`, Median-Zeilenhöhe, automatischer `.is-viewport-fallback` bei zu geringer Restfläche sowie normaler Fluss unter `@media print`). Interaktive Tabellen-Module nutzen Event-Delegation oder das Event `serviceanker:table-updated`.
  * **Tabellen-Vollbildmodus / Fokusmodus (`F-121`, `F-129`):** Alle Datentabellen der Stufen 1 und 2 (reine Karten-Grids wie `/kb` deaktivieren den Button über `PaginationDto::$fullscreenEnabled = false`) lassen sich auf allen Bildschirmgrößen direkt aus `.table-pagination-bar` in ein leicht eingerücktes CSS-Vollbild-Overlay (`.is-table-fullscreen`, `inset: 12px` Desktop / `6px` mobil, abgedunkelter Backdrop `.table-fullscreen-backdrop` ohne Klick-Schließen, `z-index: 790/800` strikt unterhalb von Modals, Spalten-Filter-Popovers, Spotlight und Toasts) erweitern. Das Overlay zeigt eine kompakte Vollbild-Kopfzeile (`.table-fullscreen-header` mit Titel, Live-Treffer-Badge, eingeklappt startendem Filter-Drawer `.table-fullscreen-filter-drawer` mit Aktiv-Zähler `Filter (N)` – sowohl für Server-Filterformulare als auch clientseitige Filterleisten – und „Vollbild beenden“ + `Esc`), hält `<thead>` sticky und `.table-pagination-bar` am unteren Rand, berechnet `Auto` im Vollbild neu ohne das Normalmodus-Cookie `sa_vp_rows` zu überschreiben, blättert bei Stufe-1-Tabellen flackerfrei via Same-Origin-`fetch()` + `DOMParser` (`history.pushState`/`popstate`), respektiert geöffnete Modals/Popovers bei `Esc` und persistiert den Modus Tab-lokal in `sessionStorage` (`serviceanker:table_fullscreen`). Nicht-Viewport-Tabellen markieren ihren Container mit `data-table-fullscreen-card="true" data-fs-key="..."` (und bei nicht-benachbarten Filtern `data-fs-filter-target="..."`; Nicht-Tabellen-Blöcke innerhalb einer Vollbild-Card tragen `data-fs-non-table="true"`).
  * **Verbindliche Ausnahmenliste (CI-Allowlist, 9 Nicht-Listen-/Spezial-Views):** Ausschließlich folgende 9 Ansichten ohne klassische Datentabellen-Semantik sind bewusst vom 2-Stufen-Standard ausgenommen: `views/changes/calendar.php` (Kalenderraster), `views/admin/transitions/index.php` (Status-Übergangsmatrix), `views/procurement/_test_matrix.php` (interaktive Testmatrix), `views/data/template_form.php` (Feldzuordnungs-Formular), `views/data/import_wizard.php` (Import-Vorschau im Assistenten), `views/admin/procurement_blueprints/form.php` (Platzhalter-Hilfetabelle), `views/profile/index.php` (kompakte Profil-Mini-Tabelle), `views/admin/user_edit.php` (kompakte Benutzer-Mini-Tabelle) und `views/dashboard/index.php` (kompaktes Dashboard-Teaser-Widget). Jede andere bestehende oder neue View mit `<table>` **muss** Stufe 1 (`pagination.php`) oder Stufe 2 (`table_footer.php`) anwenden.
  * Alle Filter- und Suchparameter bleiben beim Blättern erhalten; Filter-Formulare nutzen `$pagination->shouldPersistPerPageInForm()`, damit eine manuelle Wahl (`25 / 50 / 100`) erhalten bleibt und `Auto` beim Filtern im `Auto`-Modus verbleibt. Modul-spezifische Paginierungs-Klassen (`.adm-mail-pagination`, `.adm-csat-pagination`), Inline-Styles oder HTML-Pfeil-Entitäten (`&laquo;`, `&larr;`) sind unzulässig.

### 5.5 Status-Badges (`.badge`)
* Badges sind abgerundete Pills mit festen semantischen Modifikatorklassen (nackte `class="badge"` sowie Bootstrap-Klassen wie `.badge-secondary` sind untersagt):
  * `.badge-status-new` / `.badge-primary` / `.badge-info`: Status Neu, Primär- bzw. Informationshinweis (Blau)
  * `.badge-status-progress`: In Bearbeitung (Blau)
  * `.badge-warning`: Wartend, Frist pausiert, Vorwarnung (Gelb/Bernstein)
  * `.badge-danger`: Kritisch, Eskaliert, Frist überschritten (Rot)
  * `.badge-success`: Aktiv, Gelöst, Geschlossen, Im Zeitplan (Grün)
  * `.badge-neutral`: Deaktiviert, Archiviert, Sekundärzähler (Grau)
  * `.badge-revisor`: Prüf- und Revisionskennzeichnung
  * `.badge-priority-p1` bis `.badge-priority-p4`: Semantische Prioritäts-Badges für P1 (Kritisch) bis P4 (Niedrig)

### 5.6 Benachrichtigungen, Kontext-Alerts & Systemstatus-Banner (`.alert`, `.broadcast-banner`, `F-111`)
* **Klare Trennung zwischen Aktions-Feedback (Toasts) und Kontext-Bannern (`.alert`):**
  * **Transiente Aktions-Rückmeldungen (Erfolg, Information, Warnung, Fehler nach Benutzeraktionen)** werden **ausschließlich** über das zentrale Toast-Benachrichtigungssystem unten rechts ausgespielt (§ 5.9.2): serverseitig stets via `Session::flash('success'|'info'|'warning'|'error', ...)` (automatisch übernommen über `views/partials/flash_messages.php`), clientseitig via `ServiceAnker.toast` / `toast()` aus `public/assets/js/modules/modal.js`.
  * **Kontextuelle Zustands-Banner (`.alert`)** bleiben ausschließlich dauerhaften oder zustandsgebundenen Hinweisen im Fachkontext vorbehalten – z. B. Wartungsmodus-Banner, Demo-Read-Only-Hinweis, Ticket-Kollisionserkennung, Change-Konflikt-Warnungen, Major-Incident-/4AP-Hinweise, einmalige Secret-/Token-Anzeigeboxen sowie lokale Inline-AJAX-Testboxen (z. B. LDAP-/Mail-/SSO-Verbindungstests).
  * Permanente Erklär-Alerts („Hier kannst du Tickets bearbeiten...“) sowie eigene Seitenkopf-Flash-Banner (`.flash-stack` außerhalb von `views/partials/flash_messages.php`) sind untersagt.
* **Systemstatus- & Broadcast-Banner (`.broadcast-banners-container`):**
  * **Nur bei aktiven Vorfällen anzeigen:** Banner für Systemstatus oder Großstörungen werden **ausschließlich dann gerendert, wenn akute Beeinträchtigungen, Störungen oder Wartungsfenster vorliegen**.
  * **Kein „Alles OK“-Füllbanner:** Läuft der Betrieb störungsfrei, wird der Systemstatus-Block auf der Startseite vollständig **ausgeblendet**, um den Melder nicht abzulenken und die kognitive Last minimal zu halten.
  * **Gestapelte Darstellung:** Mehrere Meldungen werden horizontal als weiche Pastell-Karten gestapelt (Hellblau für Informationen, Pastellgelb/Bernstein für Warnungen/Wartungen).
  * **Dismiss-Aktion (`×`):** Allgemeine Hinweise und Ankündigungen können vom Benutzer geschlossen werden.

### 5.7 Icons & Symbole (SVG-Pflicht statt Emojis oder Icon-CDNs)
* **Verbot von Emojis:** In der gesamten Benutzeroberfläche (Buttons, Navigation, Badges, Tabellen, Formulare) sind Emojis (wie 🔍, ✏️, 🗑️, ⏸️, 🔒, ⚓, 👥) strikt untersagt. Emojis rendern je nach Betriebssystem und Plattform unterschiedlich und wirken unprofessionell.
* **Keine Icon-Fonts / CDNs:** Aus Gründen des Datenschutzes (DSGVO, keine Drittanbieter-Requests) und der vollständigen Offline-Fähigkeit werden keine externen Icon-Bibliotheken (FontAwesome, Material Icons, Bootstrap Icons) geladen.
* **Native Inline-SVGs:** Alle visuellen Symbole werden ausschließlich als skalierbare Vektorgrafiken (**SVGs**) eingebunden:
  * In PHP-Views über den zentralen Helper `<?= svg_icon('name', ['class' => 'icon', ...]) ?>` (bzw. `\App\Core\IconHelper::render(...)`).
  * In CSS über die Standardklasse `.icon` (`width: 1em; height: 1em; fill: none; stroke: currentColor; stroke-width: 2;`).
  * Bei animierten Ladeindikatoren über `.icon-spin`.
* **HTML-Dropdowns (`<select>`):** Innerhalb von `<option>`-Tags dürfen keine SVGs gerendert werden, da Browser dort kein HTML darstellen. Dropdowns verwenden stattdessen klaren, präzisen Text (`$enum->label()`).
* **Ausnahme:** Interne Markdown-Dokumentationen (z. B. Konzeptpapiere, Spezifikationen, Roadmaps und Readmes unter `docs/`) sind von dieser Regelung ausgenommen.

### 5.8 Melder-Portal: Startseiten-Aufbau & Wegweiser-Kacheln (`.action-tile`)

Das Melder-Portal (Self-Service) fokussiert die schnellstmögliche Orientierung. Die primäre Startseite folgt einer verbindlichen, vertikalen Reihenfolge:

```
+---------------------------------------------------------------------------------+
| 1. Systemstatus-Banner (nur bei Störung / Wartung sichtbar, sonst ausgeblendet) |
+---------------------------------------------------------------------------------+
| 2. Suchschlitz: Ticket Deflection („Wie können wir dir helfen?“)                |
+---------------------------------------------------------------------------------+
| 3. Wegweiser-Bereich („Art des Problems“)                                       |
|    +-----------------------------+   +-----------------------------+            |
|    |      [SVG: Zahnräder]       |   |       [SVG: Fragezeichen]   |            |
|    |      Störung melden         |   |       Anfrage / Hilfe       |            |
|    +-----------------------------+   +-----------------------------+            |
+---------------------------------------------------------------------------------+
```

#### 5.8.1 Die 3 Schichten der Melder-Startseite
1. **Schicht 1 – Systemstatus (Reaktiv):**
   * Sichtbar nur, wenn offene Vorfälle oder geplante Wartungen existieren.
   * Schützt vor Duplikat-Tickets, bevor der Nutzer zu tippen beginnt.
2. **Schicht 2 – Zentraler Suchschlitz (Ticket Deflection):**
   * Prominentes Volltext-Suchfeld für natürliche Eingaben (z. B. *„Drucker druckt nicht“*, *„VPN einrichten“*).
   * Schlägt während der Eingabe direkt relevante Wissensdatenbank-Artikel und Standard-Servicekatalog-Einträge vor.
3. **Schicht 3 – Wegweiser-Kacheln („Art des Problems“):**
   * Zentrierte Überschrift (z. B. `h2` mit 1.5rem–1.8rem): *„Art des Problems“*.
   * Großzügiges, zweispaltiges Kachel-Raster (`.grid-action-tiles`).

#### 5.8.2 Gestaltung der Wegweiser-Kacheln (`.action-tile`)
* **Container:**
  * Weißer Hintergrund (`var(--bg-surface)`), Rand `1px solid var(--border-color)`, abgerundete Ecken (`var(--radius)` oder `12px`), dezenter Schatten (`var(--shadow-sm)`).
  * Großzügiger Innenabstand: `padding: 2.25rem 2rem;` mit zentrierter Text- und Icon-Ausrichtung (`text-align: center;`).
  * Semantisch als Link (`<a href="..." class="action-tile">`) umgesetzt, ohne Unterstreichung (`text-decoration: none;`).
* **Zentrales SVG-Icon:**
  * Maße: `3rem` (48px) bis `3.5rem` (56px) Breite und Höhe.
  * Farbe: Primärblau (`var(--primary)`).
  * **Linke Kachel (Störung):** `svg_icon('settings')` oder `svg_icon('tool')` – Titel z. B. *„Störung melden“*, Untertitel: *„Etwas funktioniert nicht oder ist ausgefallen“*.
  * **Rechte Kachel (Anfrage/Hilfe):** `svg_icon('help-circle')` – Titel z. B. *„Anfrage oder Frage“*, Untertitel: *„Berechtigungen, neue Hard-/Software oder Auskunft anfragen“*.
* **Interaktives Feedback (Hover):**
  * `transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;`
  * Beim Hovern sanftes Anheben (`transform: translateY(-3px);`), vertiefter Schatten (`box-shadow: 0 10px 20px -5px rgba(15, 23, 42, 0.1);`) und farblicher Rahmen-Akzent (`border-color: var(--primary);`).

### 5.9 Modale Dialoge, Bestätigungen & Toast-Benachrichtigungen (`.sa-modal-*`, `.sa-toast-*`)

Native Browser-Dialoge (`window.confirm()`, `window.alert()`, `window.prompt()`) sowie Inline-Script-Bestätigungen (`onsubmit="return confirm(...)"`) sind in der WebGUI **vollständig untersagt**. Stattdessen kommt das modulare Dialog- und Toast-System (`public/assets/js/modules/modal.js`) zum Einsatz:

#### 5.9.1 Modale Bestätigungs- & Eingabedialoge (`.sa-modal-*`)
* **Verwendungszweck:** Für unumkehrbare oder folgenreiche Benutzeraktionen (Löschen, Statuswechsel, War-Room-Start, Passwort-Reset) sowie gezielte Prompts (z. B. Stornierungsgrund im Mail-Monitor).
* **Gestaltung & Semantik:**
  * **Backdrop:** Dunkles Halbtransparent mit dezentem Weichzeichner (`rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px);`).
  * **Modal-Card:** Weißer Hintergrund (`var(--bg-surface)`), Rand (`var(--border-color)`), abgerundete Ecken (`var(--radius)`), Pop-In-Animation (`animation: saModalPop 0.15s cubic-bezier(...)`).
  * **Fokus-Sicherheit bei destruktiven Aktionen:** Bei Typ `danger` (z. B. Datensätze löschen) liegt der initiale Tastaturfokus immer auf dem Button **„Abbrechen“**, um ein versehentliches Auslösen per Enter-Taste zuverlässig zu verhindern.
  * **Barrierefreiheit (WCAG 2.1 AA):** `role="alertdialog"` / `role="dialog"`, `aria-modal="true"`, Fokus-Falle (Tab-Navigation bleibt im Modal gefangen), Schließen mit `Escape`, Bestätigung mit `Enter`.
* **Deklarative HTML-Syntax:**
  ```html
  <form method="post" action="/admin/roles/1/delete"
        data-confirm="Möchtest du diese Rolle wirklich löschen?"
        data-confirm-title="Rolle löschen"
        data-confirm-type="danger"
        data-confirm-btn="Löschen">
      <button type="submit" class="btn btn-outline text-danger">Löschen</button>
  </form>
  ```
* **Programmatische JavaScript-API:**
  ```javascript
  const ok = await ServiceAnker.confirm('Möchtest du den Vorgang starten?', {
      title: 'Aktion bestätigen',
      type: 'primary' // 'danger' | 'warning' | 'primary'
  });
  if (!ok) return;

  const reason = await ServiceAnker.prompt('Bitte gib einen Grund an:', 'Standardwert', {
      title: 'Begründung erforderlich'
  });
  ```

#### 5.9.2 Verbindliches einheitliches Toast-Benachrichtigungssystem (`.sa-toast-*`, `F-111`)
* **Verbindliche Pflicht (Single Notification Channel):** Sämtliche transienten Rückmeldungen nach Benutzeraktionen (Erfolg, Information, Warnung, Fehler) **müssen** in der gesamten Anwendung – sowohl im App-Layout (`views/layouts/app.php`) als auch auf Gast-/Anmeldeseiten (`views/layouts/guest.php`) – über das einheitliche Toast-System ausgespielt werden:
  * **Serverseitig (PHP-Controller):** Ausschließlich `Session::flash('success'|'info'|'warning'|'error', $message)`. Das zentrale Partial `views/partials/flash_messages.php` übergibt die Meldungen flackerfrei per deklarativem Marker (`data-flash-toast="true"`) an `initServerFlashToasts()` in `modal.js` und stellt zusätzlich einen barrierefreien `<noscript>`-Fallback bereit.
  * **Clientseitig (ES6-Module):** Ausschließlich `toast(...)` / `toast.success()` / `toast.info()` / `toast.warning()` / `toast.error()` aus `public/assets/js/modules/modal.js` bzw. `window.ServiceAnker.toast`.
  * **Ausdrücklich untersagt (CI-geprüft durch `bin/verify_docs.php`):** Eigene `.flash-stack`-Banner in Views außerhalb von `views/partials/flash_messages.php`, manuelles Konsumieren von Standard-Flashes via `Session::getFlash('success'|'error'|'danger'|'warning'|'info')`, `Session::setFlash(...)` sowie manuelles Erzeugen von `.sa-toast`- / `.sa-toast-container`-DOM-Knoten außerhalb von `modal.js`.
  * **Bewusste Ausnahmen:** Kontextuelle Zustands-Banner (§ 5.6), einmalige Secret-/Token-Anzeigeboxen (`new_api_key`, `new_scim_token`, `new_monitoring_token`, `new_scanner_api_key`), lokale Inline-AJAX-Testboxen sowie kritische Fehler-Modals (`F-066`, `Session::flashErrorModal()`).
* **Positionierung, Gestaltung & Responsive-Verhalten:**
  * **Desktop:** Schwebender Stack unten rechts (`bottom: 1.5rem; right: 1.5rem; max-width: 420px; z-index: 2000;`), sodass weder Topbar noch Primär-Buttons (`.page-toolbar-right`) verdeckt werden und Meldungen unabhängig von der Scroll-Tiefe immer im Sichtfeld liegen.
  * **Mobil (`<= 768px`):** Volle Breite am unteren Bildschirmrand (`left: 0.75rem; right: 0.75rem; bottom: 0.75rem;`).
  * **Card-Design:** Ruhige Oberfläche (`var(--bg-surface)`) mit `4px` semantischem linkem Farbbalken (`--success`, `--danger`, `--warning`, `--primary`) und SVG-Icon; Fehler-Toasts erhalten zusätzlich eine dezent getönte, im Hell- und Dark-Mode blickdichte Oberfläche (`var(--danger-subtle)` über `var(--bg-surface)`) und Rahmen (`var(--danger-border)`).
* **Differenzierte Verweildauer, Stack-Steuerung & Barrierefreiheit (WCAG 2.1 AA):**
  * **Standard-Timings (Server-Flashes & JS-Toasts einheitlich, sofern kein explizites `duration` übergeben wird):**
    * `success`: `4,5 s` (Auto-Dismiss mit dezentem Ablauf-Fortschrittsbalken)
    * `info`: `5 s` (Auto-Dismiss mit Fortschrittsbalken)
    * `warning`: `8 s` (Auto-Dismiss mit Fortschrittsbalken)
    * `error` / `danger`: **persistent** (`duration: 0`, bleibt bis zum manuellen Schließen stehen)
  * **Pause & Schonfrist:** Mouse-Hover und Tastaturfokus (`focusin`) pausieren Countdown und Fortschrittsbalken; beim Verlassen läuft die Restzeit weiter (mind. `1,5 s` Schonfrist).
  * **Stack-Regeln:** Neueste Meldung oben im Stack (`column-reverse`), maximal `5` gleichzeitig sichtbar (Verdrängung bevorzugt älteste Auto-Dismiss-Meldung), Duplikat-Schutz bei identischem Typ + Text (frischt bestehenden Toast mit kurzem Puls auf) und kompakter **„Alle schließen“**-Button (`modal.dismiss_all`) ab `3` offenen Toasts.
  * **ARIA & Tastatur:** Fehler-Toasts tragen `role="alert"` und `aria-live="assertive"`, alle übrigen `role="status"` und `aria-live="polite"`. `Escape` schließt Toasts bewusst **nicht** (kein versehentliches Wegdrücken beim Schließen von Popovern/Dropdowns); `@media (prefers-reduced-motion: reduce)` deaktiviert Animationen.
* **JavaScript-API:**
  ```javascript
  ServiceAnker.toast.success('Änderungen gespeichert.');
  ServiceAnker.toast.info('Synchronisation wurde eingereiht.');
  ServiceAnker.toast.warning('Mindestens eine Zeile muss erhalten bleiben.');
  ServiceAnker.toast.error('Netzwerkfehler: Vorgang fehlgeschlagen.'); // persistent bis Klick auf Schließen
  ServiceAnker.toast.dismissAll();
  ```

#### 5.9.3 Flächendeckende automatische Scroll-Wiederherstellung (`scroll_restoration.js` & `sidebar.js`, `F-111` / `F-130`)
* **Grundsatz (verbindlich für alle Ansichten & neuen Module):** Wo immer eine Ansicht, Seitenleiste oder Tabelle sinnvoll und technisch möglich einen eigenen Scrollbereich bereitstellt, **muss** eine automatische, sprungfreie (Zero-Jump) Scroll-Wiederherstellung eingesetzt werden, damit Arbeits- und Navigationspositionen bei Seitenwechseln, Aktionen, Reloads (`F5`) und Zurück-Navigation (`back_forward`) erhalten bleiben.
* **Seitenübergreifende Navigations-Sidebars (Zero-Jump, synchron vor `await initI18n()`):**
  * **Haupt-Sidebar (`.sidebar-nav`, `scroll_restoration.js` + `sidebar.js`):** `restoreSidebarStateEarly()` läuft in `app.js` synchron vor `await initI18n()`, stellt Desktop-Collapse-Status sowie `<details class="nav-group">`-Zustände **vor** `scrollTop` wieder her und trennt die Scroll-Position zwischen ausgeklappter Navigation (`expanded`) und Icon-Rail (`collapsed`) in `sessionStorage` (`serviceanker:sidebar-scroll:v1`). Ein Active-Link-Sichtbarkeitsschutz rückt `.nav-link.active` (bzw. das aktive Gruppen-Icon) nur dann ins Blickfeld, wenn bei einem Sprung von außerhalb (Schnellsuche, Quick-Link, Startseiten-Kachel, Deep-Link) der neue aktive Punkt außerhalb des sichtbaren Bereichs liegt; geschlossene mobile Drawer überschreiben den Stand nicht.
  * **Dokumentations-Explorer (`#doc-catalog-list`, `scroll_restoration.js` + `admin_settings.js`):** `restoreDocExplorerSidebarEarly()` läuft synchron innerhalb von `initScrollPreservation()` vor `await initI18n()` (und vor dem dynamischen Nachladen von `admin_settings.js`), stellt Collapse-Zustand, Kategorien und `scrollTop` pro Scope/Modus wieder her und verhindert, dass eine aktive Live-Suche (`#doc-filter-input`) oder das Einklappen der Sidebar die Scroll-Position überschreiben.
  * **Künftige Navigations-Sidebars (`[data-scroll-persist]`):** Neue seitenübergreifende Navigations-Container nutzen deklarativ `data-scroll-persist="<eindeutiger-schlüssel>"` (optional `data-scroll-active-selector=".active"`).
* **Seiteninterne Arbeitsbereiche, Fach-Seitenleisten & Tabellen (`scroll_restoration.js` + Fassade `scroll_preservation.js`):**
  * Erfasst automatisch `.app-scroll-area`, `window`, alle `.table-responsive`-Container sowie alle fachlichen Scroll-Bereiche (`.ticket-detail-sidebar`, `.doc-viewer-scroll`, `.proc-dossier-body`, `.bp-outline-body`, `.cmdb-snapshot-list`, `.import-preview-scroll`, `.adm-set-techdoc-viewer`, `.syslog-viewport` und generisch `[data-scroll-container="<schlüssel>"]`; Opt-out für einzelne Container via `data-scroll-ignore="true"`).
  * **Auslöser (Same-Page-Aktionen, TTL 15 s, Einmal-Verbrauch):** `POST`-Formulare, `[data-scroll-preserve="true"]`, bestätigte `data-confirm`-Aktionen, `[data-reload-page]`, alle programmatischen `window.location.reload()`-Aufrufe (`ServiceAnker.preserveScroll()` – **CI-geprüft über alle JS-Dateien in `bin/verify_docs.php`**), serverseitiges Modal-Schließen (`data-modal-close-url` in `forms.js`) sowie Links auf dieselbe normalisierte URL mit geänderten transienten Dialog-Parametern (`?edit=` / `?modal=`).
  * **Browser-Reload (`F5`) & Zurück/Vor (`back_forward` / `data-history-back`):** Ein kurzlebiger LRU-Verlaufsspeicher (`sessionStorage`, max. 25 URLs, TTL 30 Min.) stellt die Scroll-Position von `.app-scroll-area`, Tabellen und Fach-Seitenleisten trotz `Cache-Control: no-store` auch bei `reload` und `back_forward` automatisch wieder her; reguläre Link-Navigation (`navigate`) startet weiterhin am Seitenanfang.
  * **Dynamisch nachgerenderte Container (`ServiceAnker.reapplyPreservedScroll(el)`):** Asynchron nachgeladene Module, die nach dem initialen Rendern Höhen berechnen, Seitenleisten einblenden oder DOM-Listen aufbauen (z. B. `tickets.js`, `procurement.js`, `procurement_blueprint_designer.js`, `table_viewport.js`), rufen nach Abschluss ihres Initial-Layouts `window.ServiceAnker?.reapplyPreservedScroll?.(container)` auf; manuelles Scrollen des Nutzers wird dabei niemals überschrieben.
* **Vorrang & Opt-out:** Explizite `#Anker` haben für Inhaltsbereiche stets Vorrang (Navigations-Sidebars behalten ihre Position unabhängig vom Inhalts-Anker). Echte Seiten-, Tab- (`tab=`) oder Paginierungswechsel (`page=`), neue Tabs (`target="_blank"`) sowie das explizite Opt-out-Attribut `data-scroll-reset="true"` auf Formularen, Links oder Buttons setzen die Scroll-Position regulär zurück.

---

## 6. Sprache, Tonalität & Glossar in der GUI

Die Benutzeroberfläche spricht konsequent **klares, verständliches Deutsch** im **informellen „Du“** (du, dir, dich, dein/deine). Englische ITIL-Fachbegriffe sind durch verständliche Alltagsbegriffe ersetzt.

### Anrede & Tonalität:
* In der gesamten GUI, in allen Systemmeldungen, Dialogen, E-Mail-Benachrichtigungen und Handbüchern wird durchgängig das **informelle „Du“** verwendet (z. B. *„Dein Benutzerkonto“*, *„Bitte wähle...“*, *„Möchtest du fortfahren?“*, *„Gib deine E-Mail-Adresse ein“*).
* Höfliche, aber direkte und handlungsorientierte Sprache; Verzicht auf formelles „Sie / Ihr / Ihnen“.

### Verbindliches Glossar:
* `Incident` $\rightarrow$ **Störung**
* `Service Request` $\rightarrow$ **Anfrage**
* `Change / RFC` $\rightarrow$ **Änderung / Änderungsantrag**
* `Problem` $\rightarrow$ **Problem**
* `SLA` $\rightarrow$ **Frist** (z. B. „Fristenprofil“, „Frist überschritten“, „Frist pausiert“)
* `CMDB / CI / Asset` $\rightarrow$ **Inventar / Gerät**
* `Asset-Tag` $\rightarrow$ **Inventarnummer**
* `Knowledge Base` $\rightarrow$ **Wissensdatenbank**
* `Workaround` $\rightarrow$ **Übergangslösung**
* `Audit-Log / Audit-Trail` $\rightarrow$ **Änderungsprotokoll**
* `Revisor` $\rightarrow$ **Prüfer / Revision**
* `Service Desk Agent` $\rightarrow$ **Bearbeiter**
* `Requester` $\rightarrow$ **Melder**
* `Approver / CAB` $\rightarrow$ **Genehmiger**
* `Dashboard` $\rightarrow$ **Startseite**
* `Status Page` $\rightarrow$ **Systemstatus**

**Fach- & Admin-Ansichten:** In Bearbeiter- und Administrationsmasken steht stets der verständliche deutsche Begriff an erster Stelle; etablierte ITIL-/Fachkürzel dürfen zur Orientierung in Klammern ergänzt werden (z. B. *„Inventar (CMDB)“*, *„Inventarobjekt (CI)“*, *„Fristenprofil (SLA)“*, *„Änderungsbeirat (CAB)“*). Protokoll- und Software-Eigennamen (LDAP, OAuth, SCIM, IMAP, SMTP, REST API, Webhook, Ollama, Slack, Teams) bleiben unverändert als Bezeichner stehen, jedoch ohne erklärende Absätze.

### 6.1 Internationalisierung (i18n) & Lokalisierung (`F-074`)
* **Keine hartcodierten UI-Texte:** Alle sichtbaren Texte, Labels, Titel, Platzhalter, Tooltips, Flash- und API-Meldungen sowie E-Mail-/PDF-/KI-Texte müssen aus den modularen Sprachpaketen unter `lang/{locale}/*.php` bezogen werden:
  * In PHP-Views über `_e('domain.key', [...])` (inkl. automatischem HTML-Escaping) bzw. `e(__('...'))`.
  * In Controllern, Services und Enums über `__('domain.key', [...])` bzw. `App\Core\Translator::trans(...)`.
  * In ES6-JavaScript-Modulen über `import { t, getLocale } from './i18n.js';` mit Keys aus `lang/{locale}/js.php`.
* **Lokalisierte Datums-, Zeit- und Zahlenformate:** Anzeige-Zeitstempel und Kennzahlen nutzen `format_date()`, `format_datetime()`, `format_number()` und `format_currency()` (DE: `DD.MM.YYYY HH:mm` & `1.234,56`; EN: `YYYY-MM-DD HH:mm` & `1,234.56`). Technische HTML-Input-Werte (`type="date"`, `type="datetime-local"`, `type="number"`) und API-ISO-Felder bleiben sprachneutral.
* **100 % Parität & Tonalität:** Deutsch (`de`, informelles „Du“) und Englisch (`en`, internationales US-IT-Englisch im 24h-Format) sind gleichwertige First-Party-Sprachen (`strict => true`). Jede Änderung an Sprachschlüsseln muss synchron in `lang/de/` und `lang/en/` erfolgen (identische Keys, identische `{platzhalter}`, valide ICU-Pluralmuster, keine HTML-Entities) und wird durch **Prüfung #13** in `php bin/verify_docs.php` sowie `I18nIntegrityTest` verpflichtend geprüft.

---

## 7. Sicherheits- & Architekturregeln für Views

1. **Logikfreie View-Templates:**
   * In Views unter `views/` befinden sich keine SQL-Queries, keine Repository-Aufrufe und keine Geschäftslogik.
   * Views enthalten nur Kontrollstrukturen (`if`, `foreach`, `switch`) zur reinen Ausgabe.
2. **Konsequenter XSS-Schutz durch `e(...)` und `safe_href(...)`:**
   * Jede dynamische Textausgabe in HTML-Kontexten **muss** mit `<?= e($wert) ?>` maskiert werden.
   * Jede dynamische URL in `href="..."`-Attributen (z. B. Bridge-Links, externe CI-URLs, benutzerdefinierte Quick-Links) **muss** mit `<?= safe_href($url) ?>` (`App\Core\View::safeHref()`) abgesichert werden, um `javascript:`-, `data:`-, `vbscript:`- und protokollrelative `//`-Injektionen zu blockieren. `safe_href()` escaped das Ergebnis bereits HTML-sicher und darf **nicht** zusätzlich mit `e(...)` umschlossen werden.
   * Escaping-Hilfsfunktionen in ES6-Modulen (`public/assets/js/modules/`) müssen bei HTML- und Attribut-Interpolationen ausnahmslos alle fünf Zeichen (`&`, `<`, `>`, `"` und `'`) maskieren und numerische IDs vor DOM-Interpolation über `parseInt(..., 10)` absichern.
   * Clientseitige UI-Status-Cookies (z. B. in `theme.js`, `table_viewport.js`, `sidebar.js`) setzen bei HTTPS zwingend bedingt das `; Secure`-Attribut (`window.location.protocol === 'https:' ? '; Secure' : ''`) zusammen mit `SameSite=Lax`.
   * `echo $wert;` ohne Maskierung ist im gesamten Projekt verboten.
3. **Strikte Trennung von HTML, CSS und JavaScript (Automatisierte Verifikation):**
   * In PHP-Views unter `views/` gelten **Null `<script>`-Tags**, **Null `<style>`-Tags** und **Null Inline-Event-Handler** (`onclick=`, `onerror=`, `onload=`, `onchange=`, `onsubmit=`, `oninput=` etc.) – als verbindliche Basis für die strikte Content-Security-Policy (`script-src 'self'` ohne `'unsafe-inline'`). Neue Inline-`style="..."`-Attribute sind ebenfalls untersagt; bestehende Legacy-Attribute werden schrittweise in CSS-Klassen überführt.
   * Interaktivität wird ausschließlich über modulare ES6-Dateien unter `public/assets/js/modules/` gesteuert und über `data-*`-Attribute (u. a. `data-confirm`, `data-modal-open`, `data-modal-close`, `data-modal-auto-open`, `data-modal-close-url`, `data-dismiss-alert`, `data-print-page`, `data-reload-page`, `data-scroll-reset`, `data-scroll-preserve`, `data-scroll-container`, `data-scroll-persist`, `data-scroll-ignore`, `data-copy-text`, `data-copy-target`) mit dem DOM verknüpft; globale Basis-Module werden über `public/assets/js/app.js` initialisiert, fachspezifische Module bei Bedarf dynamisch per `import()` anhand von DOM-Markern nachgeladen. Jede Datei unter `public/assets/js/` muss eine fehlerfreie ES6-Syntaxprüfung (`node --check`) bestehen.
   * Die Einhaltung sämtlicher GUI-, View-, Toast-Benachrichtigungs-, Security- und i18n-Richtlinien wird durch **Prüfungen 11, 12 & 13** in `php bin/verify_docs.php` sowie `DocumentationIntegrityTest` und `I18nIntegrityTest` automatisiert durchgesetzt.
