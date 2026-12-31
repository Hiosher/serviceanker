# [F-131] Dynamischer NativeDiagramRenderer (Flowchart, State, Sequenz) & Projektportal-Integration (`serviceanker.org`)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Knowledge Management, Continual Improvement, Release & Deployment Management
* **Verwandte Features:** F-074, F-075, F-116

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ServiceAnker nutzt in seinen technischen Referenzen (`TECHNICAL_DOCUMENTATION.md`, `PERMISSIONS.md`, `ai_guidelines.md`), Handbüchern (`USER_MANUAL.md`, Rollen- und Modulhandbüchern DE & EN) sowie Feature-Spezifikationen (`docs/features/*.md`) zahlreiche Mermaid-Diagramme (`flowchart`/`graph`, `stateDiagram-v2`, `sequenceDiagram`).

Bisher bestanden zwei wesentliche Einschränkungen:
1. Auf der öffentlichen Projekt-Webseite (`https://serviceanker.org`, gebaut via MkDocs Material ohne externes `mermaid.js`-CDN) wurden Mermaid-Blöcke lediglich als roher Quellcode-Block dargestellt.
2. `App\Core\NativeDiagramRenderer` parste bisher ausschließlich `sequenceDiagram` dynamisch, während `renderArchitectureDiagram()` (`graph`/`flowchart`) und `renderStateDiagram()` (`stateDiagram`/`stateDiagram-v2`) fest verdrahtete deutsche Vorlagen (Schichtenarchitektur bzw. Ticket-Lebenszyklus) ausgaben. Dadurch wurden z. B. das RBAC-Diagramm in `PERMISSIONS.md`, die modularen Workflow-Zustandsdiagramme (Change, IRM, Problem, Major Incident, Anwendungsbeschaffung) sowie alle englischen Dokumentationsseiten inhaltlich falsch oder nur auf Deutsch gerendert.

Mit `F-131` wird `App\Core\NativeDiagramRenderer` zu einem vollwertigen, dynamischen, lokalisierten (DE/EN) und Dark-Mode-fähigen Zero-Dependency-SVG-Renderer ausgebaut und direkt in den zweisprachigen MkDocs-Staging-Prozess (`website/prepare_docs.py`) sowie die GitHub-Actions-Pipelines eingebunden.

### User Stories
* **Als Besucher von `serviceanker.org`** möchte ich Architektur-, RBAC-, Zustands- und Sequenzdiagramme auf allen deutschen und englischen Seiten direkt als scharfe, im Hell- und Dunkelmodus lesbare Vektorgrafiken sehen – ohne externe CDNs oder clientseitiges JavaScript.
* **Als Anwender oder Administrator im In-App-Dokumentations-Center** möchte ich, dass jedes Handbuch (`PERMISSIONS.md`, Change, IRM, Problem, Major Incident, Anwendungsbeschaffung, Ticketing, `docs/en/*`) exakt das im jeweiligen Markdown definierte Diagramm in der gewählten Sprache und im aktiven Farbschema rendert.
* **Als Entwickler / Maintainer** möchte ich Mermaid-Diagramme weiterhin einheitlich in Markdown pflegen (Single Source of Truth) und per automatisierter CI-Prüfung (`bin/verify_docs.php`, `website/prepare_docs.py --check`, Unit-Tests) sicherstellen, dass kein Website-Diagramm ungerendert bleibt.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen RBAC-Rollen oder Berechtigungen erforderlich – die Funktion wirkt transparent im bestehenden Dokumentations-Center (`MarkdownHelper`) sowie im öffentlichen statischen Dokumentations-Build (`website/prepare_docs.py`).

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Alle freigegebenen In-App-Handbücher inkl. dynamischer SVGs | – |
| **Teamlead** | Alle freigegebenen In-App-Handbücher inkl. dynamischer SVGs | – |
| **Agent** | Alle freigegebenen In-App-Handbücher inkl. dynamischer SVGs | – |
| **Approver** | Alle freigegebenen In-App-Handbücher inkl. dynamischer SVGs | – |
| **Requester** | Freigegebene Benutzer-Handbücher inkl. dynamischer SVGs | – |
| **Revisor** | Nur Lesezugriff auf freigegebene Dokumentation inkl. dynamischer SVGs | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Änderungen oder SQL-Migrationen erforderlich (rein zustandsloses server-/buildseitiges Rendering).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`):

* **Core-Renderer (`App\Core\NativeDiagramRenderer`):**
  * `render(string $code, ?string $locale = null): string` – Dispatcher mit automatischer Sprachauflösung (`Translator::getLocale()` mit Fallback `'de'`) und eindeutigen SVG-`<defs>`-IDs je Instanz.
  * `renderFlowchartDiagram(string $code, ?string $locale = null): string` (sowie rückwärtskompatibler Alias `renderArchitectureDiagram()`) – dynamischer Parser & Layout-Generator für `flowchart`/`graph` (`LR`, `RL`, `TD`/`TB`, `BT`), `subgraph`-Bänder, Knotenformen (`[...]`, `(...)`, `([...])`, `{...}`, `[(...)]`, `((...))`), Kantenstile (`-->`, `-.->`, `==>`, `---`, `<-->`), Kantenlabels (`|...|`, `-- ... -->`), mehrzeilige `<br/>`-Umbrüche und saubere Rückkopplungs-Routen.
  * `renderStateDiagram(string $code, ?string $locale = null): string` – dynamischer Parser & Layout-Generator für `stateDiagram` / `stateDiagram-v2` inkl. Start-/Endknoten (`[*]`), `state "Label" as id`, Hauptpfad-Erkennung, oberer/unterer Verzweigungen (z. B. Pause-/Rückfrage- und Ablehnungszweige), geschwungener Abkürzungs- & Rücksprungbögen, semantischer Farbklassifikation sowie kollisionsfreier Übergangs-Legende bei langen Beschreibungen.
  * `renderSequenceDiagram(string $code, ?string $locale = null): string` – verbesserter dynamischer Sequenz-Renderer mit UTF-8-sicherer Breitenberechnung (`mb_strlen`), mehrzeiligen Teilnehmerköpfen, verschachtelten `alt`/`else`/`opt`/`loop`/`end`-Blöcken, eindeutigen Marker-IDs und Theme-Variablen.
  * Semantische, Bootstrap-freie Container-Klassen (`.native-diagram-card`, `.native-diagram-header`, `.native-diagram-title`, `.native-diagram-badge`, `.native-diagram-canvas`, `.native-diagram-svg`, `.native-diagram-legend`) und CSS-Custom-Properties (`--nd-*`) mit Inline-Fallback-Werten für Light-, Dark- und Standalone-Darstellung.
* **Markdown-Anbindung (`App\Core\MarkdownHelper`):**
  * Übergibt die aktive Locale kontextkonsistent an `NativeDiagramRenderer::render()`.
* **CLI-Brücke (`bin/render_diagrams.php`):**
  * Durch `CliGuard::assertCli()` geschütztes Batch-CLI-Skript, das per JSON über `STDIN` alle Mermaid-Blöcke eines Builds in einem einzigen PHP-Prozess rendert und als kompaktes Inline-HTML/SVG-JSON auf `STDOUT` liefert (Größenlimit, striktes Error-Handling, Fail-Closed).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* Kein neuer Service und keine Datenbank-Transaktionen betroffen; reine Darstellungsschicht im Core (`App\Core\NativeDiagramRenderer`) sowie Build-Tooling (`bin/render_diagrams.php`, `website/prepare_docs.py`).
* **Build- & CI-Pipeline:**
  * `website/prepare_docs.py` extrahiert nach der Link- und Anker-Umschreibung alle ```` ```mermaid ````-Fences beider Sprachbäume (`de` & `en`), lässt sie gesammelt per `bin/render_diagrams.php` rendern und ersetzt sie durch kompakte HTML-/SVG-Blöcke (ohne innere Leerzeilen, kompatibel mit Python-Markdown & `md_in_html`).
  * `validate_staged_site()` verifiziert fail-closed, dass in keinem gestagten Dokument rohe ```` ```mermaid ````-Blöcke verbleiben und jede `.native-diagram-card` ein `<svg`-Element enthält.
  * `.github/workflows/pages.yml` und der Job `verify-mkdocs-site` in `.github/workflows/documentation-check.yml` richten PHP 8.4 per SHA-gepinnter Action (`shivammathur/setup-php`) ein; `pages.yml` triggert zusätzlich auf Änderungen an `NativeDiagramRenderer.php`, `IconHelper.php`, `bin/render_diagrams.php` und `lang/*/common.php`.

---

## 6. Controller, Views & Styling

* **App-Styling (`public/assets/css/components.css`):**
  * Mappt alle `--nd-*`-Tokens strikt über bestehende ServiceAnker-CSS-Variablen (`var(--bg-surface)`, `var(--primary-subtle)`, `var(--warning-subtle)` etc., ohne direkte `#hex`-Werte) – dadurch automatisch kompatibel mit Hell-, Dunkel- und Corporate-Design-Studio-Schemata (`F-116`).
* **Projektportal-Styling (`website/assets/extra.css`):**
  * Definiert `.native-diagram-*` sowie `--nd-*` für MkDocs Material Hell (`default`) und Dunkel (`[data-md-color-scheme="slate"]`).
* **Sprachpakete (`lang/de/common.php`, `lang/en/common.php`):**
  * Neue Schlüssel unter `common.documentation.diagram_*` mit 100 % DE/EN-Parität.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **XSS-Schutz beim SVG-Rendering:** Sämtliche aus Mermaid-Quellcode geparsten Knoten-, Subgraph-, Kanten-, Teilnehmer-, Zustands- und Nachrichten-Texte werden strikt via `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` escaped; es werden keine Benutzer-URIs, `<script>`-Tags, `<foreignObject>` oder Event-Handler in SVGs erzeugt.
- [x] **Zero-CDN & DSGVO:** Vollständig offline-fähiges, server-/buildseitiges Inline-SVG ohne externe Skripte, Fonts oder Drittanbieter-Requests auf `serviceanker.org` wie in der Web-App.
- [x] **CLI-SAPI-Guard & Ressourcenlimits:** `bin/render_diagrams.php` erzwingt `CliGuard::assertCli()` sowie ein striktes JSON-STDIN-Limit und Knoten-/Kanten-Obergrenzen gegen DoS durch überdimensionierte Diagramme.
- [x] **GitHub-Actions-Härtung:** `shivammathur/setup-php` wird in `.github/workflows/pages.yml` und `.github/workflows/documentation-check.yml` mit 40-stelligem Commit-SHA gepinnt (`permissions: {}` bleibt erhalten).

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten/neuen PHP-Dateien (`NativeDiagramRenderer.php`, `bin/render_diagrams.php`, Unit-Tests).
- [x] Alle 21 Mermaid-Diagramme auf `serviceanker.org` (11 DE + 10 EN, inkl. `TECHNICAL_DOCUMENTATION.md`, `PERMISSIONS.md`, `ai_guidelines.md`, `USER_MANUAL.md`, Rollen- & Modul-Handbücher) werden dynamisch, sprachkorrekt und ohne Fallback-Quellcodeblock gerendert.
- [x] Alle Mermaid-Diagramme unter `docs/features/*.md` lassen sich fehlerfrei und XSS-sicher als SVG rendern.
- [x] Keine Bootstrap-Utility-Klassen im generierten HTML von `NativeDiagramRenderer`; keine `#hex`-Farben in `public/assets/css/components.css`.
- [x] `bin/render_diagrams.php` verweigert ungültige Payloads fail-closed und nutzt `CliGuard::assertCli()`.
- [x] Dedizierte Unit-Test-Suite `tests/Unit/NativeDiagramRendererTest.php` sowie `php bin/verify_docs.php` (alle 15 Prüfungen) und `php bin/test.php` (0 Fehler) bestanden.
