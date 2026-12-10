# [F-062] Globale Farbschemata & Corporate-Design-Konfiguration in den Systemeinstellungen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement, Architecture Management
* **Verwandte Features:** F-040 (Topbar-Ergonomie), F-041 (Modales Dialog- & Toast-System), F-061 (Dark-Mode & Dreistufiger Darstellungs-Umschalter)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Organisationen, Behörden und Unternehmen, die ServiceAnker als zentrales Enterprise-Service-Management-Portal einsetzen, möchten das visuelle Erscheinungsbild der Plattform an ihr eigenes Corporate Design oder behördliches Erscheinungsbild anpassen, ohne dafür CSS-Quelldateien im Dateisystem modifizieren oder bei Updates Merge-Konflikte riskieren zu müssen.

Während einzelne Anwender über den Darstellungs-Umschalter (`F-061`) weiterhin individuell zwischen **System**, **Hell** und **Dunkel** wählen können, soll das **Farbschema (Corporate Design)** zentral und instanzweit durch den Systemadministrator in den Systemeinstellungen (`/admin/settings?tab=appearance`) festgelegt werden. Neben sechs kuratierten, auf WCAG 2.1 AA geprüften Enterprise-Farbpaletten (inklusive harmonisch abgestimmter Typografie-Farben) soll auch ein benutzerdefinierter Modus (**Eigenes Corporate-Design**) für Primär-/Akzentfarbe, Sidebar-Hintergrundfarbe sowie die **3 zentralen Schriftfarben** (Haupttextfarbe, Sidebar-Schriftfarbe, Button-Schriftfarbe auf Primärfarbe) mit automatischer Nuancen-Ableitung, intelligenter Dark-Mode-Adaption, 1-Klick-Abstimmung und dreifacher Live-Kontrastprüfung zur Verfügung stehen.

### User Stories
* **Als Systemadministrator** möchte ich in den Systemeinstellungen unter *„Erscheinungsbild & Farbschema“* aus sechs kuratierten Enterprise-Farbpaletten (ServiceAnker Blau, Ozean/Petrol, Smaragd, Königlich Indigo, Bernstein/Kupfer, Schiefer/Monochrom) wählen können, damit das gesamte Portal inklusive Typografie sofort ein stimmiges Erscheinungsbild im hellen wie im dunklen Modus erhält.
* **Als Systemadministrator** möchte ich alternativ im Modus *„Eigenes Corporate-Design (Benutzerdefiniert)“* eine eigene Primär-/Akzentfarbe, eine eigene Sidebar-Hintergrundfarbe sowie die **3 Schriftfarben** (Haupttextfarbe `--text-main`, Sidebar-Schriftfarbe `--text-sidebar-main` und Button-Schriftfarbe `--text-on-primary`) per Color-Picker oder Hex-Wert festlegen oder per 1-Klick-Helfer (*„Schriftfarben optimal auf Hintergründe abstimmen“*) automatisch berechnen lassen, wobei sämtliche Abstufungen (Sekundär-/Muted-Text, Hover, Badge-Hintergründe, Rahmen, intelligente Dark-Mode-Adaption mit Farbton-Erhalt und 3-fache Textkontraste nach WCAG 2.1 AA) automatisch abgeleitet werden.
* **Als Systemadministrator** möchte ich vor dem verbindlichen Speichern eine verzögerungsfreie Live-Vorschau des gewählten Farbschemas inklusive Live-WCAG-Kontrastprüfung direkt im Browser sehen.
* **Als Melder, Bearbeiter oder Gast** möchte ich, dass das vom Administrator konfigurierte Farbschema flackerfrei (Zero-FOUC) auf allen Web-Ansichten – einschließlich Login, MFA, Kennwort-Reset und CSAT-Feedback – angewendet wird, während meine persönliche Wahl zwischen System-, Hell- und Dunkel-Modus (`F-061`) uneingeschränkt erhalten bleibt.
* **Als Prüfer oder Antragsteller** möchte ich, dass Druckansichten (`@media print`) und generierte Compliance-PDF-Dossiers (`F-046` / `F-052`) zwecks Dokumentenechtheit weiterhin im neutralen Standard-Drucklayout ausgegeben werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Konfiguration des globalen Farbschemas erfolgt innerhalb der Systemeinstellungen und nutzt die bestehende administrative Berechtigung `system.settings`.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf `/admin/settings?tab=appearance` und `POST /admin/settings/appearance` (`system.settings`) | – |
| **Teamlead** | Sieht das global konfigurierte Farbschema; kein Schreibzugriff ohne `system.settings` | – |
| **Agent** | Sieht das global konfigurierte Farbschema | – |
| **Approver** | Sieht das global konfigurierte Farbschema | – |
| **Requester** | Sieht das global konfigurierte Farbschema | – |
| **Revisor** | Sieht das global konfigurierte Farbschema sowie Änderungen im Audit-Trail (`audit.view`) | – |

---

## 3. Datenbank-Design & Migrationen

*Keine neue SQL-Migrationsdatei erforderlich.* Die Speicherung erfolgt in der bestehenden Key-Value-Tabelle `system_settings` über sechs wohldefinierte Konfigurationsschlüssel:
* `appearance.color_scheme`: String-Wert des Backed Enums `App\Enums\ColorScheme` (`blue`, `teal`, `emerald`, `indigo`, `amber`, `slate`, `custom`; Standard: `'blue'`).
* `appearance.custom_primary_color`: Hex-Farbwert `#RRGGBB` für die benutzerdefinierte Primär-/Akzentfarbe (Standard: `'#2563eb'`).
* `appearance.custom_sidebar_color`: Hex-Farbwert `#RRGGBB` für die benutzerdefinierte Sidebar-Hintergrundfarbe (Standard: `'#0f172a'`).
* `appearance.custom_text_main_color`: Hex-Farbwert `#RRGGBB` für die benutzerdefinierte Haupttextfarbe (`--text-main`, leitet `--text-secondary` und `--text-muted` ab; Standard: `'#0f172a'`).
* `appearance.custom_text_sidebar_color`: Hex-Farbwert `#RRGGBB` für die benutzerdefinierte Sidebar-Schriftfarbe (`--text-sidebar-main`, leitet `--text-sidebar-muted` ab; Standard: `'#f8fafc'`).
* `appearance.custom_text_on_primary_color`: Hex-Farbwert `#RRGGBB` für die benutzerdefinierte Button-Schriftfarbe auf Primärfarbe (`--text-on-primary`; Standard: `'#ffffff'`).

Zur Vermeidung von Datenbankabfragen beim Rendern jedes Seitenaufrufs (insbesondere auf öffentlichen Gast-Seiten wie `/login`) synchronisiert der Service die aktive Konfiguration zusätzlich in den lokalen Laufzeit-Cache `storage/appearance.json` sowie die abgeleiteten Custom-Properties in `storage/appearance/custom-scheme.css` (im beschreibbaren Laufzeit-Speicher außerhalb des schreibgeschützten `public/`-Codes).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\ColorScheme`):**
  * `BLUE = 'blue'` (ServiceAnker Blau – Standard)
  * `TEAL = 'teal'` (Ozean & Petrol)
  * `EMERALD = 'emerald'` (Smaragd & Natur)
  * `INDIGO = 'indigo'` (Königlich Indigo)
  * `AMBER = 'amber'` (Bernstein & Kupfer)
  * `SLATE = 'slate'` (Schiefer & Monochrom)
  * `CUSTOM = 'custom'` (Eigenes Corporate-Design)
  * Fachmethoden: `label()`, `description()`, `isCustom()`, `previewTokens()`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\AppearanceSettingsDto`: Transportiert das aktive `ColorScheme`, `customPrimaryColor`, `customSidebarColor`, `primaryContrastRatio`, `sidebarContrastRatio`, `wcagPrimaryPassed` und `wcagSidebarPassed` in die View.
  * `App\DTOs\SaveAppearanceSettingsDto`: Kapselt die vom Controller entgegengenommenen Eingabedaten für den Service-Layer.
* **Icons (`App\Core\IconHelper`):**
  * Ergänzung des nativen SVG-Icons `palette` für den Einstellungs-Tab und die Farbschema-Karten.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\ColorSchemeService`):**
  * `getSettings(): AppearanceSettingsDto`: Liest die aktuelle Konfiguration aus `system_settings` (bzw. Cache-Fallback) und berechnet die aktuellen WCAG-2.1-Kontrastwerte.
  * `saveSettings(SaveAppearanceSettingsDto $dto, int $actorUserId, ?string $ip = null, ?string $ua = null): AppearanceSettingsDto`:
    * Validiert beide Hex-Farbwerte strikt gegen `/^#[0-9a-fA-F]{6}$/` (wirft `ValidationException` bei ungültigen Eingaben).
    * Öffnet eine Datenbank-Transaktion (`beginTransaction`), speichert `appearance.color_scheme`, `appearance.custom_primary_color` und `appearance.custom_sidebar_color` in `system_settings` und schreibt atomar einen `audit_logs`-Eintrag (`entity_type = 'system_settings'`, `action = 'appearance.settings.updated'`, `old_values`, `new_values`).
    * Aktualisiert `storage/appearance.json` und generiert `storage/appearance/custom-scheme.css` mit allen abgeleiteten Hell- und Dunkel-Modus-Variablen.
  * `computeDerivedTokens(string $primaryHex, string $sidebarHex): array`: Berechnet aus Primär- und Sidebar-Farbe sämtliche CSS-Variablen (`--primary`, `--primary-hover`, `--primary-light`, `--primary-subtle`, `--primary-border`, `--primary-text-strong`, `--text-on-primary`, `--bg-sidebar`, `--bg-sidebar-elevated`, `--border-sidebar`, `--text-sidebar-main`, `--text-sidebar-muted`) für Light- und Dark-Mode inkl. relativer Luminanz nach WCAG 2.1.
  * `resolveLayoutData(): array{colorScheme: string, customCssVersion: string}`: Schneller Lesezugriff für `App\Core\View` zur Übergabe an `views/layouts/app.php` und `views/layouts/guest.php`.

---

## 6. Controller, Views & Frontend-Architektur

* **Web-Controller (`App\Controllers\Admin\SystemSettingsController`):**
  * Erweiterung von `GET /admin/settings` um den Tab `appearance` (`tab-appearance`).
  * Neue Action `POST /admin/settings/appearance` (`saveAppearance`) zum Speichern des Farbschemas.
* **View-Integration (`App\Core\View`, `views/layouts/app.php`, `views/layouts/guest.php`, `views/admin/settings/index.php`):**
  * `App\Core\View` reichert sowohl `layouts/app` als auch `layouts/guest` zentral um `$activeColorScheme` und `$customSchemeCssVersion` an (keine Service-Aufrufe in Views).
  * `views/layouts/app.php` und `views/layouts/guest.php` setzen `data-color-scheme="<?= e($activeColorScheme) ?>"` am `<html>`-Element und binden `/appearance/custom-scheme.css` (`App\Controllers\AppearanceController`, inkl. Legacy-Alias `/assets/css/custom-scheme.css`) ein.
  * `views/admin/settings/index.php` erhält den Reiter *„Erscheinungsbild & Farbschema“* ohne Inline-Styles, ohne `<script>`-Tags und ohne direkte `#hex`-Literale im Template.
* **ES6-Modul (`public/assets/js/modules/admin_settings.js`):**
  * `initAppearanceSettings()` steuert die Auswahlkarten, synchronisiert Color-Picker und Hex-Eingabefelder, berechnet live die WCAG-Kontrastrate sowie die Vorschau-Variablen im Browser und erlaubt das Zurücksetzen auf die Standardwerte.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine `<script>`-Tags, `<style>`-Tags, Inline-Event-Handler oder direkte `#hex`-Literale in PHP-Views.
- [x] Jede Änderung des Farbschemas erzeugt atomar einen `audit_logs`-Eintrag (`appearance.settings.updated`).
- [x] Volle Kompatibilität aller 6 kuratierten Paletten sowie des Custom-Modus mit dem 3-Wege-Umschalter (`System`, `Hell`, `Dunkel` aus `F-061`).
- [x] `php bin/verify_docs.php` und alle Unit-Tests (`tests/Unit/ConfigurableColorSchemesTest.php`, `tests/Unit/DocumentationIntegrityTest.php`) laufen fehlerfrei durch.
