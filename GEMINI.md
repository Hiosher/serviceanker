# ServiceAnker – Projekt- und Architekturregeln (Gemini & Antigravity)

Dieses Projekt folgt strikten Architektur-, Sicherheits- und Dokumentationsregeln:

## 1. Documentation-as-Code (Pflicht)
- Bei **JEDER** Änderung an Controllern, Services, Models, Repositories, Migrationen, CLI-Skripten oder `.env.example` **MUSS** `docs/TECHNICAL_DOCUMENTATION.md` (bei Admin-Funktionen `docs/ADMIN_MANUAL.md`, bei Endanwender-/Bearbeiterfunktionen `docs/USER_MANUAL.md` und den modularen Rollen-Handbüchern in `docs/user_manual/` sowie bei Berechtigungen `docs/PERMISSIONS.md`) im selben Arbeitsschritt aktualisiert werden.
- **Keine internen Entwicklungs-IDs in Handbüchern:** Benutzer- und Admin-Handbücher (`docs/USER_MANUAL.md`, `docs/user_manual/*.md`, `docs/modules/user/*.md`, `docs/ADMIN_MANUAL.md`, `docs/modules/admin/*.md`) dürfen keine internen Feature-/Architektur-Referenzen (`F-0XX`, `ADR-0XX`, `features/XXX-...`) enthalten; diese gehören ausschließlich in die Entwickler-Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `PERMISSIONS.md`, `roadmap.md`, `features/*.md`).
- **Konzeptions- & Roadmap-Pflicht:** Jedes neue Feature MUSS vor Implementierungsbeginn anhand der Vorlage `docs/features/_template.md` unter `docs/features/XXX-feature-name.md` spezifiziert und in `docs/roadmap.md` registriert werden (nach Fertigstellung als `✅ Abgeschlossen`).
- Führe vor Beendigung der Arbeit stets `php bin/verify_docs.php` (`Alle 13 Prüfungen bestanden!`) und `php bin/test.php` aus. Der Task ist erst abgeschlossen, wenn alle Prüfungen (inkl. GUI-, i18n- & Security-Invarianten aus `.agents/rules/security_guidelines.md`) und Unit-Tests bestanden sind.

## 2. Kernarchitektur
- **`declare(strict_types=1);`** in jeder PHP-Datei.
- **DTOs (`readonly class`)** für alle Übergaben zwischen Controllern und Services (keine untypisierten Arrays).
- **PHP 8.2+ Backed Enums** für alle Domänenzustände unter `App\Enums\`.
- **Transaktionshoheit im Service-Layer:** Transaktionen und Audit-Log-Einträge (`AuditLogRepository`) werden atomar im Service verwaltet.
- **Append-Only Revisionssicherheit:** Keine Updates oder Deletes auf `audit_logs`.
- **Output-Escaping, Fail-Closed Auth & Sicherheits-Helper:** Immer `e($val)` für HTML, `safe_href($url)` für dynamische `href`-Links und HTML-Escaping inkl. `'` in JS; strikte CSP (`script-src 'self'`), keine `user_id = 1`/`ADMIN`-Fallbacks, `allowedServiceCenterIds`-Isolation, 4AP-Selbstfreigabesperre und CLI-Guards via `App\Core\CliGuard::assertCli()` in `cli/`/`bin/`. Ausgehende HTTP-Calls laufen zwingend über `App\Core\UrlSafetyValidator` (mit TLS-Prüfung und ohne **Credential-Rebinding**), persistente Secrets über `Crypto::encrypt()`/`derivePurposeKey()`, CSV über `App\Core\CsvSafetyHelper` (`escape: ''`), Downloads mit `realpath()`-Containment + Sandbox-CSP, und `Crypto`/`Database`/Seeder arbeiten außerhalb `local|dev|development|testing` strikt fail-closed. Details regelt `.agents/rules/security_guidelines.md`.
- **Multi-DBMS-Portabilität (`QueryNormalizer`):** Kein Dialekt-Lock-in (`ON DUPLICATE KEY UPDATE`, `INSERT IGNORE`, `JSON_EXTRACT`, `DATE_ADD`/`DATE_SUB`, `TIMESTAMPDIFF`, `IF(...)`), keine doppelten benannten PDO-Parameter pro Query; Migrationen stets synchron für MySQL, `pgsql/` und `sqlsrv/` (inkl. `DatabaseMigrationService::TRANSFER_ORDER`) pflegen.
- **Kommentar-Konvention („Why-Only & Architecture-Referenced“):** Kein redundantes Kommentieren offensichtlicher Signaturen. Jede Service-Klasse (`app/Services/`) trägt einen Klassen-Docblock (Verantwortung, Feature-/ADR-Referenz, Invarianten), große Klassen (> 400 Zeilen) nutzen Sektions-Trenner (`// ===...===`), und Inline-Kommentare dokumentieren gezielt das fachliche, sicherheitsrelevante oder algorithmische **„Warum“**.

## 3. Verbindliche GUI- & Frontend-Richtlinien (`docs/gui_guidelines.md`)
- **Strikte Trennung:** Null `<script>`-Tags, Null `<style>`-Tags und Null Inline-Event-Handler (`onclick=`, `onchange=`, `onsubmit=`, `oninput=` etc.) in PHP-Views; Interaktionen über ES6-Module (`public/assets/js/modules/`) oder deklarative `data-*`-Attribute (`forms.js`, `modal.js`) lösen.
- **Design-Tokens statt `#hex`:** Keine direkten `#hex`-Farbwerte außerhalb von `:root` (`public/assets/css/main.css`); ausschließlich CSS Custom Properties verwenden.
- **Komponenten & Icons:** Keine Bootstrap-Klassen (`d-flex`, `row`, `col-*`, `badge-secondary` etc.), keine nackten `.badge`-Klassen, maximal ein `.btn-primary` pro Formular/Arbeitsbereich, kein `<h1>` in `layouts/app`-Views, keine Emojis/Unicode-Pfeile (`svg_icon('...')` aus `App\Core\IconHelper` nutzen) und keine nativen Browser-Dialoge (`alert`, `confirm`, `prompt`).
- **Tonalität, Glossar & View-Reinheit:** Konsequente informelle **„Du“-Ansprache** (kein `Sie/Ihnen/Ihr`), deutsche Leitbegriffe mit Fachbegriffen in Klammern sowie keinerlei `Service`- oder `Repository`-Aufrufe in Views.
- **Internationalisierung (i18n, F-074):** Alle UI-, Controller-, Service-, E-Mail-, PDF- und JS-Texte laufen über `lang/{de,en}/*.php` (`_e()`, `__()`, `t()`) sowie `format_date()`/`format_datetime()`/`format_number()` mit verpflichtender 100 %-DE↔EN-Parität, identischen Platzhaltern und valider ICU-Syntax (CI-Prüfung #13).
- **KI-Leitplanken:** Bei KI-/LLM-Funktionen sind die 6 Leitplanken aus `docs/ai_guidelines.md` verbindlich.
