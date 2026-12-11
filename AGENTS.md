# ServiceAnker – Richtlinien für KI-Agenten & Entwickler

Dieses Projekt folgt strikten Architektur-, Code- und Dokumentationsprinzipien. Jeder Agent (Antigravity, Gemini etc.) und Entwickler ist verpflichtet, folgende Regeln strikt einzuhalten.

---

## 1. Documentation-as-Code & Synchronisationspflicht (PFLICHT)

**Die Dokumentation ist integraler Bestandteil des Codes.**

> **Goldene Regel:**  
> Bei **JEDER** Änderung oder Ergänzung von:
> - Services (`app/Services/`)
> - Controllern & Routen (`app/Controllers/`, `app/Config/routes.php`)
> - Modellen & Repositories (`app/Models/`, `app/Repositories/`)
> - Datenbank-Migrationen & Seeder (`database/migrations/`, `database/seeds/`)
> - CLI-Workern & Cronjobs (`cli/`, `bin/`)
> - Konfigurationsparametern & Umgebungsvariablen (`.env.example`)
> 
> **MUSS** im selben Arbeitsgang die technische Gesamtdokumentation in [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md), bei administrativen Funktionen das Administrator-Handbuch in [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md), bei Fach-, Bearbeiter- und Endanwenderfunktionen das Benutzer-Handbuch in [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md) und den modularen Rollen-Handbüchern (`docs/user_manual/`), bei neuen oder geänderten Berechtigungen die Berechtigungsreferenz in [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md), die relevanten Feature-Dokumente (`docs/features/`) und die Roadmap ([`docs/roadmap.md`](docs/roadmap.md)) sowie der Änderungsverlauf in [`CHANGELOG.md`](CHANGELOG.md) unter `## [Unreleased]` aktualisiert werden!

### Changelog-Pflicht (`CHANGELOG.md`, PFLICHT):
- Jede wesentliche Code-, Seeding-, Migrations-, CLI-, Sicherheits-, UI- oder Konfigurationsänderung **MUSS** im selben Arbeitsgang in [`CHANGELOG.md`](CHANGELOG.md) unter `## [Unreleased]` in der passenden *Keep-a-Changelog*-Kategorie (`### Hinzugefügt`, `### Geändert`, `### Behoben`, `### Gehärtet`, `### Entfernt`) dokumentiert werden.
- Der Abschnitt `## [Unreleased]` muss dauerhaft am Dateianfang von `CHANGELOG.md` erhalten bleiben (bei einem Release werden die Einträge in `## [X.Y.Z] – YYYY-MM-DD` verschoben und ein neuer leerer `## [Unreleased]`-Abschnitt beibehalten).

### Konzeptions- & Roadmap-Pflicht für neue Features (PFLICHT):
Jedes neue funktionale Feature **MUSS**:
1. **Vor Beginn der Programmierung** anhand der Vorlage [`docs/features/_template.md`](docs/features/_template.md) unter `docs/features/XXX-feature-name.md` (mit nächster fortlaufender dreistelliger Nummerierung) konzipiert und spezifiziert werden.
2. **Sofort in [`docs/roadmap.md`](docs/roadmap.md)** eingetragen werden (zunächst unter *„2. Geplante funktionale Erweiterungen“* mit Status `📝 Konzeption / Geplant`, während der Entwicklung `🚧 In Umsetzung`).
3. **Nach Fertigstellung** in `docs/roadmap.md` in die Tabelle *„5. Abgeschlossene Erweiterungen“* mit Status `✅ Abgeschlossen` überführt und im Feature-Dokument als abgeschlossen markiert werden.

### Pflicht-Check vor Abschluss jedes Tasks:
1. Wurden neue Klassen in der Service-Tabelle in `docs/TECHNICAL_DOCUMENTATION.md` erfasst?
2. Wurden neue SQL-Migrationen in der Migrationstabelle erfasst?
3. Wurden neue CLI-Skripte oder Cronjobs erfasst?
4. Wurden neue `.env.example`-Variablen in der Konfigurationstabelle beschrieben?
5. Wurden neue oder geänderte Admin-Funktionen/Controller in `docs/ADMIN_MANUAL.md` beschrieben?
6. Wurden neue oder geänderte Endanwender-/Bearbeiterfunktionen in `docs/USER_MANUAL.md` beschrieben?
7. Sind alle Benutzer- und Admin-Handbücher (`docs/USER_MANUAL.md`, `docs/user_manual/*.md`, `docs/modules/user/*.md`, `docs/ADMIN_MANUAL.md`, `docs/modules/admin/*.md`) frei von internen Entwicklungs-IDs (`F-0XX`, `ADR-0XX`, `features/XXX-...`)? *(Diese gehören ausschließlich in die Entwickler-Dokumentation wie `TECHNICAL_DOCUMENTATION.md`, `PERMISSIONS.md`, `roadmap.md` und `features/*.md`.)*
8. Wurden neue Features per `docs/features/_template.md` erfasst und in `docs/roadmap.md` eingetragen?
9. Wurden neue oder geänderte RBAC-Berechtigungen in `docs/PERMISSIONS.md` dokumentiert?
10. Wurde die Verzeichnisstruktur synchronisiert (`php bin/generate_folder_tree.php`)?
11. Halten alle geänderten oder neuen Views, CSS- und JS-Dateien strikt [`docs/gui_guidelines.md`](docs/gui_guidelines.md) sowie alle Code- und Konfigurationsänderungen [`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md) ein (keine `<script>`/`<style>`/`on*=` in Views, dynamische Links via `safe_href()`, keine `#hex`-Farben außerhalb `:root`, keine Emojis/Unicode-Pfeile, keine Bootstrap-Klassen, keine nativen Browser-Dialoge, keine Service-/Repository-Aufrufe in Views, informelle „Du“-Ansprache)?
12. Tragen alle verwalteten DE-/EN-Handbücher, Referenzen und Richtlinien den einheitlichen 4-Zeilen-Kopfbereich (`Version`, `Zielgruppe`/`Target Audience`, `Gültigkeitsbereich`/`Scope`, `Verwandte Dokumente`/`Related Documents`) synchron zur zentralen [`VERSION`](VERSION)-Datei (`php bin/sync_doc_version.php`) und zu `CHANGELOG.md`?
13. Wurde jede wesentliche Änderung im selben Arbeitsgang in [`CHANGELOG.md`](CHANGELOG.md) unter `## [Unreleased]` (Keep a Changelog) eingetragen?
14. Führen `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler aus?

Führe vor Abschluss immer folgende Befehle aus:
```bash
php bin/verify_docs.php && php bin/test.php
```
Schlägt eine der Prüfungen fehl, darf die Aufgabe nicht als abgeschlossen gemeldet werden.

---

## 2. Architektur- & Code-Regeln
- **Strict Types:** Jede PHP-Datei beginnt mit `declare(strict_types=1);`.
- **DTOs statt Magic Arrays:** Daten werden zwischen Controllern und Services ausschließlich über typisierte `readonly class` DTOs übergeben.
- **Enums für feste Zustände:** Alle Zustände liegen als PHP 8.2+ Backed Enums unter `App\Enums\`.
- **Dreiteilung:**
  - Models: Reine Fachdaten, kein SQL, kein PDO.
  - Repositories: Reine PDO-Persistenz, keine Geschäftslogik.
  - Services: ITIL-Geschäftslogik, Transaktionshoheit (`beginTransaction`), Events.
- **Audit-Trail Zwang:** Zustandsänderungen müssen in derselben Transaktion im `AuditLogRepository` historisiert werden.
- **XSS, CSRF, CSP & Link-Sicherheit:** Jede HTML-Ausgabe wird über `e($value)` escaped, dynamische `href`-URLs in Views nutzen `safe_href($url)`, JS-Escaping maskiert auch `'`; Formulardaten sind CSRF-geschützt und die CSP nutzt striktes `script-src 'self'` ohne `'unsafe-inline'`.
- **Fail-Closed Auth, RBAC, 4AP & Vertraulichkeit:** Verbindliche Umsetzung von [`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md) – keine `user_id = 1`- oder `ADMIN`-Fallbacks, strikte Isolation vertraulicher Service-Center (`allowedServiceCenterIds`), Selbstfreigabesperre im 4-Augen-Prinzip sowie Verbot automatischer Vergabe privilegierter Rollen über LDAP/SCIM/OIDC ohne 4AP.
- **Zentrale Sicherheits-Helper, Secrets-at-Rest & Produktions-Secrets:** Alle ausgehenden HTTP-/cURL-Verbindungen und Host-Prüfungen nutzen zwingend `App\Core\UrlSafetyValidator` (inkl. `applyCurlOptions` und strikter TLS-Prüfung ohne **Credential-Rebinding** bei Ziel-/TLS-Änderung), persistente Secrets werden via `Crypto::encrypt()` verschlüsselt und zweckgebundene Hashes über `Crypto::derivePurposeKey()` abgeleitet, alle CSV-Exporte nutzen `App\Core\CsvSafetyHelper` (`escape: ''`), CLI-Skripte (`cli/`, `bin/`) nutzen `App\Core\CliGuard::assertCli()` und Proxy-Header ausschließlich `TRUSTED_PROXIES`. Außerhalb expliziter Dev-/Test-Modi (`local`, `dev`, `development`, `testing`) verweigern `Crypto`, `Database`, Entrypoint und Seeder fehlende `APP_KEY`- oder Standard-Passwörter (`secret_password`, `root_secret`, `Password123!`) strikt (Fail-Closed).
- **Multi-DBMS-Portabilität & PDO-Kompatibilität:** Alle Abfragen müssen über MySQL/MariaDB, PostgreSQL und MS SQL Server (`App\Core\QueryNormalizer`) sowie SQLite lauffähig sein. Dialekt-Lock-ins (`ON DUPLICATE KEY UPDATE`, `INSERT IGNORE`, `JSON_EXTRACT`, `DATE_ADD`/`DATE_SUB`, `TIMESTAMPDIFF`, `IF(c,a,b)`) sowie mehrfach verwendete benannte PDO-Parameter in derselben Query (inkompatibel mit `ATTR_EMULATE_PREPARES=false`) sind verboten. Schema-Änderungen müssen synchron für `database/migrations/`, `pgsql/` und `sqlsrv/` (ohne Multiple-Cascade-Paths / Msg 1785) gepflegt sowie in `DatabaseMigrationService::TRANSFER_ORDER` berücksichtigt werden.
- **Zero-Dependency Core:** Keine Einführung externer Frameworks im Core; bestehende Container- und Router-Strukturen nutzen.
- **KI- & LLM-Entwicklung:** Neue KI-Features müssen ausnahmslos die 6 Leitplanken aus [`docs/ai_guidelines.md`](docs/ai_guidelines.md) einhalten (Human-in-the-Loop, Assistenz-Doktrin/Drafts, Prompt-Delimiter-Isolation, On-Premise/Ollama-First, Resilienz & Timeouts, Revisionssicherheit).
- **Architektur-Entscheidungen (ADR):** Bei architektonischen Grundsatzfragen sind die bestehenden Architecture Decision Records in [`docs/architecture_decisions.md`](docs/architecture_decisions.md) verbindlich.
- **Produktions-Härtung:** Sicherheitsrelevante Konfigurationen und Betriebsaspekte orientieren sich an [`docs/hardening.md`](docs/hardening.md).
- **Kommentar-Konvention („Why-Only & Architecture-Referenced“):**
  - **Kein „What“-Rauschen:** Selbsterklärender Code (Getter, einfache Delegationen, durch DTOs/Enums bereits vollständig typisierte Signaturen) wird nicht redundant kommentiert.
  - **Klassen-Docblock für Services:** Jede Service-Klasse (`app/Services/`) besitzt einen kompakten Klassen-Docblock mit fachlicher Verantwortung, Architektur-/Feature-Referenzen (`F-0XX`, `Architekturregel X`, `ai_guidelines.md`) und zentralen Invarianten.
  - **Sektions-Trenner in großen Klassen:** Klassen ab ca. 400–500 Zeilen nutzen visuelle Trenner (`// =========================================================================`) zur Gliederung logischer Domänen-Blöcke.
  - **Gezielte „Why“-Kommentare:** Inline- und Methoden-Kommentare erklären ausschließlich nicht-offensichtliche Gründe: Transaktions-/Reihenfolge-Invarianten (z. B. Events erst nach `commit()`), Security- & Mandantengrenzen (Lockout-Schutz, Vertraulichkeitssperren, PII-/Delimiter-Isolation, SSRF) sowie komplexe Algorithmen & Edge-Cases (Netto-SLA, DAG-Workflows, Optimistic Locking).

---

## 3. Verbindliche GUI- & Frontend-Richtlinien (`docs/gui_guidelines.md`)
Änderungen an Views (`views/`), CSS (`public/assets/css/`) und JS (`public/assets/js/`) werden durch `php bin/verify_docs.php` und `DocumentationIntegrityTest` automatisiert geprüft und müssen folgende Regeln strikt einhalten:
- **Keine Inline-Skripte oder -Styles:** Null `<script>`-Tags, Null `<style>`-Tags und Null Inline-Event-Handler (`onclick=`, `onchange=`, `onsubmit=`, `oninput=` etc.) in PHP-Views; Interaktionen gehören in ES6-Module unter `public/assets/js/modules/` oder deklarative `data-*`-Attribute (`forms.js`, `modal.js`).
- **Keine `#hex`-Farbliterale:** Außerhalb von `:root` in `public/assets/css/main.css` sind direkte Hex-Farben verboten; ausschließlich CSS-Variablen (`var(--primary)`, `var(--bg-surface)` etc.) nutzen.
- **Kein Bootstrap & konsistente Komponenten:** Keine Bootstrap-Klassen (`d-flex`, `row`, `col-*`, `mb-1..5`, `badge-secondary`, `btn-warning` etc.). Maximal **ein `.btn-primary`** pro Formular/Arbeitsbereich; Badges niemals nackt (`class="badge"`), sondern mit semantischer Modifikatorklasse (`.badge-info`, `.badge-neutral`, `.badge-success` etc.).
- **Keine Emojis, Unicode-Pfeile oder native Dialoge:** Ausschließlich `svg_icon('...')` mit in `App\Core\IconHelper` registrierten Icons sowie `data-confirm` bzw. `modal.js` (`confirm`, `alert`, `prompt`, `toast`) verwenden.
- **Typografie, Sprache & Logikfreiheit:** Kein `<h1>` in `layouts/app`-Views, keine `<p>`/`<small>`-Untertitel in `.card-header`, keine permanenten erklärenden `.alert-info`-Boxen, keine `Service`-/`Repository`-Aufrufe in Views, konsequente informelle **„Du“-Ansprache** (kein formelles `Sie/Ihnen/Ihr`) und deutsche Leitbegriffe mit Fachbegriffen in Klammern.
- **Internationalisierung (i18n, F-074):** Keine neuen hartcodierten UI-, Meldungs-, E-Mail-, PDF- oder JS-Strings – alle sichtbaren Texte nutzen `_e()`/`__()`/`Translator::trans()` bzw. `t()` aus `public/assets/js/modules/i18n.js` sowie `format_date()`/`format_datetime()`/`format_number()`. Neue Keys müssen synchron in `lang/de/` und `lang/en/` mit 100 % Schlüssel-/Platzhalter-Parität und valider ICU-Syntax gepflegt werden (CI-Prüfung #13 in `php bin/verify_docs.php`).
