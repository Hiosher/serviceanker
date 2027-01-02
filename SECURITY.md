# Sicherheitsrichtlinie & Schwachstellenmeldung (Security Policy)

## Unterstützte Versionen

Sicherheitsaktualisierungen und Härtungsmaßnahmen werden fortlaufend auf dem Hauptzweig (`main`) sowie für das jeweils aktuelle Release (`v1.x`) bereitgestellt. Produktivsysteme sollten stets zeitnah auf den aktuellen Stand inklusive aller SQL-Migrationen (`cli/migrate.php`) aktualisiert werden.

| Version | Sicherheitsupdates |
| :--- | :--- |
| `main` / aktuelles `v1.x`-Release | Unterstützt |
| Ältere Stände | Bitte auf das aktuelle Release aktualisieren |

### Sicherheits-Fixes & Semantic Versioning
ServiceAnker folgt **Semantic Versioning 2.0.0** mit klar definierter Public API (siehe [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md), Abschnitt 12.3):

- Reguläre abwärtsinkompatible Änderungen an der Public API erfolgen erst nach mindestens einer Minor-Version Deprecation-Frist und ausschließlich in einer neuen Major-Version (`X.0.0`).
- **Notfall-Security-Ausnahme:** Ausschließlich bei akuten Sicherheitslücken oder aktiven Angriffsvektoren, bei denen ein Aufschub nicht vertretbar ist, kann ein abwärtsinkompatibler Sicherheits-Fix bereits in einem Minor- oder Patch-Release ausgeliefert werden. Jeder solche Eingriff wird in [`CHANGELOG.md`](CHANGELOG.md) zwingend mit `**BREAKING CHANGE (Security):**` sowie konkreten Upgrade- und Migrationshinweisen gekennzeichnet.

---

## Meldung von Sicherheitslücken (Responsible Disclosure)

Bitte melde vermutete Sicherheitslücken **nicht** über öffentliche GitHub-Issues, Diskussionen oder Pull Requests.

Nutze stattdessen ausschließlich das vertrauliche **GitHub Private Vulnerability Reporting (Security Advisories)** dieses Repositories:

- **Vertrauliche Meldung erstellen:** [https://github.com/Hiosher/serviceanker/security/advisories/new](https://github.com/Hiosher/serviceanker/security/advisories/new)

### Hilfreiche Angaben für eine schnelle Analyse
- Betroffene Komponente, Route, Datei oder CLI-Skript
- Erforderliche Rolle / Berechtigung und Konfigurationskontext (`APP_ENV`, aktive Module, `DB_DRIVER`)
- Schritt-für-Schritt-Reproduktion oder minimaler Proof-of-Concept ohne destruktive Datenzugriffe
- Einschätzung zu Auswirkung und möglichem Schutzmechanismus

### Umgang & Reaktionszeit
ServiceAnker wird als Open-Source-Projekt auf Best-Effort-Basis gepflegt. Wir bemühen uns, vertrauliche Meldungen zügig zu bestätigen, gemeinsam zu bewerten und vor einer öffentlichen Offenlegung (Coordinated Disclosure) einen Fix bereitzustellen. Bitte gib uns eine angemessene Frist zur Behebung, bevor Details veröffentlicht werden.

---

## Verifizierte Sicherheitsarchitektur & Härtung

- Verbindliche Produktionshärtung (Docker, Apache, Nginx, IIS, PHP, RDBMS Least-Privilege, SSRF, CSP, TLS): [`docs/hardening.md`](docs/hardening.md)
- Architektur- & Kryptografie-Vorgaben: [`docs/architecture_decisions.md`](docs/architecture_decisions.md)
- Verbindliche Code- & Agent-Regeln: [`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md)
- Automatisierte Verifikation: `php bin/verify_docs.php` (16 Prüfungen inkl. GUI-, Security-, i18n-, JS-/Shell-Syntax-, MkDocs- und Import-/Export-Schema-Invarianten) und `php bin/test.php` (inkl. `SecurityHardeningTest`, `SecurityAuditRemediationTest`, `SecurityAndPortabilityRegressionTest`, `SecurityAuditPhase1HardeningTest`–`SecurityAuditPhase3HardeningTest` sowie `SecurityAuditPhase4Wave1Test`–`SecurityAuditPhase4Wave4Test`)
