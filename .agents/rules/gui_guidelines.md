# GUI-, Frontend- & View-Richtlinien (PFLICHT)

Jede Änderung oder Neuerstellung von PHP-Views (`views/`), CSS-Dateien (`public/assets/css/`) und JavaScript-Modulen (`public/assets/js/`) in ServiceAnker **muss** ausnahmslos die Vorgaben aus [`docs/gui_guidelines.md`](docs/gui_guidelines.md) einhalten:

1. **Strikte Trennung von HTML, CSS & JavaScript (§ 2, § 7.3):**
   - **Null `<script>`-Tags** und **Null `<style>`-Tags** in PHP-Views (Ausnahme: Modul-Loader `<script type="module" src="...">` in `views/layouts/` und dedizierte Print-/PDF-Export-Layouts) – Grundlage für die strikte CSP (`script-src 'self'` ohne `'unsafe-inline'`).
   - **Null Inline-Event-Handler** (`onclick=`, `onerror=`, `onload=`, `onchange=`, `onsubmit=`, `oninput=` etc.) und **keine neuen Inline-`style="..."`-Attribute** in Views (bestehende Inline-Styles werden sukzessive abgebaut).
   - Interaktionen werden über deklarative `data-*`-Attribute (`forms.js`, `modal.js`) oder dedizierte ES6-Module unter `public/assets/js/modules/` (bedarfsgesteuert geladen in `public/assets/js/app.js`) realisiert.

2. **Farbpalette & Design-Tokens (§ 2.1):**
   - **Null direkte `#hex`-Farbwerte** in PHP-Views, JavaScript-Modulen oder Komponenten-CSS außerhalb von `:root` in `public/assets/css/main.css`.
   - Ausschließlich definierte CSS Custom Properties verwenden (`var(--bg-body)`, `var(--bg-surface)`, `var(--bg-input)`, `var(--text-main)`, `var(--text-muted)`, `var(--border-color)`, `var(--border-input)`, `var(--primary)`, `var(--primary-hover)`, `var(--primary-light)`, `var(--success)`, `var(--success-light)`, `var(--warning)`, `var(--warning-light)`, `var(--danger)`, `var(--danger-light)`, `var(--revisor)`, `var(--revisor-light)`, `var(--radius)`, `var(--shadow-xs)`, `var(--shadow-sm)`).

3. **Kein Bootstrap / Nur native ServiceAnker-Komponenten (§ 1.3, § 5.3, § 5.5):**
   - **Null Bootstrap-Klassen** (`d-flex`, `row`, `col-*`, `mb-1`..`mb-5`, `mt-1`..`mt-5`, `p-1`..`p-5`, `gap-*`, `bg-light`, `bg-secondary`, `badge-secondary`, `form-label`, `form-text`, `form-check*`, `form-select`, `table-sm`, `table-bordered`, `w-100`, `text-end` etc.).
   - **Buttons:** Ausschließlich `.btn` kombiniert mit `.btn-primary`, `.btn-secondary`, `.btn-danger`, `.btn-outline`, `.btn-ghost` oder `.btn-link` (optional `.btn-sm`, `.btn-xs`). Pro Formular/Arbeitsbereich darf es **maximal einen `.btn-primary`** (primärer Call-to-Action) geben.
   - **Badges:** Niemals nacktes `class="badge"` und niemals `badge-secondary`, sondern `.badge` kombiniert mit `.badge-primary`, `.badge-info`, `.badge-neutral`, `.badge-revisor`, `.badge-success`, `.badge-warning`, `.badge-danger` oder `.badge-priority-p1`..`p4`.

4. **Icons, Typografie & Noise Reduction (§ 3.2, § 5.1, § 5.6, § 5.7, § 5.9):**
   - **Null Emojis** und **Null Unicode-Pfeile/Symbole** (`←`, `→`, `↑`, `↓`, `✓`, `✗`, `⚠`). Ausschließlich `svg_icon('...')` mit in `App\Core\IconHelper` registrierten Icon-Namen verwenden.
   - **Maximal ein `<h1>` pro Seite:** Views im `layouts/app`-Layout dürfen kein eigenes `<h1>` rendern (da `.topbar-title` bereits `<h1>` ausgibt); Abschnittsüberschriften nutzen `<h2>` / `<h3>`.
   - **Karten-Header & Info-Boxen:** Keine erklärenden `<p>`- oder `<small>`-Untertitel innerhalb von `.card-header` und keine dauerhaften erklärenden `.alert-info`-Banner.
   - **Null native Browser-Dialoge:** `alert()`, `confirm()` und `prompt()` sind verboten; stattdessen `data-confirm="..."` oder `ServiceAnker.confirm` / `ServiceAnker.prompt` / `ServiceAnker.toast` aus `modal.js` verwenden.

5. **Sprache, Tonalität & Glossar (§ 6) sowie View-Sicherheit (§ 7.1, § 7.2):**
   - Durchgängig informelle **„Du“-Ansprache** (`du`, `dir`, `dein/deine` – niemals formelles `Sie`, `Ihnen`, `Ihr/Ihre`).
   - Klare deutsche Leitbegriffe, im Fach- und Admin-Kontext mit etablierten ITIL-/Fachbegriffen in Klammern (z. B. `Störung (Incident)`, `Großstörung (Major Incident)`, `Frist (SLA)`, `Inventar (CMDB)`, `Inventarobjekt (CI)`, `Änderungsgremium (CAB)`, `Kundenzufriedenheit (CSAT)`).
   - **Logikfreie Views & XSS-Schutz:** Keine direkten `Service`- oder `Repository`-Aufrufe in Views; jede dynamische Ausgabe über `e($val)` bzw. `(int)` maskieren; alle dynamischen URLs in `href="..."` zwingend über `safe_href($url)` statt `e($url)` (und niemals doppelt `e(safe_href(...))`) absichern; HTML-Escaping-Helper in JS müssen `&`, `<`, `>`, `"` und `'` maskieren.
