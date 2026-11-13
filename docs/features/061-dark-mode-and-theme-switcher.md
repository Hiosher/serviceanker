# [F-061] Dark-Mode & Dreistufiger Darstellungs-Umschalter (System / Hell / Dunkel)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement, Workforce & Talent Management
* **Verwandte Features:** F-040 (Topbar-Ergonomie), F-041 (Modales Dialog- & Toast-System)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Schichtbetrieb des IT-Service-Desks, in abgedunkelten Arbeitsumgebungen (z. B. Rufbereitschaft, War-Room bei Großstörungen) sowie auf modernen Endgeräten mit systemweitem Dark-Mode führt eine rein helle Oberfläche zu erhöhter visueller Ermüdung. Gleichzeitig bevorzugen Anwender je nach Umgebungslicht entweder die automatische Kopplung an die Betriebssystemeinstellung (`prefers-color-scheme`) oder eine bewusste Übersteuerung (explizit Hell oder Dunkel) für ServiceAnker.

Ziel ist eine barrierefreie, kontrastreiche (WCAG 2.1 AA) **Slate-Dark-Farbpalette** auf Basis von CSS Custom Properties sowie ein verzögerungs- und flackerfreier 3-Wege-Umschalter (**System**, **Hell**, **Dunkel**) im Benutzer-Dropdown-Menü und unter *„Mein Profil“* – ohne zusätzlichen Datenbank-Overhead und ohne Verstoß gegen das Inline-Skript-Verbot der GUI-Richtlinien.

### User Stories
* **Als Melder oder Bearbeiter (Agent)** möchte ich, dass ServiceAnker standardmäßig automatisch dem Farbschema meines Betriebssystems/Browsers folgt (`System`), damit sich die Oberfläche ohne manuelle Konfiguration nahtlos in meine Arbeitsumgebung einfügt.
* **Als Service-Desk-Mitarbeiter im Schichtbetrieb** möchte ich im aufgeklappten Benutzer-Dropdown oben rechts sowie unter *„Mein Profil“* mit einem Klick zwischen **System**, **Hell** und **Dunkel** umschalten können, damit die Ansicht sofort und ohne Seiten-Reload wechselt.
* **Als Anwender** möchte ich, dass meine gewählte Darstellungspräferenz beim Seitenwechsel und bei künftigen Besuchen (auch auf der Anmeldeseite) ohne kurzes Aufblitzen eines falschen Farbschemas (*Flash of Unstyled Content*, FOUC) sofort vom Server gerendert wird.
* **Als Prüfer oder Antragsteller** möchte ich, dass Druckansichten und PDF-Dossier-Exporte unabhängig vom gewählten Bildschirm-Modus stets im druckoptimierten hellen Layout ausgegeben werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Darstellungspräferenz steht allen Systemrollen (`App\Enums\UserRole`) gleichermaßen zur Verfügung. Es sind keine neuen RBAC-Berechtigungen erforderlich.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |
| **Teamlead** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |
| **Agent** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |
| **Approver** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |
| **Requester** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |
| **Revisor** | Voller Zugriff auf den Umschalter im Benutzer-Menü & unter `/profile` | – |

---

## 3. Datenbank-Design & Migrationen

*Keine Datenbank-Migration erforderlich.* Die Persistierung erfolgt analog zur Sidebar-Ergonomie (`serviceanker_sidebar_collapsed`) clientseitig über eine Kombination aus `localStorage` (`serviceanker_theme`) und einem First-Party-Cookie (`serviceanker_theme=system|light|dark; path=/; max-age=31536000; SameSite=Lax`). Dadurch liest das PHP-Layout (`views/layouts/app.php` und `views/layouts/guest.php`) den Modus bereits beim serverseitigen Rendern des `<html data-theme="...">`-Tags aus und verhindert jegliches Flackern (FOUC) beim Laden der Seite.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Icons (`App\Core\IconHelper`):**
  * Ergänzung der nativen SVG-Icons `sun` (Heller Modus) und `moon` (Dunkler Modus); für den Modus `system` wird das registrierte Icon `workstation` genutzt.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* Da es sich um eine rein visuelle, clientseitige Darstellungspräferenz ohne Änderung geschäftsrelevanter oder sicherheitskritischer Entitäten handelt, werden keine Datenbank-Transaktionen oder `audit_logs`-Einträge ausgelöst.

---

## 6. Controller, Views & Frontend-Architektur

* **Layouts & Views (`views/layouts/app.php`, `views/layouts/guest.php`, `views/profile/index.php`):**
  * Auslesen und Validieren des Cookies `serviceanker_theme` gegen die erlaubten Werte `['system', 'light', 'dark']` (Standard: `'system'`) und Setzen von `data-theme="<?= e($currentTheme) ?>"` am `<html>`-Wurzelelement.
  * Integration eines 3-Wege Segmented Controls (`System`, `Hell`, `Dunkel` mit `data-theme-set` und `aria-pressed`) im Benutzer-Dropdown-Menü (`#user-dropdown-menu`).
  * Integration eines eigenen Einstellungsbereichs *„Erscheinungsbild & Darstellung“* in `views/profile/index.php`.
* **ES6-Modul (`public/assets/js/modules/theme.js` & `public/assets/js/app.js`):**
  * Initialisierung über `initTheme()` in `public/assets/js/app.js`.
  * Synchronisation zwischen `localStorage`, `document.cookie` und `document.documentElement.dataset.theme`.
  * Ereignisbehandlung für alle `[data-theme-set]`-Schaltflächen ohne Seiten-Reload sowie Live-Reaktion auf Betriebssystemwechsel via `window.matchMedia('(prefers-color-scheme: dark)')`.
* **Design-Tokens & CSS (`public/assets/css/main.css`, `public/assets/css/components.css`):**
  * Abgestuftes **Slate-Dark-Theme** (`--bg-body: #0f172a`, `--bg-surface: #1e293b`, `--bg-sidebar: #090d16`, `--bg-input: #0f172a`, `--text-main: #f1f5f9`, `--text-muted: #94a3b8`, `--border-color: #334155`, gedämpfte Status- und Badge-Hintergründe nach WCAG 2.1 AA).
  * Steuerung über `html[data-theme="dark"]` sowie `@media (prefers-color-scheme: dark) { html:not([data-theme="light"]) { ... } }`.
  * Druckansichten (`@media print` sowie `views/procurement/export_dossier.php`) bleiben unverändert im kontraststarken hellen Drucklayout.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] Keine `<script>`-Tags, `<style>`-Tags oder Inline-Event-Handler (`onclick=`) in PHP-Views.
- [x] Keine direkten `#hex`-Farbliterale in Views; alle Dark-Mode-Farben über CSS Custom Properties in `main.css` und `components.css`.
- [x] Flackerfreies Laden (Zero-FOUC) in allen drei Modi (`system`, `light`, `dark`) im App- und Guest-Layout.
- [x] `php bin/verify_docs.php` und alle Unit-Tests (`tests/`) laufen fehlerfrei durch.
