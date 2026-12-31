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
14. Führen `php bin/verify_docs.php` (`[ERFOLG] Alle 15 Prüfungen bestanden!`, inkl. zweisprachiger MkDocs-Link- & TOC-Anker-Verifikation über `website/prepare_docs.py --check`) und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler aus?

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
- **XSS, CSRF, CSP, Uploads & Link-Sicherheit:** Jede HTML-Ausgabe wird über `e($value)` escaped, HTML-Sanitizing erfolgt als HTML5-Allowlist-Post-Sanitizer (kein Regex-Pre-Filter), dynamische `href`-URLs nutzen `safe_href($url)` (blockiert auch `/\`/`/%5c`), JS-Escaping maskiert auch `'`; keine zustandsändernden `GET`-Routen; Uploads laufen über `$request->file()` mit Extension-/Magic-Byte-Allowlist (`finfo`) vor Disk-Write (`0750`/`0640`); die CSP nutzt striktes `script-src 'self'` ohne `'unsafe-inline'` und `frame-ancestors 'none'` (Apache per `Header setifempty` zum Schutz von `CSP: sandbox`).
- **Fail-Closed Auth, RBAC, 4AP, Sessions & Vertraulichkeit:** Verbindliche Umsetzung von [`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md) – keine `user_id = 1`-/`?: 1`- oder `ADMIN`-Fallbacks; Admin-Wildcard und 4AP-Sonderrechte gelten strikt nur für `$user->isSystemAdmin()` (`role_slug === 'admin'`), niemals für `base_role === 'admin'`; serverseitige Idle-/Absolute-Session-Timeouts, atomares Login-/MFA-Lockout-Inkrement (`UserRepository::incrementFailedLoginAttempt()`), fail-closed DB-Sync vor `RevisorReadOnlyMiddleware`, Rate-Limiting (`App\Core\RateLimiter`) auf Auth-, öffentlichen und KI-/API-Key-Endpunkten, Header-only API-Keys und Maskierung/Bereinigung sensibler Einmal-Tokens in `mail_queue`. Vertrauliche Service-Center (`allowedServiceCenterIds`) werden zentral im Service-/Repository-Layer (inkl. beidseitiger Prüfung bei Cross-Entity-Links, Fail-Closed im `catch` und Provenienz-Spalte `service_center_users.source` gegen Sync-Überschreibung) isoliert; im 4-Augen-Prinzip gelten Selbst- **und** Begünstigter-Ausschluss (`reviewerUserId !== targetUserId`), Freigeber-Privilegienparität (inkl. voller Teilmengen-Parität bei delegiertem `role.manage`), Post-Approval-Schreibschutz (CAB-genehmigte Changes, referenzierte IRM-Snapshots), atomare `status = 'pending'`-Updates (`ConflictException`) sowie dynamische DB-4AP-Prüfung (`RoleService::isRolePrivileged()`) für LDAP/SCIM/OIDC.
- **Zentrale Sicherheits-Helper, Secrets-at-Rest, SSRF, Parser-Limits & Infrastruktur:** Alle ausgehenden Verbindungen (HTTP/cURL, IMAP, SMTP, LDAP, DB-Migration) nutzen zwingend `App\Core\UrlSafetyValidator` (inkl. DNS-Auflösung, `execCurlBounded()`, Same-Origin-Grenzen für Feed-Discovery/Pagination, ohne `file_get_contents()`-HTTP-Fallbacks und ohne **Credential-Rebinding** bei Ziel-/Pfad-/CA-/TLS-Änderung), persistente Secrets und sensible Flow-Cookies (`OIDC_TX`) werden via `Crypto::encrypt()` verschlüsselt (strikter Fail-Closed-Abbruch über `resolveSecretTokenOrFail()`/`resolveApiKeyOrFail()` ohne `decrypt() ?? $raw`), zweckgebundene Hashes/HMACs nutzen `Crypto::derivePurposeKey()`, Ingest-/Import-Endpunkte erzwingen `Request::MAX_JSON_BODY_BYTES`, Streaming-ZIP (`getStreamIndex`), kumulatives PDF-Stream-Budget, `JsonParser`-Tiefe-/Zeilenlimits sowie `CsvParser`/`CsvSafetyHelper` (`escape: ''`), CLI-Skripte (`cli/`, `bin/`) nutzen `App\Core\CliGuard::assertCli()` sowie Symlink-Schutz (`is_link` + `xb`/`rename()`), Proxy-IPs/Redirect-Hosts nutzen `TRUSTED_PROXIES`/`TRUSTED_HOSTS` und Deployment-/CI-/Container-Skripte halten `root:root`-Entrypoints, `no-new-privileges`, `${APP_BIND_IP:-127.0.0.1}`, 40-stellige GitHub-Actions-SHA-Pins (`permissions: {}`), HTTPS-Default (`--proto`), `MYSQL_PWD`/Stdin sowie `0600`-Secrets ein. Außerhalb expliziter Dev-/Test-Modi (`local`, `dev`, `development`, `testing`) arbeiten `Crypto`, `Database`, Entrypoint, Seeder und HTTPS-Redirects strikt fail-closed.
- **Multi-DBMS-Portabilität & PDO-Kompatibilität:** Alle Abfragen müssen über MySQL/MariaDB, PostgreSQL und MS SQL Server (`App\Core\QueryNormalizer`) sowie SQLite lauffähig sein. Dialekt-Lock-ins (`ON DUPLICATE KEY UPDATE`, `INSERT IGNORE`, `JSON_EXTRACT`, `DATE_ADD`/`DATE_SUB`, `TIMESTAMPDIFF`, `IF(c,a,b)`, `NOW()`, nacktes `CURRENT_DATE` ohne `()`), mehrfach verwendete benannte PDO-Parameter pro Query (inkompatibel mit `ATTR_EMULATE_PREPARES=false`) sowie ungesicherte dynamische Spaltennamen (stets Spalten-Allowlist) und ungeclampte `LIMIT`-Werte sind verboten; `LIKE`-Suchen nutzen portables `ESCAPE '!'` (Maskierung von `!`, `%`, `_`). Schema-Änderungen müssen synchron für `database/migrations/`, `pgsql/` und `sqlsrv/` (ohne Multiple-Cascade-Paths / Msg 1785) gepflegt sowie in `DatabaseMigrationService::TRANSFER_ORDER` berücksichtigt werden.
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
- **Keine Inline-Skripte oder -Styles, JS-Syntax & Cookies:** Null `<script>`-Tags, Null `<style>`-Tags und Null Inline-Event-Handler (`onclick=`, `onchange=`, `onsubmit=`, `oninput=` etc.) in PHP-Views; Interaktionen gehören in ES6-Module unter `public/assets/js/modules/` (verpflichtender `node --check`-Syntax-Check) oder deklarative `data-*`-Attribute (`forms.js`, `modal.js`); clientseitige UI-Cookies setzen bei HTTPS bedingt `; Secure`.
- **Keine `#hex`-Farbliterale:** Außerhalb von `:root` in `public/assets/css/main.css` sind direkte Hex-Farben verboten; ausschließlich CSS-Variablen (`var(--primary)`, `var(--bg-surface)` etc.) nutzen.
- **Kein Bootstrap & konsistente ServiceAnker-Utilities:** Keine Bootstrap-Utility- oder Farbklassen (`d-none`, `d-flex`, `d-block`, `flex-wrap`, `align-items-*`, `justify-content-*`, `gap-0..5`, `m*-0..5`, `p*-0..5`, `fw-*`, `font-weight-bold`, `fs-1..6`, `small`, `h1..h6`, `row`, `col-*`, `badge-secondary`, `btn-warning/info/success`) in Views, JS oder CSS; stattdessen ausschließlich das in `public/assets/css/main.css` definierte ServiceAnker-Utility-Set (`.mb-none/.mb-xs..xl`, `.mt-*`, `.p-none`, `.flex-row/.flex-between/.flex-end/.inline-cluster`, `.items-*`, `.gap-xs..lg`, `.is-hidden/.is-block/.is-inline`, `.text-xs/.text-sm/.text-bold`, `.form-hint` – jede genutzte Utility muss im CSS existieren, CI-geprüft). Reguläre ServiceAnker-Komponenten (`.card`, `.btn-sm`, `.form-control-sm`, `.table-sm`, `.text-muted/danger/success/warning/primary/info/center/mono`) bleiben verbindlich. Maximal **ein `.btn-primary`** pro Formular/Arbeitsbereich; Badges niemals nackt (`class="badge"`), sondern mit semantischer Modifikatorklasse (`.badge-info`, `.badge-neutral`, `.badge-success` etc.).
- **Keine Emojis, Unicode-Pfeile oder native Dialoge:** Ausschließlich `svg_icon('...')` mit in `App\Core\IconHelper` registrierten Icons sowie `data-confirm` bzw. `modal.js` (`confirm`, `alert`, `prompt`, `toast`) verwenden.
- **Einheitliches Toast-Benachrichtigungssystem & flächendeckender Scroll-Erhalt (F-111, F-130):** Alle transienten Aktions-Meldungen (Erfolg, Info, Warnung, Fehler) müssen zwingend über `Session::flash()` (serverseitig, automatisch als Toast über `views/partials/flash_messages.php`) oder `ServiceAnker.toast` / `toast()` aus `modal.js` (clientseitig) ausgespielt werden – niemals über eigene `.flash-stack`-Banner in Views, `Session::getFlash('success'|'error'|'warning'|'info')`, `Session::setFlash()` oder manuelle `.sa-toast`-DOM-Knoten außerhalb von `modal.js`. Wo sinnvoll und möglich, ist stets automatische Scroll-Wiederherstellung einzusetzen: bei jedem programmatischen `window.location.reload()` zuvor `ServiceAnker.preserveScroll()` aufrufen (CI-geprüft über alle JS-Dateien), neue dauerhafte Scroll-Container mit `data-scroll-container="<key>"` (seitenintern) oder `data-scroll-persist="<key>"` (seitenübergreifende Navigation) versehen und nach dynamischem Layout-/DOM-Aufbau `ServiceAnker.reapplyPreservedScroll()` aufrufen.
- **Typografie, Sprache & Logikfreiheit:** Kein `<h1>` in `layouts/app`-Views, keine `<p>`/`<small>`-Untertitel in `.card-header`, keine permanenten erklärenden `.alert-info`-Boxen, keine `Service`-/`Repository`-Aufrufe in Views, konsequente informelle **„Du“-Ansprache** (kein formelles `Sie/Ihnen/Ihr`) und deutsche Leitbegriffe mit Fachbegriffen in Klammern.
- **Internationalisierung (i18n, F-074):** Keine neuen hartcodierten UI-, Meldungs-, E-Mail-, PDF- oder JS-Strings – alle sichtbaren Texte nutzen `_e()`/`__()`/`Translator::trans()` bzw. `t()` aus `public/assets/js/modules/i18n.js` sowie `format_date()`/`format_datetime()`/`format_number()`. Neue Keys müssen synchron in `lang/de/` und `lang/en/` mit 100 % Schlüssel-/Platzhalter-Parität und valider ICU-Syntax gepflegt werden (CI-Prüfung #13 in `php bin/verify_docs.php`).
