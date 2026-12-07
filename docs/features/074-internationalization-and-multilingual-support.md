# [F-074] Internationalisierung (i18n) & Mehrsprachigkeit der Anwendung (Deutsch, Englisch & erweiterbares Sprachpaket-System)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement, Service Design, Architecture Management, Information Security Management
* **Verwandte Features:** F-004, F-021, F-027, F-028, F-037, F-046, F-052, F-061, F-068, F-073, F-075

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ServiceAnker ist bislang vollständig einsprachig auf Deutsch ausgerichtet (131 PHP-Views, 94 Backed Enums mit hartcodierten deutschen `label()`-Methoden, 87 Controller, 111 Services, 32 ES6-JavaScript-Module, 17 System-E-Mail-Vorlagen, PDF-Compliance-Dossiers, 6 KI-Prompt-Profile sowie deutsche Initial- und Demo-Daten).

Für international tätige Organisationen, gemischtsprachige Teams, englischsprachige Evaluatoren auf der öffentlichen Live-Demo (`demo.serviceanker.org`) sowie die globale Open-Source-Community unter GNU AGPL-3.0-or-later soll ServiceAnker eine saubere, **Zero-Dependency-i18n- und L10n-Architektur** erhalten:
1. **Vollständige englische Oberfläche (`en`)** als gleichwertige zweite First-Party-Sprache neben Deutsch (`de`) – inklusive UI, Enums, Validierungs-/Fehlermeldungen, JavaScript-Modulen, System-E-Mail-Vorlagen, interaktiven PDF-/CSV-Exporten, KI-Assistenten und sprachabhängigem Initial-Seeding.
2. **Manifest-basierte Erweiterbarkeit**, sodass weitere Sprachen (z. B. Französisch `fr`, Spanisch `es`, Niederländisch `nl`, Polnisch `pl`) ohne Eingriffe in den PHP-Core als eigenständige Sprachpakete unter `lang/{locale}/` ergänzt werden können.
3. **Klare fachliche Abgrenzung:** System-Slugs (Standardrollen, Berechtigungen, Enums, Audit-Aktionen) werden vollständig übersetzt, während von Administratoren und Fachbereichen gepflegte Instanz-Inhalte (Service-Katalog-Vorlagen, Kategorien, KB-Artikel, Textbausteine, Blueprints, Status-Meldungen) bewusst einsprachig pro Instanz bleiben, um das Datenmodell schlank und Multi-DBMS-wartbar zu halten.

### User Stories
* **Als Anwender (Melder, Agent, Approver, Revisor)** möchte ich im Benutzer-Dropdown oder unter „Mein Profil“ jederzeit meine bevorzugte Anzeigesprache (z. B. Deutsch oder Englisch) wählen können, damit Oberfläche, E-Mail-Benachrichtigungen, interaktive Exporte und KI-Entwürfe in meiner Arbeitssprache erscheinen.
* **Als Gast oder Besucher der öffentlichen Live-Demo** möchte ich bereits auf der Login-Seite, auf öffentlichen CSAT-/Statusseiten und im Demo-Banner die Sprache umschalten können (inkl. optionaler Browser-Erkennung über `Accept-Language`), ohne dass mein Sprachwechsel andere Besucher desselben Demo-Kontos beeinflusst.
* **Als Administrator** möchte ich in den Systemeinstellungen (`/admin/settings?tab=system`) die Instanz-Standardsprache, die für Benutzer freigegebenen Sprachen (z. B. strikt nur Deutsch oder Deutsch + Englisch) sowie die automatische Browser-Spracherkennung konfigurieren können.
* **Als Administrator einer englischsprachigen Neuinstallation** möchte ich bereits bei der Installation (`deploy.sh`, `deploy.ps1`, `setup_baremetal.php`, `APP_LOCALE=en`) die Sprache wählen, sodass auch Core-Seed-Elemente (Service-Center, Standard-Vorlagen, Kategorien, SLA-Profile, Blueprints) und optionale Demo-Daten direkt auf Englisch angelegt werden.
* **Als Mail-Administrator** möchte ich die 17 bearbeitbaren System-E-Mail-Vorlagen (F-068) je Sprache pflegen können, sodass Empfänger automatische Benachrichtigungen zuverlässig in ihrer persönlichen Sprache erhalten.
* **Als Maintainer / Contributor** möchte ich durch automatisierte CI-Prüfungen (`bin/verify_docs.php`, `bin/test.php`) garantieren, dass neue Features niemals unübersetzte Schlüssel, fehlende Platzhalter oder defekte ICU-Pluralregeln in First-Party-Sprachen (`de`, `en`) hinterlassen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen eingeführt; die bestehende Berechtigungsstruktur bleibt unverändert.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Konfiguriert Instanz-Standardsprache, aktivierte Sprachen und Browser-Erkennung (`/admin/settings?tab=system`); pflegt sprachspezifische System-E-Mail-Vorlagen (`mail.manage`); ändert eigene Anzeigesprache | – *(nutzt `system.settings`, `mail.manage`)* |
| **Teamlead** | Ändert eigene Anzeigesprache (Dropdown & Profil); exportiert PDFs/CSVs und nutzt KI-Assistenten in eigener Sprache | – |
| **Agent** | Ändert eigene Anzeigesprache (Dropdown & Profil); nutzt UI, Makro-/Ticket-UI, Exporte und KI-Entwürfe in eigener Sprache | – |
| **Approver** | Ändert eigene Anzeigesprache; erhält Freigabe-E-Mails und prüft Dossiers in eigener Sprache | – |
| **Requester** | Ändert eigene Anzeigesprache im Portal/Dropdown/Profil; erhält Ticket- und CSAT-Mails in eigener Sprache | – |
| **Revisor** | Darf seine persönliche Anzeigesprache umschalten (`POST /locale` als reine Darstellungspräferenz von `RevisorReadOnlyMiddleware` ausgenommen – analog zum Theme-Wechsel und Demo-Rollenwechsel); Audit-Logs bleiben strikt unveränderlich (technische Keys in DB, lokalisierte Labels in der Anzeige) | – |
| **Gast (unauthentifiziert)** | Darf auf Login-, Passwort-Reset-, MFA-, CSAT-, Status- und Wartungsseiten die Sprache per Cookie wechseln (`POST /locale`) | – |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration **`072_add_internationalization_support.sql`** – synchron gepflegt für alle vier Migrationspfade:
* `database/migrations/072_add_internationalization_support.sql`
* `database/migrations/mysql/072_add_internationalization_support.sql`
* `database/migrations/pgsql/072_add_internationalization_support.sql`
* `database/migrations/sqlsrv/072_add_internationalization_support.sql`

*(Keine neuen Tabellen erforderlich – `DatabaseMigrationService::TRANSFER_ORDER` bleibt kompatibel; die Spaltentransfer-Logik übernimmt die neuen Spalten automatisch.)*

### 3.1 Persönliche Benutzersprache (`users.locale`)
* `NULL` bedeutet „Instanz-Standard folgen“ (bestehende Benutzer übernehmen automatisch Änderungen der Instanz-Standardsprache, bis sie bewusst eine eigene Sprache wählen).
* Keine Fremdschlüssel-Abhängigkeit, da Sprachcodes über das Dateisystem-Manifest (`lang/{locale}/manifest.php`) validiert werden.

### 3.2 Sprachfähige System-E-Mail-Vorlagen (`email_notification_templates.locale`)
* Bestehende Datensätze werden auf `locale = 'de'` migriert; der deterministische Schlüssel `scope_key` wird auf das Schema `{template_key}:global:{locale}` bzw. `{template_key}:sc_{id}:{locale}` erweitert, sodass pro Ereignis, Service-Center und Sprache eine eindeutige Vorlage gespeichert werden kann.

### 3.3 Globale Spracheinstellungen (`system_settings`)
Speicherung in der bestehenden Key-Value-Tabelle `system_settings`:
* `app.default_locale` (Standard: Wert aus `APP_LOCALE`, Fallback `'de'`)
* `app.enabled_locales` (JSON-Array aktiver Codes; Standard ab Go-Live: `["de","en"]`, administrativ einschränk- oder erweiterbar)
* `app.detect_browser_locale` (`'1'` / `'0'`; Standard `'1'` im Demo-Modus, sonst `'0'`)

```sql
-- 1. Benutzerpräferenz für Anzeigesprache & Benachrichtigungs-Locale
ALTER TABLE `users`
    ADD COLUMN `locale` VARCHAR(10) NULL DEFAULT NULL COMMENT 'Bevorzugter Sprachcode (z.B. de, en); NULL = Instanz-Standard'
    AFTER `phone`;

-- 2. Sprach-Dimension für bearbeitbare System-E-Mail-Vorlagen (F-068)
ALTER TABLE `email_notification_templates`
    ADD COLUMN `locale` VARCHAR(10) NOT NULL DEFAULT 'de' COMMENT 'Sprachcode der Vorlage (z.B. de, en)'
    AFTER `service_center_id`;

-- Bestehende scope_key-Werte (z.B. 'ticket.created:global' oder 'ticket.created:sc_2')
-- eindeutig um ':de' erweitern (dialektspezifisch per CONCAT / || / + in mysql/pgsql/sqlsrv):
UPDATE `email_notification_templates`
SET `scope_key` = CONCAT(`scope_key`, ':', `locale`)
WHERE `scope_key` NOT LIKE '%:de' AND `scope_key` NOT LIKE '%:en';

ALTER TABLE `email_notification_templates`
    MODIFY COLUMN `scope_key` VARCHAR(96) NOT NULL;

CREATE INDEX `idx_email_tpl_key_sc_locale`
    ON `email_notification_templates` (`template_key`, `service_center_id`, `locale`);
```

*(Hinweis Multi-DBMS: Für `pgsql` ohne `AFTER`/`MODIFY` via `ALTER COLUMN ... TYPE VARCHAR(96)` und `||`-Konkatenation; für `sqlsrv` ohne `AFTER`, via `ALTER COLUMN`, `+`-Konkatenation und eindeutige Constraint-Prüfung ohne Multiple-Cascade-Paths.)*

### 3.4 Neue Umgebungsvariablen (`.env.example`)
* `APP_LOCALE=de` – Instanz-Standardsprache bei Neuinstallation / Fallback für CLI-Worker und Seeder.
* `APP_FALLBACK_LOCALE=de` – Technische Rückfallebene, falls ein Key in einer Sprache fehlt.
* `APP_ENABLED_LOCALES=` – Optionaler `.env`-Override (kommagetrennt, z. B. `de,en`); leer = Steuerung über `/admin/settings?tab=system`.

---

## 4. Domänen-Schicht (Core, Sprachpakete, Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, Zero-Dependency Core, keine losen Arrays, reine Models ohne SQL):

### 4.1 Manifest-basierte Sprachpaket-Struktur (`lang/{locale}/`)
Jede Sprache liegt als eigenständiger Ordner unter `lang/{locale}/` (strikte Code-Whitelist `/^[a-z]{2}(-[A-Z]{2})?$/` zur Path-Traversal-Prävention):

```text
lang/
├── de/
│   ├── manifest.php          # Metadaten: code, native_name, english_name, direction, intl_locale, date_format, datetime_format, fallback_chain, strict
│   ├── common.php            # Globale Aktionen, Buttons, Tabellen, Pagination, Filter, Shortcuts (Strg+K)
│   ├── auth.php              # Login, MFA, OIDC, Passwort-Reset, Demo-Login-Karten
│   ├── navigation.php        # Sidebar-Gruppen, Menüeinträge, Topbar, Breadcrumbs, Footer, Demo-Banner
│   ├── enums.php             # Zentrale Übersetzungen aller 94 Backed Enums (nach Enum-Slug strukturiert)
│   ├── roles_permissions.php # 6 ITIL-Standardrollen (nach slug) & granulare Berechtigungsbeschreibungen
│   ├── validation.php        # Validierungs- & Domänenfehlermeldungen (Services & Controller)
│   ├── errors.php            # HTTP-Fehlerseiten (403, 404, 500, 503), Wartungsseite, Modul-deaktiviert-Hinweis
│   ├── portal.php            # Dashboard, Self-Service-Portal, Katalog, Aufträge, Profil, Benachrichtigungen
│   ├── tickets.php           # Incidents, Service Requests, SLA, Sub-Tasks, Makros, Textbausteine, CSAT
│   ├── changes.php           # Change Enablement, CAB, Risiko-Matrix, Change-Kalender
│   ├── problems.php          # Problem Management, RCA, KEDB, Major Incident War-Room
│   ├── cmdb.php              # CMDB, SACM Baselines/Drift/Topologie, i-doit, SAM Verträge & Lizenzen
│   ├── irm.php               # Stellen, Sollkonzepte, Delta-Queue, Rezertifizierung, SCIM
│   ├── kb.php                # Wissensdatenbank, Artikel, Deflection, Statusseite & Wartungsfenster
│   ├── procurement.php       # Anwendungsbeschaffung, Dossier, Gates, Blueprint-Designer, Test-QS, Reporting
│   ├── reports.php           # Reporting, KPI-Dashboard, CSAT-Auswertung, Audit-Log & Revisor-Cockpit
│   ├── admin.php             # Core-Admin: Benutzer, Rollen, 4AP, Service-Center, Kategorien, SLA, Routing, Dienste, DSGVO, CMDB-API-Keys
│   ├── admin_templates.php   # Vorlagen, Textbausteine, Makros, Change-Vorlagen, Ausbringungstypen, CMDB-Vorlagen & Import/Export
│   ├── admin_settings.php    # Systemeinstellungen (alle Reiter), Dokumentation, LDAP, OIDC/SSO, SCIM, Webhooks & KI/LLM-Konfiguration
│   ├── emails.php            # Betreff & Textkörper der 17 System-E-Mail-Vorlagen (F-068) sowie Mail-Admin & Mail-Monitor
│   ├── pdf.php               # Überschriften, Tabellenköpfe & Hinweise für PDF-Compliance-Dossiers, Entsorgungsnachweise & CSV-/Report-Exporte
│   ├── ai.php                # Standard-System-Prompts (`{{language}}`) & Labels der 6 KI-Tasks (AiTask)
│   └── js.php                # Single Source of Truth für alle Frontend-ES6-Module
└── en/
    ├── manifest.php          # code => 'en', native_name => 'English', intl_locale => 'en_US', date_format => 'Y-m-d', datetime_format => 'Y-m-d H:i', fallback_chain => ['de'], strict => true
    └── ...                   # Spiegelbildliche 23 Domain-Dateien (100 % Parität zu de)
```

*Beispiel für eine zukünftige Community-Sprache (`lang/fr/manifest.php`):*
`fallback_chain => ['en', 'de']`, `strict => false` – dadurch fallen noch nicht übersetzte Keys automatisch auf Englisch (und erst danach auf Deutsch) zurück, ohne das CI-Gate für `de`/`en` zu blockieren.

### 4.2 Core-Klassen (`App\Core\*`)
* **`App\Core\LocaleRegistry`:** Entdeckt und validiert alle installierten Sprachpakete via `lang/*/manifest.php` (mit In-Memory-Cache pro Request, strenger Regex-Validierung des Codes und `realpath()`-Containment auf `BASE_PATH . '/lang'`).
* **`App\Core\LocaleContext`:** Hält die aufgelöste aktive Sprache des aktuellen Requests (bzw. CLI-Kontexts) inkl. `runWithLocale(string $locale, callable $fn)` für isoliertes Rendering (z. B. E-Mail-Versand in Empfängersprache, ohne die Session-Sprache des auslösenden Bearbeiters zu verändern!).
* **`App\Core\Translator`:**
  * Lädt Domain-Dateien lazy (OPcache-beschleunigt) und löst Punkt-Keys (`domain.section.key`) entlang der konfigurierten `fallback_chain` auf.
  * Interpoliert benannte Platzhalter `{name}` und verarbeitet ICU-Plural-/Auswahlmuster (`{count, plural, =0 {...} one {...} other {...}}`) nativ über `MessageFormatter` aus der bereits verpflichtenden PHP-Extension `ext-intl`.
* **`App\Core\LocaleFormatter`:**
  * Formatiert Datums-, Zeit-, Zahlen- und Währungswerte über `ext-intl` (`IntlDateFormatter`, `NumberFormatter`) entsprechend der aktiven Locale.
  * Konvention für `en` (Internationales Englisch): US-IT-Schreibweise (`Catalog`, `Color`, `Organization`), eindeutiges 24-Stunden-Datum (`YYYY-MM-DD HH:mm`), Dezimalpunkt / Tausenderkomma (`1,234.56`). Währungscode bleibt instanzseitig konfiguriert (Standard `EUR`), lediglich die Zahlenformatierung folgt der Locale.
  * Konvention für `de`: Informelle „Du“-Ansprache (`gui_guidelines.md`), `DD.MM.YYYY HH:mm`, Dezimalkomma / Tausenderpunkt (`1.234,56`).
* **Globale View-/Helper-Funktionen (`App\Core\View`):**
  * `__(string $key, array $params = [], ?string $locale = null): string` – roher übersetzter Text (für Services, Flash-Meldungen, E-Mails, PDFs, JSON-APIs).
  * `_e(string $key, array $params = [], ?string $locale = null): string` – übersetzter und sofort über `View::e()` HTML-escaped ausgegebener Text (Standard für Views).
  * `format_date(?\DateTimeImmutable $utcDate, string $default = ''): string`
  * `format_datetime(?\DateTimeImmutable $utcDate, bool $withSeconds = false, string $default = ''): string`
  * `format_number(int|float $value, int $decimals = 0): string`
  * `format_currency(int|float $value, string $currency = 'EUR'): string`
  * Rückwärtskompatible Erweiterung von `format_local()` (Standardformat orientiert sich an der aktiven Locale, explizite Formatstrings bleiben kompatibel).

### 4.3 Backed Enums, Models & DTOs
* **Backed Enums (`App\Enums\*` – alle 94 Enums):**
  * Alle `label()`- und `description()`-Methoden erhalten den optionalen Parameter `?string $locale = null` und delegieren an `Translator::trans('enums.<enum_key>.' . $this->value, locale: $locale)`. Alle bestehenden Aufrufe ohne Argument bleiben 100 % abwärtskompatibel.
* **Models (`App\Models\*`):**
  * `App\Models\User`: Erweiterung um `public ?string $locale = null`.
  * `App\Models\EmailNotificationTemplate`: Erweiterung um `public string $locale = 'de'`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\LocaleManifestDto` (Code, Eigenname, englischer Name, Textrichtung, `intlLocale`, Datums-/Zeitformate, Fallback-Kette, `isStrict`, optionaler Vollständigkeitsgrad).
  * `App\DTOs\LocalizationSettingsDto` (Default-Locale, aktivierte Locales, `detectBrowserLocale`, optionaler `.env`-Override-Indikator).
  * `App\DTOs\UpdateLocalizationSettingsDto` (geprüfte Admin-Eingaben inkl. Actor-ID, IP, User-Agent).
  * `App\DTOs\UpdateUserLocaleDto` (User-ID, Ziel-Locale oder `null`, Actor-ID, IP, User-Agent).
  * `App\DTOs\SaveEmailNotificationTemplateDto`: Erweiterung um `public string $locale = 'de'`.
* **Repositories (`App\Repositories\*`):**
  * `UserRepository`: Lesen und Aktualisieren von `users.locale` (`updateLocale(int $userId, ?string $locale)`).
  * `EmailNotificationTemplateRepository`: Lookup & Upsert nach `(template_key, service_center_id, locale)` bzw. erweitertem `scope_key`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 5.1 Neuer zentraler Service
* **`App\Services\LocaleService`:**
  * `resolveRequestLocale(Request $request, ?int $userId, ?string $userDbLocale): string`: Deterministische Auflösungskette:
    1. **Demo-Modus (`APP_DEMO_MODE=true`):** Cookie/Session `serviceanker_locale` (falls in `enabled_locales`) → `Accept-Language`-Header (falls Auto-Erkennung aktiv, im Demo-Modus standardmäßig an) → Instanz-Standard → `'de'`. Keine DB-Mutation an Demo-Konten.
    2. **Authentifizierter Benutzer:** `users.locale` (falls gesetzt & in `enabled_locales`) → Instanz-Standard → `'de'`.
    3. **Gast (Login, Reset, MFA, CSAT, Status, Wartung):** Cookie `serviceanker_locale` (falls in `enabled_locales`) → `Accept-Language`-Header (falls Admin-Schalter aktiv) → Instanz-Standard → `'de'`.
    4. **CLI / Hintergrund-Worker:** Explizit übergebene Ziel-Locale (z. B. Empfänger-Locale) → Instanz-Standard → `'de'`.
  * `getSettings(): LocalizationSettingsDto` & `updateSettings(UpdateLocalizationSettingsDto $dto): void`: Validiert, dass `default_locale` in `enabled_locales` liegt und alle Codes gültige installierte Manifeste besitzen; speichert atomar in `system_settings` inkl. Audit-Log (`entity_type = 'system_setting'`, `action = 'localization_updated'`).
  * `updateUserLocale(UpdateUserLocaleDto $dto): void`: Speichert `users.locale` atomar inkl. Audit-Log (`entity_type = 'user'`, `action = 'locale_updated'`); im Demo-Modus wird lediglich die Session/Cookie-Ebene ohne DB-Schreibvorgang aktualisiert.
  * `getLocaleCoverageStats(): array`: Liefert pro installiertem Sprachpaket die Schlüsselabdeckung gegenüber `de` für die Anzeige in den Admin-Einstellungen.

### 5.2 Integration in bestehende Fach-Services
* **`App\Middleware\LocaleMiddleware`:** Läuft als frühe globale Middleware (nach `Session::start()`, vor Routing/Render), initialisiert `LocaleContext` und setzt den HTTP-Header `Content-Language` sowie `<html lang="...">`.
* **`App\Services\EmailTemplateService` & Mail-Listener (`NotificationService`, `ProcurementNotificationService`, `PasswordResetService`, `CsatService`, `SlaMonitorService`):**
  * Ermitteln vor dem Rendern die Ziel-Locale des Empfängers (`User::locale ?? instanceDefaultLocale`; bei externen E-Mail-Adressen ohne Benutzerkonto: `instanceDefaultLocale`).
  * Auflösungskaskade in `EmailTemplateService::resolveEffectiveTemplate(SystemEmailTemplate $template, ?int $serviceCenterId = null, ?string $locale = null)`:
    1. Service-Center-Override + Ziel-Locale (`email_notification_templates`)
    2. Globaler Admin-Override + Ziel-Locale (`email_notification_templates`)
    3. System-Standard aus `lang/{locale}/emails.php`
    4. Fallback entlang der `fallback_chain` (→ `de`).
  * Einreihung in `mail_queue` erfolgt bereits gerendert in Empfängersprache (Architekturregel 7: kein blockierendes I/O im Request).
* **`App\Services\AppProcurementPdfService` & Entsorgungsnachweis-/CSV-Exporte (`CsvSafetyHelper`):**
  * Interaktive Downloads rendern in `LocaleContext::current()` (aktive Benutzersprache inkl. `LocaleFormatter`).
  * Asynchroner Hintergrundversand an Abschlussverteiler (`PROCUREMENT_COMPLETED_DISTRIBUTION`) rendert über `LocaleContext::runWithLocale($instanceDefaultLocale, ...)` einheitlich in der Instanz-Standardsprache.
  * Prüfung & ggf. Ergänzung der Zeichencodierung im nativen Zero-Dependency-PDF-Generator für lateinische Sonderzeichen künftiger Sprachen.
* **`App\Services\AiConfigurationService`, `TicketAiAssistantService`, `AppProcurementAiAssistantService` (`AiTask`):**
  * Standard-Prompts für alle 6 `AiTask`-Fälle liegen in `lang/{locale}/ai.php` (Entfernung der festen Vorgabe „Antworte auf Deutsch“).
  * Interaktive KI-Aufrufe nutzen die Benutzersprache; Hintergrund-Tasks nutzen die Instanz-Standardsprache.
  * Benutzerdefinierte Admin-Prompts (`ai_task_configs`) bleiben bewusst einfach (1 Prompt pro Task) und erhalten den neuen Platzhalter `{{language}}` (aufgelöst z. B. zu `German` / `English`), um die Ausgabesprache dynamisch zu steuern.
* **`Database\Seeds\DatabaseSeeder`, `Database\Seeds\IrmSeeder`, `database/seeds/seed.php` & Setup-Skripte (`deploy.sh`, `deploy.ps1`, `cli/setup_baremetal.php`):**
  * Unterstützen `--locale=de|en` (Standard aus `APP_LOCALE`), sodass sowohl der Core-Seed (Service-Center, Standard-Katalogvorlagen, Kategorien, SLA-Profile, Blueprint-Presets) als auch optionale Test-/Demo-Daten (`--with-test-data`) in der gewählten Sprache erzeugt werden.
  * Interaktive Setup-Skripte fragen die Initialsprache ab und schreiben `APP_LOCALE` in `.env`.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, strikte CSP `script-src 'self'` ohne Inline-Skripte, konsequentes Escaping via `_e()`/`e()`/`safe_href()`):

### 6.1 Web-Controller & Routen
* **`App\Controllers\LocaleController`:**
  * `POST /locale` – CSRF-geschützter Sprachwechsel für angemeldete Benutzer (aktualisiert `users.locale` + Cookie; im Demo-Modus und für Revisoren nur Session/Cookie) und Gäste (Cookie `serviceanker_locale` mit `SameSite=Lax`, `Secure` bei HTTPS). Sichere Rückleitung über validierten relativen `return_to`-Pfad (CWE-601-Prävention analog F-051).
  * `GET /i18n/{locale}.js` – Read-Only-Auslieferung des Frontend-Sprachkatalogs aus `lang/{locale}/js.php` als ES6-Modul (`export default {...};`) mit:
    * strikter Regex- & Manifest-Whitelist-Prüfung des `{locale}`-Parameters (Fail-Closed HTTP 404 bei unbekanntem Code),
    * `Content-Type: application/javascript; charset=utf-8`, `X-Content-Type-Options: nosniff`,
    * `Cache-Control: public, max-age=31536000, immutable` in Verbindung mit Content-Hash-/mtime-Cachebusting (`?v={hash}`),
    * voller Kompatibilität zu Read-Only-Docker-Containern (`docker-compose.prod.yml`), Apache, Nginx und Windows IIS (ohne Build-Schritt, ohne Schreibzugriff auf `public/`).
* **`App\Controllers\Admin\SettingsController`:**
  * Erweiterung des bestehenden Reiters **„System & Grunddaten“** (`/admin/settings?tab=system`) um die Karte **„Sprache & Lokalisierung“** (Instanz-Standardsprache, Checkboxen für aktivierte Sprachen inkl. Abdeckungsgrad, Schalter für Browser-Erkennung `Accept-Language`).
* **`App\Controllers\Admin\EmailTemplateController`:**
  * Erweiterung des Vorlagen-Editors (F-068) um Sprach-Auswahl/Filter (alle aktivierten Sprachen) zur Pflege lokalisierter System-E-Mail-Overrides.

### 6.2 UI-Umschalter & Layout-Integration
* **`views/layouts/app.php`:**
  * Dynamisches `<html lang="<?= e($activeLocale) ?>" dir="<?= e($activeTextDirection) ?>" ...>` und `<meta name="app-locale" content="<?= e($activeLocale) ?>">` sowie `<meta name="i18n-url" content="/i18n/<?= e($activeLocale) ?>.js?v=<?= e($i18nAssetVersion) ?>">`.
  * **Benutzer-Dropdown:** Sprach-Umschalter direkt unterhalb von „Darstellung“ (F-061) – bei ≤ 3 aktiven Sprachen als kompaktes Segmented Control (z. B. `DE | EN`), bei > 3 Sprachen als `<select>` (ausgeblendet, wenn nur 1 Sprache aktiviert ist).
  * **Demo-Banner (`APP_DEMO_MODE=true`):** Kompakter Sprach-Umschalter direkt neben dem 1-Klick-Rollenwechsel.
* **`views/profile/index.php`:** Sprach-Auswahlkarte neben dem Darstellungsmodus.
* **`views/layouts/guest.php`:** Dezenter Sprach-Umschalter oben rechts für Login, Passwort vergessen/zurücksetzen, MFA, öffentliche CSAT-Umfrage, Statusseite, Wartungs- und Fehlerseiten.

### 6.3 Frontend-JavaScript (`public/assets/js/`)
* **`public/assets/js/modules/i18n.js`:**
  * Lädt das über `<meta name="i18n-url">` referenzierte ES6-Modul einmalig beim App-Start vor der Initialisierung interaktiver Fachmodule (`await initI18n()`).
  * Stellt `t(key, params = {})` (inkl. Platzhalter-Interpolation `{name}` und einfacher Pluralisierung) sowie `getLocale()` bereit.
  * Alle 32 bestehenden ES6-Module (`modal.js`, `forms.js`, `theme.js`, `tickets.js`, `procurement.js`, `procurement_blueprint_designer.js`, `smart_search.js`, `topbar.js` etc.) migrieren ihre hartcodierten deutschen Dialog-, Toast-, Validierungs- und Statusmeldungen schrittweise auf `t('...')`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth, RBAC & Revisor-Isolation:** `POST /locale` validiert CSRF-Token, prüft gegen `enabled_locales` und verhindert Open Redirects auf `return_to` (strikt relative interne Pfade ohne `//`, CWE-601). Im Demo-Modus (`APP_DEMO_MODE=true`) und für `revisor` erfolgen keinerlei Datenbank-Schreibzugriffe auf geschützte Konten; `RevisorReadOnlyMiddleware` erlaubt explizit nur die reine Darstellungs-Route `POST /locale` (Cookie/Session).
- [x] **Path-Traversal-Schutz & Striktes Whitelisting:** `LocaleRegistry` und `GET /i18n/{locale}.js` akzeptieren ausschließlich Codes nach `/^[a-z]{2}(-[A-Z]{2})?$/`, prüfen gegen bekannte `manifest.php`-Dateien und erzwingen `realpath()`-Containment auf `BASE_PATH . '/lang'`.
- [x] **XSS & Strikte CSP (`script-src 'self'`):** Null Inline-`<script>`-Tags in Views. Übersetzte Strings in HTML-Views werden konsequent über `_e()` (bzw. `e(__())`) escaped; `GET /i18n/{locale}.js` serialisiert Werte sicher via `json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)` und sendet `X-Content-Type-Options: nosniff`.
- [x] **Vertrauliche Service-Center & 4AP:** Die Sprach-Konfiguration (`/admin/settings?tab=system`) erfordert `system.settings` und erzeugt einen lückenlosen `audit_logs`-Eintrag. E-Mail-Templates respektieren weiterhin bestehende Service-Center-Grenzen und Pflichtmail-Schutz (`auth.password_reset` nicht deaktivierbar).
- [x] **Datenschutz (DSGVO):** Der Cookie `serviceanker_locale` ist rein technisch erforderlich (Funktionscookie analog `serviceanker_theme`, kein Tracking, keine Weitergabe an Dritte, `SameSite=Lax`, `Secure` bei HTTPS). `audit_logs` bleiben Append-Only und speichern keine sensiblen Daten.

---

## 8. Inkrementeller Umsetzungsplan (Meilensteine 1–4)

Alle vier Meilensteine wurden inkrementell umgesetzt und jeweils vollständig über **`php bin/verify_docs.php && php bin/test.php`** verifiziert. Mit Abschluss von Meilenstein 4 sind Deutsch (`de`) und Englisch (`en`, `strict => true`) im Produktivstandard (`['de', 'en']`) aktiviert.

| Meilenstein | Umfang | Zielzustand |
| :--- | :--- | :--- |
| **M1 – i18n-Fundament & Infrastruktur** *(✅ Abgeschlossen)* | `LocaleRegistry`, `LocaleContext`, `Translator`, `LocaleFormatter`, `LocaleService`, `LocaleMiddleware`, `LocaleController` (`POST /locale`, `GET /i18n/{locale}.js`), `modules/i18n.js`, Migration `072` (MySQL/PgSQL/SQLSRV), Admin-Settings-Sektion (`tab=system`), alle Sprach-Umschalter (Dropdown, Profil, Gast, Demo-Banner), alle **94 Backed Enums**, Basis-Layouts, Navigation, Auth-/Login-/Fehler-/Wartungsseiten, CI-Prüfung #13 in `bin/verify_docs.php` & `tests/I18nIntegrityTest.php`. | Vollständige, getestete i18n-Infrastruktur; Auth, Layout, Navigation und alle Enums zweisprachig; CI-Qualitätsprüfung aktiv. |
| **M2 – Kernmodule (Portal & Service Desk)** *(✅ Abgeschlossen)* | Dashboard, Self-Service-Portal, Ticket-Management (Incidents & Service Requests inkl. SLA-Formatierung), Service-Katalog, Self-Service-Aufträge, Wissensdatenbank (KB), Statusseite, CSAT-Feedback, Globale Suche (Spotlight), Profil & Sub-Pages (MFA, Benachrichtigungen, Stellvertreter) sowie zugehörige Controller, Services (Flash-/API-Meldungen, Demo-Rollen) und JS-Module (`topbar.js`, `portal_profile.js`, `smart_search.js`, `deflection.js`, `catalog.js`, `tickets.js`, `ticket_actions.js`, `forms.js`, `sidebar.js`, `searchable_select.js`, `ticket-ai-assistant.js`). | Komplettes Melder- und Standard-Service-Desk-Erlebnis auf Deutsch & Englisch nutzbar. |
| **M3 – Spezialisierte ITIL- & Governance-Module** *(✅ Abgeschlossen)* | Change Management & Change-Kalender (`changes`), Problem Management & RCA sowie Major Incident Management & War-Room (`problems`), CMDB & SACM inkl. Topologie, Drift & i-doit sowie SAM (Verträge & Lizenzen, `cmdb`), IRM/IGA (`irm`), Anwendungsbeschaffung inkl. Dossier, Gates, Blueprint-Designer, Test-QS & Reporting (`procurement`), Reporting, CSAT, Audit-Log & Revisor-Cockpit (`reports`) sowie alle zugehörigen M3-JS-Module (`major_incidents.js`, `cmdb_assets.js`, `irm.js`, `procurement.js`, `procurement_email.js`, `procurement_blueprint_designer.js`). | Alle fachlichen ITSM-/ESM-/Governance-Module vollständig lokalisiert. |
| **M4 – Admin, E-Mails, PDF, KI, Seeder & Go-Live `en`** *(✅ Abgeschlossen)* | Gesamter Administrationsbereich (`admin`, `admin_templates`, `admin_settings`), 17 System-E-Mail-Vorlagen (`emails`, 4-stufige Kaskade in `EmailTemplateService`, Editor-Sprachwahl & Empfängersprache bei allen 8 Versand-Aufrufern), PDF-Compliance-Dossiers, Entsorgungsnachweise & CSV-/Report-Exporte (`pdf`), 6 KI-Tasks (`ai` + `{{language}}`), sprachabhängige Seeder (`DatabaseSeeder`, `IrmSeeder`, `--locale=de|en`) & Setup-Skripte (`deploy.sh`, `deploy.ps1`, `cli/setup_baremetal.php`), alle verbleibenden 9 Admin-/Frontend-JS-Module (`js.php`) sowie die 5 Basis-Controller. | Freischaltung von `en` als Standard-Sprachoption (`['de', 'en']`, `strict => true` im CI-Gate); 100 % zweisprachige Anwendung inkl. Neuinstallation & Live-Demo. |

*(Meilenstein 5 – Mehrsprachige In-App-Dokumentation & zweisprachige Projekt-Website – ist eigenständig in [`075-multilingual-documentation-and-website.md`](075-multilingual-documentation-and-website.md) spezifiziert.)*

---

## 9. Qualitätssicherung, Abnahmekriterien & Testfälle

* **Automatisierte Prüfung #13 in `bin/verify_docs.php` & `tests/Unit/I18nIntegrityTest.php`:**
  * 100 % Schlüssel-Parität (keine fehlenden oder verwaisten Keys) zwischen Referenzsprache `de` und allen `strict => true`-Sprachen (`en`).
  * Identische Platzhalter-Mengen (`{name}`) zwischen Referenz und Übersetzung.
  * Syntaktische Gültigkeit aller ICU-`MessageFormatter`-Muster.
  * Keine leeren Übersetzungswerte in `strict`-Sprachen.
  * Erweiterung der bestehenden „Du“-Tonalitätsprüfung (`Ihnen`, `Ihre`, ...) aus `gui_guidelines.md` auf alle Dateien unter `lang/de/*.php`.
  * Automatisierter Abdeckungsbericht für optionale Community-Sprachen (`strict => false`).
* **Dokumentations- & Regelwerk-Updates:**
  * Aktualisierung von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md`, `docs/USER_MANUAL.md`, `docs/gui_guidelines.md`, `AGENTS.md`, `GEMINI.md` und `CONTRIBUTING.md` (Translation-as-Code-Leitfaden für weitere Sprachen).
* **Abnahmekriterien:**
  - [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen und Sprachdateien.
  - [x] Keine Superglobals außerhalb der Controller-/Request-Schicht.
  - [x] Migration `072` identisch und fehlerfrei für MySQL, PostgreSQL und MS SQL Server lauffähig.
  - [x] Jede schreibende Änderung (`updateSettings`, `updateUserLocale`, E-Mail-Vorlage pro Locale) erzeugt atomar einen `audit_logs`-Eintrag.
  - [x] Unit-/Integrationstests (`I18nIntegrityTest`, `LocaleAndTranslatorTest`, `EmailTemplateServiceTest`, `DemoModeTest`, `BareMetalSetupServiceTest`, `SelectiveSeedingTest` u. v. m.) erfolgreich.
  - [x] `php bin/verify_docs.php` (`Alle 13 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) vollständig bestanden.
