# [F-116] Erweitertes Corporate-Design-Studio (Hell & Dunkel) & Umfassendes White-Labeling

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement, Architecture Management, Service Design
* **Verwandte Features:** F-061 (Dark-Mode & Dreistufiger Darstellungs-Umschalter), F-062 (Globale Farbschemata & Corporate-Design-Konfiguration), F-066 (Hybrides Fehler-Modal), F-068 (System-E-Mail-Vorlagen), F-074 (Mehrsprachigkeit), F-099 (Admin-Navigation & Systemeinstellungen), F-111 (Einheitliches Toast-System)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Das bestehende benutzerdefinierte Farbschema (`F-062`) erlaubt im Modus *„Eigenes Corporate-Design (Benutzerdefiniert)“* lediglich fünf Hell-Modus-Farben (Primärfarbe, Sidebar-Hintergrund und drei Schriftfarben). Sämtliche Flächenfarben (`--bg-body`, `--bg-surface`, `--bg-input`, Rahmen, Hover-/Zebra-Flächen) bleiben starr auf dem neutral-blauen Slate-Standard, und der Dunkel-Modus wird ausschließlich starr berechnet. Für Organisationen mit warmen, neutralen oder farbstarken Corporate Designs entsteht dadurch insbesondere im Dunkel-Modus sowie auf Karten- und Formularflächen kein rundum stimmiges Gesamtbild.

Gleichzeitig benötigen Unternehmen, Behörden und MSPs echtes **White-Labeling** (eigener Portalname/App-Titel, optionaler Login-Untertitel, eigenes Logo in Hell- und optional Dunkel-Variante, eigenes Favicon, Wortmarken-Option sowie konsistente Übernahme in Sidebar, Login, öffentliche Seiten, Standard-E-Mails, TOTP-Issuer und PDF-Dossiers), das unabhängig vom gewählten Farbschema greift.

### User Stories
* **Als Systemadministrator** möchte ich im benutzerdefinierten Corporate-Design **getrennte Paletten für Hell- und Dunkel-Modus** mit jeweils 7 direkt sichtbaren Kernfarben (Primär, Button-Text, Seitenhintergrund, Kartenfläche, Haupttext, Sidebar-Fläche, Sidebar-Text) pflegen und alle Detail-Nuancen (erhöhte/Hover-/Zebra-Flächen, Rahmen & Inputs, Sekundär-/Muted-Text, Sidebar-/Topbar-Farben, Primär-Nuancen) über aufklappbare Feintuning-Sektionen („Auto“ oder individueller Override) feinjustieren können.
* **Als Systemadministrator** möchte ich jede der 6 kuratierten Enterprise-Paletten per 1-Klick als Startvorlage ins Custom-Design laden und den Dunkel-Modus per 1-Klick mit wählbarer Grundstimmung (**Neutral-Anthrazit**, **Tief-Schiefer**, **Subtil markengetönt**) harmonisch aus dem Hell-Modus ableiten können, wobei manuelle Anpassungen im Dunkel-Tab automatisch vor versehentlichem Überschreiben geschützt bleiben.
* **Als Systemadministrator** möchte ich eine **kombinierte Live-Vorschau** (eingebettete interaktive Mini-UI-Vorschau in Hell, Dunkel oder nebeneinander PLUS temporäre Live-Anwendung auf der laufenden Seite), eine **WCAG-2.1-Kontrastprüfung für beide Modi** gegen die realen Flächen inkl. 1-Klick-*„Kontrast korrigieren“* sowie **JSON-Export & -Import** nutzen, um Farbkonzepte sicher zwischen Test/Staging und Produktion zu übertragen.
* **Als Systemadministrator** möchte ich unabhängig vom gewählten Farbschema **App-Titel, Login-Untertitel, Logo (Hell & optional Dunkel), Favicon sowie den Logo-Darstellungsmodus („Logo + Titel“ vs. „Nur Logo“)** konfigurieren können (bei dauerhaft aktivem *„Powered by ServiceAnker“*-Footer-Hinweis und unverändert erhaltenen AGPL-3.0-/Quellcode-Links), damit das gesamte Portal inkl. Auth-Seiten, öffentlicher Seiten, Standard-E-Mails, MFA-Issuer und nativer PDF-Dossiers im eigenen Erscheinungsbild auftritt.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Verwaltung erfolgt über die bestehende administrative Berechtigung `system.settings` unter `/admin/settings/platform?tab=appearance`. Alle öffentlichen Auslieferungsrouten (`/appearance/custom-scheme.css`, `/appearance/brand-logo-light`, `/appearance/brand-logo-dark`, `/appearance/favicon`) bleiben auch für Gäste (Login, Wartungsmodus, Status-Page) zugänglich.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Markenidentität/White-Labeling, Custom-Studio, Upload/Löschen, JSON-Export (`system.settings`) | – |
| **Teamlead** | Sieht konfiguriertes Branding & Farbschema; kein Schreibzugriff ohne `system.settings` | – |
| **Agent** | Sieht konfiguriertes Branding & Farbschema | – |
| **Approver** | Sieht konfiguriertes Branding & Farbschema | – |
| **Requester** | Sieht konfiguriertes Branding & Farbschema | – |
| **Revisor** | Sieht konfiguriertes Branding & Farbschema sowie Änderungen im Audit-Trail (`audit.view`) | – |

---

## 3. Datenbank-Design & Migrationen

*Keine neue SQL-Migrationsdatei erforderlich (100 % Multi-DBMS-kompatibel über `system_settings`).*

Sämtliche neuen Konfigurationsschlüssel liegen unter dem Präfix `appearance.*` (womit bestehende Bereinigungen wie `DemoModeService` sie konsistent erfassen):

* **Farbschema & Custom-Studio:**
  * `appearance.color_scheme` *(bestehend)*
  * `appearance.custom_primary_color`, `appearance.custom_sidebar_color`, `appearance.custom_text_main_color`, `appearance.custom_text_sidebar_color`, `appearance.custom_text_on_primary_color` *(bestehend, bleiben für Abwärtskompatibilität stets synchron zu den Hell-Kernfarben)*
  * `appearance.custom_palette_json` *(neu)*: Versioniertes JSON-Dokument (`version: 2`) mit `dark_sync_enabled`, `dark_mood` (`neutral|slate|tinted`), `light.core` (7 Kernfarben), `light.overrides` (20 optionale Feintuning-Tokens oder `null` = Auto), `dark.core` (7 Kernfarben) und `dark.overrides` (20 optionale Feintuning-Tokens oder `null` = Auto).
* **White-Labeling & Markenidentität:**
  * `appearance.brand_name` *(Standard: `ServiceAnker`, max. 60 Zeichen)*
  * `appearance.brand_tagline` *(Standard: leer, max. 140 Zeichen)*
  * `appearance.brand_logo_display` (`logo_and_title` | `logo_only`, Standard: `logo_and_title`)
  * `appearance.brand_show_powered_by` (dauerhaft `'1'` – *„Powered by ServiceAnker“* ist im Footer bei eigenem Portalnamen stets aktiv)
  * `appearance.brand_logo_light_file` *(Dateiname relativ zu `storage/appearance/branding/`)*
  * `appearance.brand_logo_dark_file` *(Dateiname relativ zu `storage/appearance/branding/`)*
  * `appearance.brand_favicon_file` *(Dateiname relativ zu `storage/appearance/branding/`)*

Laufzeit-Artefakte außerhalb von `public/`:
* `storage/appearance.json` (kombinierter Zero-DB-Hot-Path-Cache für Farbschema & Branding-Metadaten)
* `storage/appearance/custom-scheme.css` (generiertes Hell-/Dunkel-Stylesheet mit sämtlichen 27 Custom Properties je Modus)
* `storage/appearance/branding/` (`0750`, Dateien `0640`: `logo-light.{png|webp|svg}`, `logo-dark.{png|webp|svg}`, `favicon.{ico|png|webp|svg}`)

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs, Backed Enums):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\DarkModeMood`: `NEUTRAL = 'neutral'`, `SLATE = 'slate'`, `TINTED = 'tinted'`
  * `App\Enums\BrandLogoDisplayMode`: `LOGO_AND_TITLE = 'logo_and_title'`, `LOGO_ONLY = 'logo_only'`
  * `App\Enums\ColorScheme`: Ergänzung um `studioPreset()` zur vollständigen Hell-/Dunkel-Übernahme aller 6 kuratierten Paletten als Custom-Startvorlage.
* **Core Security Helper (`App\Core\SvgSanitizer`):**
  * Strikter XML-DOM-Allowlist-Sanitizer für hochgeladene SVG-Logos und -Favicons (XXE-Schutz via `LIBXML_NONET` + `DOCTYPE`/`ENTITY`-Sperre, Element- & Attribut-Allowlist, Entfernung von `<script>`, `<foreignObject>`, `on*`-Handlern, externen `href`/`url()`-Referenzen und unsicheren `<style>`-Blöcken).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\CustomModePaletteDto`: 7 Kernfarben + 20 optionale Feintuning-Overrides je Modus.
  * `App\DTOs\BrandingSettingsDto`: Vollständiger Lesezustand inkl. Cache-Busting-URLs und Flags.
  * `App\DTOs\SaveBrandingSettingsDto`: Schreib-DTO inkl. `UploadedFileDto`-Uploads und Entfernen-Flags.
  * `App\DTOs\AppearanceSettingsDto` & `App\DTOs\SaveAppearanceSettingsDto`: Abwärtskompatibel erweitert um Hell-/Dunkel-Paletten, `darkSyncEnabled`, `darkMood`, aufgelöste Tokens und vollständige 5-Punkte-WCAG-Prüfergebnisse für beide Modi.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Erweiterter Service (`App\Services\ColorSchemeService`):**
  * Vollständige 27-Token-Berechnung pro Modus (`computePaletteTokens`), harmonische Dunkel-Ableitung (`deriveDarkPaletteFromLight`) für die drei Grundstimmungen (`neutral`, `slate`, `tinted`), 5-fache WCAG-2.1-Kontrastprüfung pro Modus gegen reale Flächen (`text_main`/`text_secondary` auf `bg_surface`, `text_sidebar_main` auf `bg_sidebar`, `text_on_primary` auf `primary`, `text_topbar` auf `bg_topbar`), schema-validierter JSON-Export/-Import sowie nahtlose Migration bestehender 5-Farben-Instanzen (`F-062`).
  * Atomares Speichern in `system_settings` + `audit_logs` (`action = 'appearance.settings.updated'`).
* **Neuer Service (`App\Services\BrandingService`):**
  * Lädt/speichert Markenidentität & White-Labeling-Dateien (Magic-Byte-Prüfung via `finfo`, Bild-/ICO-/SVG-Validierung, atomares Speichern mit `0750`/`0640`, Löschen veralteter Dateien bei Formatwechsel/Entfernen).
  * Atomares Speichern in `system_settings` + `audit_logs` (`action = 'appearance.branding.updated'`).
  * Zentraler Schnellzugriff `getAppName()` / `resolveLayoutData()` für Layouts, Auth-/Fehler-/Wartungsseiten, `EmailTemplateService` (`{app_name}` & dynamische Ersetzung unmodifizierter Standardvorlagen), `SmtpQueueService` (Fallback-Absendername), `TotpService` (Standard-Issuer) sowie `AppProcurementPdfService` und `VulnerabilityPdfReportService` (Kopf-/Fußzeile, Titel, Dateiname, PDF-Metadaten im neutralen Drucklayout).
* **Demo-Modus (`App\Core\DemoMode`, `App\Middleware\DemoModeRestrictionMiddleware`, `App\Services\BrandingService`, `App\Services\DemoModeService`):**
  * Sperrt bei `APP_DEMO_MODE=true` zum Schutz vor Defacing sämtliche Schreibänderungen an Markenidentität & White-Labeling mehrstufig (Middleware HTTP 403 auf `POST /admin/settings/branding`, Controller-Guard in `SystemSettingsController::saveBranding()`, Fail-Closed-Guard in `BrandingService::saveSettings()` sowie deaktiviertes Formular inkl. Warnhinweis in `views/admin/settings/platform.php` und `admin_settings.js`), während das Corporate-Design-Studio darunter testbar bleibt.
  * Bereinigt beim Demo-Reset zusätzlich `storage/appearance/branding/` sowie die erweiterten `appearance.*`-Keys.

---

## 6. Controller, Views & Frontend-Architektur

* **Web-Controller (`App\Controllers\Admin\SystemSettingsController`):**
  * `POST /admin/settings/appearance`: Speichert Farbschema inkl. Hell-/Dunkel-Paletten, Feintuning-Overrides, Sync-Flag und Dunkel-Grundstimmung (abwärtskompatibel zu Legacy-5-Felder-POSTs).
  * `POST /admin/settings/branding`: Speichert White-Labeling-Metadaten, verarbeitet Logo-/Favicon-Uploads (`$request->file()`) und Entfernen-Aktionen.
  * `GET /admin/settings/appearance/export`: Exportiert das aktive Custom-Farbkonzept als JSON-Download (`corporate-design.json`).
* **Asset-Controller (`App\Controllers\AppearanceController` & `App\Core\Response`):**
  * `GET /appearance/brand-logo-light`, `GET /appearance/brand-logo-dark`, `GET /appearance/favicon` – sichere Auslieferung aus `storage/appearance/branding/` via `realpath()`-Containment, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: sandbox` (bei SVG verpflichtend) und immutable Caching mit `?v=`. Alle Pfade sind in `MaintenanceModeMiddleware::ALLOWED_EXACT_PATHS` freigegeben.
* **Views & CSS (`views/admin/settings/platform.php`, `views/layouts/*.php`, `views/partials/sidebar.php`, `views/auth/*.php`, `public/assets/css/main.css`, `public/assets/css/components.css`):**
  * Neue optionale Topbar-CSS-Tokens (`--bg-topbar`, `--border-topbar`, `--text-topbar`, `--text-topbar-muted`) in `main.css` mit Standard-Vererbung von `--bg-surface`/`--border-color`/`--text-main`.
  * Zwei klar getrennte Karten im Tab *Erscheinungsbild*: (1) *Markenidentität & White-Labeling*, (2) *Globales Farbschema & Corporate-Design-Studio* mit Hell-/Dunkel-Tabs, Vorlagen-Lader, 7 Kernfarben, 5 aufklappbaren Feintuning-Gruppen („Auto“-Schalter), kombinierter Live-Vorschau (Mini-UI Hell/Dunkel/Nebeneinander + Live-Seitenmodus), 5-Punkte-WCAG-Prüfung mit 1-Klick-Korrektur sowie JSON-Export/-Import.
* **ES6-Modul (`public/assets/js/modules/admin_settings.js`):**
  * Vollständige Client-Logik für Dual-Mode-Bearbeitung, Auto-Sync-Entkopplung, 3-Stimmungs-Dunkelgenerator, 27-Token-Berechnung, Mini-UI- & Seiten-Live-Vorschau, WCAG-Live-Korrektur und schema-geprüften JSON-Import.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Schreib- & Export-Routen strikt durch `[AuthMiddleware::class, 'can:system.settings']` geschützt; keine `user_id = 1`-Fallbacks; Revisor bleibt strikt Read-Only.
- [x] **Uploads, SVG-Sanitizing & Downloads:** Sämtliche Uploads laufen über `$request->file()` mit Extension-, Magic-Byte- (`finfo`) und Größenprüfung (Logo max. 512 KB, Favicon max. 256 KB) **vor** dem Schreiben auf Disk; SVG-Dateien durchlaufen `SvgSanitizer` (XML-DOM-Allowlist, XXE-Sperre); Ablage unter `storage/appearance/branding/` (`0750`/`0640`); Auslieferung über `AppearanceController` mit `realpath()`-Containment, `X-Content-Type-Options: nosniff` und `Content-Security-Policy: sandbox`.
- [x] **XSS, CSP & Parser-Limits:** Konsequentes `e()`-Escaping für App-Titel/Tagline; striktes `script-src 'self'` ohne Inline-Skripte/-Styles in Views; JSON-Import mit Größen-, Tiefen- und Hex-Allowlist-Validierung.
- [x] **Revisionssicherheit, Demo-Defacing-Schutz & Lizenztreue:** Jede Farb- und Branding-Änderung erzeugt atomar einen `audit_logs`-Eintrag; im öffentlichen Demo-Modus (`APP_DEMO_MODE=true`) ist Markenidentität & White-Labeling mehrstufig gegen Änderungen gesperrt; AGPL-3.0-Lizenz- und Quellcode-Links im Footer bleiben unverändert erhalten.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine `<script>`/`<style>`/`on*=`/`#hex`-Verstöße in Views; valide JS-Syntax (`node --check`).
- [x] Vollständige Abwärtskompatibilität bestehender 5-Farben-Instanzen (`F-062`) und Tests (`ConfigurableColorSchemesTest`).
- [x] Umfassende Unit-Tests für Hell-/Dunkel-Studio, Feintuning-Overrides, 3 Dunkel-Grundstimmungen, WCAG-Prüfung, JSON-Import/-Export, `SvgSanitizer` (inkl. XSS-/XXE-Abwehr), `BrandingService`, `AppearanceController`, E-Mail-/PDF-/TOTP-Integration und `DemoModeService`.
- [x] `php bin/verify_docs.php` (15/15) und `php bin/test.php` (Fehlgeschlagen: 0) laufen fehlerfrei durch.
