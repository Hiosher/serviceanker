# Mitwirken an ServiceAnker (Contributing Guide)

Schön, dass du dich an **ServiceAnker** beteiligen möchtest! Dieses Dokument beschreibt den Ablauf, die Qualitätsstandards und die rechtlichen Rahmenbedingungen (DCO) für Beiträge aus der Community.

Mit jeder Beteiligung in diesem Repository erkennst du unseren [Verhaltenskodex](CODE_OF_CONDUCT.md) an.

---

## 1. Wie kannst du beitragen?

- **Fehler melden (Bug Reports):** Nutze das [Bug-Report-Template](.github/ISSUE_TEMPLATE/bug_report.yml) und gib möglichst genaue Reproduktionsschritte, PHP-Version, Datenbank-Treiber (`mysql`, `pgsql`, `sqlsrv`) und Einsatzart (Docker / Bare-Metal) an.
- **Sicherheitslücken melden:** Bitte melde vermutete Schwachstellen **niemals** in öffentlichen Issues oder Pull Requests, sondern ausschließlich vertraulich gemäß [`SECURITY.md`](SECURITY.md) über GitHub Private Vulnerability Reporting.
- **Bugfixes & Dokumentationsverbesserungen:** Kleinere Fehlerbehebungen, Tests und Doku-Korrekturen kannst du direkt als Pull Request einreichen.
- **Neue Features & Architektur-Änderungen:** Eröffne bitte **zuerst ein Feature-Issue** ([Feature-Template](.github/ISSUE_TEMPLATE/feature_request.yml)), um Umfang, Architektur-Passung und Multi-DBMS-Auswirkungen abzustimmen, bevor du umfangreichen Code schreibst. So vermeiden wir doppelte Arbeit oder PRs, die nicht zur Architektur passen.

---

## 2. Lizenz & Developer Certificate of Origin (DCO)

ServiceAnker steht unter der **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** – siehe [`LICENSE`](LICENSE). Alle eingereichten Beiträge werden unter derselben Lizenz veröffentlicht.

Für alle Pull Requests gilt das **Developer Certificate of Origin (DCO 1.1)**: Jeder Commit muss eine `Signed-off-by`-Zeile enthalten, mit der du bestätigst, dass du den Beitrag selbst erstellt hast bzw. berechtigt bist, ihn unter `AGPL-3.0-or-later` beizusteuern.

```bash
# Commit direkt mit DCO-Signatur erstellen:
git commit -s -m "fix(sla): Feiertagsberechnung bei Jahreswechsel korrigieren"
```

Wenn du das `-s` vergessen hast, kannst du es vor dem Push nachtragen:

```bash
# Letzten Commit nachsignieren:
git commit --amend --no-edit -s

# Mehrere Commits im Feature-Branch nachsignieren:
git rebase --signoff main
```

Die Einhaltung des DCO wird für jeden Pull Request automatisch über den GitHub-Actions-Workflow [`.github/workflows/dco-check.yml`](.github/workflows/dco-check.yml) geprüft.

---

## 3. Entwicklungs- & Architekturstandards

ServiceAnker verfolgt eine strenge **Zero-Dependency-** und **Documentation-as-Code**-Architektur. Bitte lies vor größeren Änderungen diese verbindlichen Leitlinien:

- **[`AGENTS.md`](AGENTS.md):** Kompakte Übersicht aller Architektur-, Code-, Doku- und Frontend-Regeln (gilt für Menschen wie für KI-Coding-Assistenten).
- **[`docs/architecture_decisions.md`](docs/architecture_decisions.md):** Die 15 verbindlichen Architecture Decision Records (Strict Types, `readonly`-DTOs, PHP-Enums, Trennung Model/Repository/Service, Audit-Trail-Zwang, UTC-Zeitmodell).
- **[`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md):** Verbindliche Sicherheitsinvarianten (Fail-Closed Auth/RBAC, 4-Augen-Prinzip, `UrlSafetyValidator`, `Crypto`, `CsvSafetyHelper`, `CliGuard`, strikte CSP).
- **[`docs/gui_guidelines.md`](docs/gui_guidelines.md):** Frontend-Richtlinien (keine Inline-`<script>`/`<style>`/`on*=`, keine `#hex`-Farben außerhalb `:root`, kein Bootstrap, ausschließlich `svg_icon()`, informelle „Du“-Ansprache).
- **[`docs/ai_guidelines.md`](docs/ai_guidelines.md):** Die 6 Leitplanken für KI-/LLM-Funktionen (Human-in-the-Loop, Draft-Doktrin, Prompt-Isolation, Ollama-First).

### Wichtige Praxis-Punkte im Überblick
- **Zero-Dependency Core:** Keine externen Composer-, npm- oder CDN-Abhängigkeiten einführen.
- **Multi-DBMS-Portabilität:** Neue SQL-Abfragen und Migrationen müssen für **MySQL/MariaDB**, **PostgreSQL** (`database/migrations/pgsql/`), **MS SQL Server** (`database/migrations/sqlsrv/`) sowie SQLite-Tests funktionieren (`App\Core\QueryNormalizer`, keine mehrfach verwendeten benannten PDO-Parameter pro Query).
- **Konzeptions-, Synchronisations- & Changelog-Pflicht:** Neue funktionale Features werden anhand von [`docs/features/_template.md`](docs/features/_template.md) spezifiziert und in [`docs/roadmap.md`](docs/roadmap.md) gepflegt. Änderungen an Services, Controllern, Migrationen, Seedern, CLI-Skripten, Berechtigungen oder `.env.example` erfordern eine synchrone Aktualisierung der entsprechenden Dokumente (`docs/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md`, `docs/USER_MANUAL.md`, `docs/PERMISSIONS.md`) sowie einen knappen Eintrag in [`CHANGELOG.md`](CHANGELOG.md) unter `## [Unreleased]` (Keep a Changelog).
- **Einsatz von KI-Assistenten:** Die Nutzung von KI-Werkzeugen bei der Entwicklung ist willkommen, sofern die Regeln in [`AGENTS.md`](AGENTS.md) eingehalten werden und du jede geänderte Zeile selbst verstanden, geprüft und getestet hast.

---

## 4. Lokales Setup & Pflicht-Prüfungen vor jedem PR

1. Repository forken und klonen:
   ```bash
   git clone https://github.com/<dein-user>/serviceanker.git
   cd serviceanker
   ```
2. Git-Hooks aktivieren (prüft Dokumentation bereits beim Commit):
   ```bash
   git config core.hooksPath .githooks
   ```
3. Entwicklungsbranch anlegen:
   ```bash
   git checkout -b fix/mein-thema
   ```
4. Vor dem Öffnen des Pull Requests **immer** lokal prüfen:
   ```bash
   # Bei neuen, umbenannten oder gelöschten Dateien:
   php bin/generate_folder_tree.php

   # Bei Release-Versionsänderungen (VERSION <-> verwaltete DE/EN-Dokumente):
   php bin/sync_doc_version.php --check

   # Alle 15 Dokumentations-, GUI-, Security-, i18n-, Header-/Versions- & MkDocs-Anker-Prüfungen:
   php bin/verify_docs.php

   # Gesamte Unit- & Security-Testsuite:
   php bin/test.php
   ```

Ein Pull Request ist erst merge-bereit, wenn `php bin/verify_docs.php` mit `[ERFOLG] Alle 15 Prüfungen bestanden!` und `php bin/test.php` mit `Fehlgeschlagen: 0` sowie der DCO-Check grün durchlaufen.

---

## 5. Neue Sprachen beisteuern (Translation-as-Code)

ServiceAnker unterstützt Deutsch (`de`) und Englisch (`en`) als First-Party-Sprachen (`strict => true`) und erlaubt das Hinzufügen weiterer Community-Sprachpakete **ohne Änderungen am PHP-Core**:

1. **Neues Sprachverzeichnis anlegen:** Erstelle ein Verzeichnis unter `lang/<locale>/` (strikte Code-Syntax `/^[a-z]{2}(-[A-Z]{2})?$/`, z. B. `lang/fr/`, `lang/es/`, `lang/nl/`, `lang/pl/`).
2. **`manifest.php` definieren:** Kopiere `lang/en/manifest.php` als Vorlage und setze für Community-Sprachen `strict => false` sowie `fallback_chain => ['en', 'de']`:
   ```php
   <?php
   declare(strict_types=1);

   return [
       'code'                    => 'fr',
       'native_name'             => 'Français',
       'english_name'            => 'French',
       'direction'               => 'ltr',
       'intl_locale'             => 'fr_FR',
       'date_format'             => 'd/m/Y',
       'datetime_format'         => 'd/m/Y H:i',
       'datetime_seconds_format' => 'd/m/Y H:i:s',
       'time_format'             => 'H:i',
       'fallback_chain'          => ['en', 'de'],
       'strict'                  => false,
   ];
   ```
   Dadurch fallen noch nicht übersetzte Schlüssel automatisch auf Englisch (und erst danach auf Deutsch) zurück, ohne das strenge CI-Paritäts-Gate zu blockieren.
3. **Domain-Dateien übersetzen:** Kopiere die gewünschten Domain-Dateien aus `lang/en/*.php` nach `lang/<locale>/` (beginnend mit `common.php`, `auth.php`, `navigation.php`, `enums.php`, `portal.php`, `tickets.php`, `js.php`).
    - Jede PHP-Datei muss mit `declare(strict_types=1);` beginnen.
    - Behalte alle benannten Platzhalter (`{name}`, `{count}`, `{#block}...{/block}`, `{{language}}`) exakt bei.
    - Verwende für Pluralformen gültige ICU-Muster (`{count, plural, one {# …} other {# …}}`) und **keine** HTML-Entities (`&amp;`, `&uuml;` etc. – das Escaping erfolgt automatisch durch `_e()`).
4. **Prüfen & einreichen:** Führe `php bin/generate_folder_tree.php && php bin/verify_docs.php && php bin/test.php` aus. Prüfung #13 validiert Platzhalter, ICU-Syntax und gibt automatisch den prozentualen Übersetzungs-Abdeckungsgrad für das neue Sprachpaket aus. Reiche den Pull Request anschließend DCO-signiert (`git commit -s`) ein.

---

## 6. Versionierung, Public API & Release-Policy (SemVer 2.0.0)

ServiceAnker folgt **Semantic Versioning 2.0.0** (`MAJOR.MINOR.PATCH`, optional `-prerelease`/`+build`, ohne führende Nullen) und **Keep a Changelog 1.1.0**. Die vollständige Spezifikation steht in [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md) (Abschnitt 12.3).

### Was zählt als „Public API“?
- **Stabilitätsgarantiert (Public API):** Externe Maschinen-APIs (`/api/v1/*`, `/api/scim/*`, `/api/cmdb/external/webhook`), dokumentierte CLI-Kommandos (`bin/worker.php`, `cli/*.php`, `bin/*.php`), dokumentierte `.env.example`-Variablen, dokumentierte Docker-Compose-Defaults sowie dokumentierte PHP-/DBMS-Mindestversionen.
- **Intern (keine Major-Pflicht):** Interne PHP-Klassen, Services, Repositories, DTOs, Enums, HTML-Views, CSS-Utilities/Design-Tokens, interne ES6-Module, sessiongebundene Web-UI-AJAX-Endpunkte und additive SQL-Migrationen.

### Regeln für Pull Requests & Releases
- **`PATCH` (`X.Y.(Z+1)`):** Nur rückwärtskompatible Bugfixes, Performance-Fixes und nicht-brechende Sicherheits-Fixes.
- **`MINOR` (`X.(Y+1).0`):** Rückwärtskompatible Features, optionale API-/`.env`-Erweiterungen sowie Deprecation-Ankündigungen (`### Veraltet`).
- **`MAJOR` (`(X+1).0.0`):** Reguläre Breaking Changes an der Public API – stets erst nach **mindestens 1 Minor-Release Deprecation-Frist**.
- **Notfall-Security-Ausnahme:** Ausschließlich bei akuten Sicherheitslücken darf ein Breaking Fix direkt in einem Minor-/Patch-Release erfolgen und **muss** im Changelog als `**BREAKING CHANGE (Security):**` mit Migrationshinweis dokumentiert werden.
- **Changelog-Format:** Verwende in [`CHANGELOG.md`](CHANGELOG.md) unter `## [Unreleased]` ausschließlich die kanonischen Kategorien `### Hinzugefügt`, `### Geändert`, `### Veraltet`, `### Entfernt`, `### Behoben`, `### Gehärtet` (bzw. `### Sicherheit`) und pflege bei Releases die Vergleichslinks am Dateiende (automatisch geprüft in `php bin/verify_docs.php`).
