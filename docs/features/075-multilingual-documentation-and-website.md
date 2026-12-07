# [F-075] Mehrsprachige In-App-Dokumentation (`docs/{locale}/`) & zweisprachiges Projektportal (`serviceanker.org`)

* **Status:** 📝 Geplant
* **ITIL v4 Practice:** Knowledge Management, Service Desk, Continual Improvement, Release & Deployment Management
* **Verwandte Features:** F-037, F-060, F-067, F-073, F-074

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Nach Bereitstellung der mehrsprachigen ServiceAnker-Webanwendung ([`F-074`](074-internationalization-and-multilingual-support.md)) sind das integrierte Dokumentations-Center (`/documentation/user`, `/documentation/admin`) sowie die öffentliche Projekt-Website (`serviceanker.org` auf Basis von MkDocs Material) weiterhin weitgehend auf Deutsch begrenzt (aktuell existiert unter `website/en/index.md` lediglich eine englische Startseite mit Hinweis auf die rein deutschen Handbücher).

Um internationalen Anwendern, Administratoren, Sicherheitsbeauftragten und Open-Source-Beitragenden ein durchgängiges englischsprachiges Nutzungserlebnis zu bieten – ohne unverhältnismäßigen Pflegeaufwand für 73+ historische Feature-Spezifikationen zu erzeugen –, soll die Dokumentation und Website mehrsprachig aufgebaut werden:
1. **Gespiegelte Sprachordner unter `docs/{locale}/`** (zunächst `docs/en/`) für alle Benutzer- und Admin-Handbücher (inkl. der 4 Rollen-Leitfäden und 32 Modulhandbücher aus F-060) sowie die zentralen Betriebs- und Sicherheitsdokumente (`TECHNICAL_DOCUMENTATION.md`, `hardening.md`, `PERMISSIONS.md`).
2. **Pragmatische Abgrenzung:** Historische Feature-Spezifikationen (`docs/features/001-*` bis `073-*`) bleiben bewusst einsprachig auf Deutsch; das In-App-Dokumentations-Center fällt bei fehlender Übersetzung transparent auf `docs/` zurück und blendet ein dezentes Hinweisbanner ein.
3. **Zweisprachige Projekt-Website (`serviceanker.org`):** Durchgängiger DE/EN-Sprachumschalter, englische Navigation, englische Handbuch- und Technik-Sektionen sowie voll funktionsfähige lokale Volltextsuche ohne externe CDNs/Tracker.

### User Stories
* **Als englischsprachiger Endanwender oder Bearbeiter** möchte ich im In-App-Dokumentations-Center (`/documentation/user`) automatisch die englischen Benutzer-, Rollen- und Modulhandbücher passend zu meiner gewählten App-Sprache lesen können.
* **Als internationaler Administrator oder IT-Sicherheitsbeauftragter** möchte ich unter `/documentation/admin` und auf `serviceanker.org` die englischen Admin-Handbücher, die Härtungsanleitung (`hardening.md`), die RBAC-Berechtigungsreferenz (`PERMISSIONS.md`) und die technische Gesamtdokumentation abrufen können.
* **Als Benutzer einer zukünftigen Drittsprache (z. B. Französisch)** möchte ich bei noch nicht übersetzten Handbuchkapiteln automatisch die englische bzw. deutsche Fassung samt klarem Hinweisbanner sehen, statt auf eine 404-Fehlerseite zu laufen.
* **Als Besucher von `serviceanker.org`** möchte ich über einen Sprachumschalter zwischen der deutschen und englischen Dokumentation wechseln können, ohne auf tote Links oder unübersetzte Navigationsbäume zu stoßen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen eingeführt. Die bestehende rollenbasierte Dokumentations-Whitelist (`DocumentationVisibilityService`, F-037 & F-067) und Modulstatus-Filterung (F-060) bleiben vollständig unverändert und gelten sprachübergreifend für die kanonischen Dokumentpfade.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf `/documentation/admin` & `/documentation/user` in gewählter Sprache; steuert Dokumentations-Sichtbarkeit weiterhin zentral unter `/admin/settings?tab=documentation` | – *(nutzt `system.settings`)* |
| **Teamlead / Agent / Approver / Requester** | Rollen- und modulgefilterter Zugriff auf `/documentation/user` in aktiver Benutzersprache (mit Fallback auf `en`/`de`) | – |
| **Revisor** | Prüfungszugriff auf `/documentation/admin` & `/documentation/user` in aktiver Benutzersprache | – |
| **Öffentlicher Besucher (`serviceanker.org`)** | Zugriff auf statisch generierte DE/EN-Projektwebsite inkl. lokalem Suchindex | – |

---

## 3. Datenbank-Design & Migrationen

Es sind **keine** Datenbank-Migrationen erforderlich. Die Dokumenten-Sichtbarkeit in `system_settings` (F-067) referenziert weiterhin die sprachunabhängigen, kanonischen Dokumentpfade (z. B. `USER_MANUAL.md`, `modules/user/01_ticketing.md`), während die Sprachauflösung dateisystembasiert über `docs/{locale}/` erfolgt.

---

## 4. Domänen-Schicht (Struktur, Core & DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, Zero-Dependency Core):

### 4.1 Verzeichnisstruktur der mehrsprachigen Dokumentation
```text
docs/
├── USER_MANUAL.md                       # Deutsche Referenzfassung (unverändert)
├── ADMIN_MANUAL.md
├── TECHNICAL_DOCUMENTATION.md
├── PERMISSIONS.md
├── hardening.md
├── user_manual/                         # 4 Rollen-Leitfäden (DE)
├── modules/
│   ├── user/                            # 16 Benutzer-Modulhandbücher (DE)
│   └── admin/                           # 16 Admin-Modulhandbücher (DE)
├── features/                            # Historische Spezifikationen 001–073 bleiben DE
└── en/                                  # Gespiegelte englische Dokumentation (neu)
    ├── USER_MANUAL.md
    ├── ADMIN_MANUAL.md
    ├── TECHNICAL_DOCUMENTATION.md
    ├── PERMISSIONS.md
    ├── hardening.md
    ├── user_manual/                     # 4 Rollen-Leitfäden (EN)
    └── modules/
        ├── user/                        # 16 Benutzer-Modulhandbücher (EN)
        └── admin/                       # 16 Admin-Modulhandbücher (EN)
```

*(Zukünftige weitere Sprachen wie `docs/fr/` nutzen exakt dieselbe gespiegelte Struktur – auch Teilübersetzungen sind dank Fallback-Auflösung sauber möglich.)*

### 4.2 Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* **`App\DTOs\ResolvedDocumentationFileDto`:**
  * `canonicalPath` (z. B. `modules/user/01_ticketing.md`)
  * `absoluteFilePath` (geprüfter `realpath` innerhalb von `BASE_PATH . '/docs'`)
  * `requestedLocale` (z. B. `'en'` oder `'fr'`)
  * `resolvedLocale` (z. B. `'en'` oder `'de'` bei Fallback)
  * `isFallback` (`bool` – steuert die Einblendung des dezenten Hinweisbanners im Dokumentations-Center)

---

## 5. Service-Layer, Transaktionen & Website-Build-Pipeline

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 5.1 In-App Dokumentations-Auflösung
* **`App\Services\DocumentationLocaleService`** (oder Erweiterung von `DocumentationVisibilityService`):
  * Löst einen kanonischen Dokumentpfad entlang der `fallback_chain` aus `LocaleRegistry` (F-074) auf:
    1. `docs/{requestedLocale}/{canonicalPath}` (für `requestedLocale !== 'de'`)
    2. weitere Einträge der `fallback_chain` (z. B. `fr` → `docs/en/{canonicalPath}`)
    3. Basis-Referenz `docs/{canonicalPath}` (`de`).
  * Erzwingt strenges `realpath()`-Containment auf `BASE_PATH . '/docs'` sowie die bestehende Whitelist aus `DocumentationVisibilityService`.
  * Liest Dokumenttitel/Katalogeinträge im Dokumentations-Center sprachabhängig (via `lang/{locale}/` bzw. H1 der aufgelösten Datei).
  * Erweitert `MarkdownHelper` bzw. die Link-Transformation im `DocumentationController` so, dass interne `.md`-Querverweise (z. B. `[Hardening](hardening.md)`) weiterhin kanonische `?doc=...`-Links erzeugen und beim Klick automatisch in der aktiven Benutzersprache bleiben.

### 5.2 Öffentliche Projekt-Website (`mkdocs.yml` & `website/prepare_docs.py`)
* **Website-Quellen (`website/`):**
  * Entfernung des Hinweises „currently German-first“ in `website/en/index.md` und direkte Verlinkung auf die englischen Handbücher, Technik-Doku und Demo.
  * Bereitstellung englischer Gegenstücke bzw. lokalisierter Einstiege für Rechtliches/Navigation (Impressum/Datenschutz-Links klar gekennzeichnet).
* **Build-Skript (`website/prepare_docs.py`) & `mkdocs.yml`:**
  * Erweiterung des Staging-Generators `website/prepare_docs.py`, um sowohl den deutschen (`de`) als auch den englischen (`en`) Dokumentationsbaum aus `docs/` bzw. `docs/en/` nach `site_src/` zu stagen, GitHub-Alerts (`> [!NOTE]` etc.) umzuwandeln, sprachspezifische Anker-/Querverweise exakt aufzulösen und **beide Sprachbäume Fail-Closed auf tote Links und Anker zu verifizieren**.
  * Einrichtung eines sauberen DE/EN-Sprachumschalters in MkDocs Material (`extra.alternate` bzw. `mkdocs-static-i18n`, kompatibel mit `.github/workflows/pages.yml` ohne externe Font-/CDN-Abhängigkeiten).
  * Sprachabhängige Suchindizes (`search`-Plugin mit `lang: [de, en]`).
* **Repository-Root (`README.md`):**
  * Ergänzung einer kompakten Sprach-Navigation am Kopf der `README.md` (z. B. Link auf `README.en.md` oder englische Einstiegsseite auf `serviceanker.org`).

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8**:

* **`App\Controllers\DocumentationController`:**
  * Nutzt `LocaleContext::current()` und `DocumentationLocaleService`, um das angeforderte Dokument in der aktiven Benutzersprache zu laden.
  * Übergibt `resolvedDoc` (`ResolvedDocumentationFileDto`) an `views/documentation/index.php`.
* **`views/documentation/index.php`:**
  * Alle UI-Texte (Sidebar-Kategorien, Suchfeld, User↔Admin-Umschalter, Leerzustände) nutzen `_e(...)` aus F-074.
  * Bei `resolvedDoc->isFallback === true` wird oberhalb des Dokumentinhalts ein dezenter, semantischer Hinweis eingeblendet (z. B. *„This document is not yet available in your selected language and is displayed in German/English.“*), ohne gegen `gui_guidelines.md` (keine permanenten erklärenden `.alert-info`-Boxen für Standardseiten – hier kontextabhängige Statusmeldung) zu verstoßen.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [ ] **Fail-Closed Auth, RBAC & Whitelist:** Die Sprachauflösung darf die Dokumentations-Whitelist (`DocumentationVisibilityService`) niemals ausweiten. Nur kanonisch freigegebene Pfade dürfen auf `docs/{locale}/` abgebildet werden.
- [ ] **Path-Traversal-Schutz:** Striktes Regex-Whitelisting für `{locale}` (`/^[a-z]{2}(-[A-Z]{2})?$/`) sowie verbindliches `realpath()`-Containment auf `BASE_PATH . '/docs'`.
- [ ] **XSS & Markdown-Sanitizing:** Sämtliche übersetzten Markdown-Dateien durchlaufen unverändert die bestehende gehärtete `MarkdownHelper`-Pipeline (`safe_href()`, kein ungefiltertes Raw-HTML, strikte CSP).
- [ ] **Kein Leck interner Entwicklungs-IDs:** Die bestehende Prüfung aus `bin/verify_docs.php` (keine `F-0XX`, `ADR-0XX`, `features/XXX-...` in Benutzer- und Admin-Handbüchern) wird auf alle übersetzten Handbücher unter `docs/en/` erweitert.
- [ ] **Datenschutz auf `serviceanker.org`:** MkDocs-Build bleibt frei von externen Google Fonts, Tracking-Skripten oder Drittanbieter-CDNs (`font: false`).

---

## 8. Umsetzungsphasen (Meilenstein 5 der Gesamt-Roadmap)

1. **M5.1 – In-App-Dokumentations-Engine:** `DocumentationLocaleService`, `ResolvedDocumentationFileDto`, Anpassung `DocumentationController` & `views/documentation/index.php` (inkl. Fallback-Banner & Link-Erhalt).
2. **M5.2 – Englische Benutzer- & Admin-Handbücher:** Übersetzung von `USER_MANUAL.md`, `ADMIN_MANUAL.md`, den 4 Rollen-Leitfäden (`docs/en/user_manual/`) sowie den 32 Modulhandbüchern (`docs/en/modules/user/` & `docs/en/modules/admin/`), streng frei von internen Entwicklungs-IDs.
3. **M5.3 – Englische Kern-Technikdokumentation:** Übersetzung von `TECHNICAL_DOCUMENTATION.md`, `hardening.md` und `PERMISSIONS.md` nach `docs/en/`.
4. **M5.4 – Projekt-Website & CI-Absicherung:** Erweiterung von `website/prepare_docs.py`, `mkdocs.yml`, `website/en/index.md` und `.github/workflows/pages.yml` für den zweisprachigen Build sowie Erweiterung von `bin/verify_docs.php` auf Vollständigkeit & ID-Freiheit von `docs/en/`.

---

## 9. Abnahmekriterien & Testfälle

- [ ] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [ ] Keine Superglobals außerhalb der Controller-Schicht.
- [ ] Alle 38 Benutzer-/Admin-Handbücher (`USER_MANUAL.md`, `ADMIN_MANUAL.md`, 4 Rollen-Leitfäden, 32 Modulhandbücher) sowie `TECHNICAL_DOCUMENTATION.md`, `hardening.md` und `PERMISSIONS.md` existieren unter `docs/en/`.
- [ ] Alle englischen Benutzer- und Admin-Handbücher sind frei von internen Entwicklungs-IDs (`F-0XX`, `ADR-0XX`, `features/XXX-...`), verifiziert durch `bin/verify_docs.php`.
- [ ] Unit-Tests (`tests/DocumentationLocaleTest.php`) prüfen Locale-Auflösung, Fallback-Kette, Path-Traversal-Abwehr und Rollen-Whitelist.
- [ ] `python3 website/prepare_docs.py` und der MkDocs-Build laufen für beide Sprachbäume (`de` & `en`) ohne gebrochene Links oder Anker durch.
- [ ] `php bin/verify_docs.php` und `php bin/test.php` (`Fehlgeschlagen: 0`) ohne Fehler bestanden.
