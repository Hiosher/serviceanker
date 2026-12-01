# Sicherheitsrichtlinie & Schwachstellenmeldung (Security Policy)

## Unterstützte Versionen

Sicherheitsaktualisierungen und Härtungsmaßnahmen werden fortlaufend auf dem Hauptzweig (`main`) bereitgestellt. Produktivsysteme sollten stets auf den aktuellen Stand inkl. aller SQL-Migrationen (`cli/migrate.php`) aktualisiert werden.

## Meldung von Sicherheitslücken (Responsible Disclosure)

Bitte melde vermutete Sicherheitslücken **nicht** über öffentliche GitHub-Issues oder Pull Requests, sondern vertraulich über das interne Sicherheits- bzw. Administrationsteam oder den privaten Security-Kontakt des Repository-Betreibers.

Hilfreiche Angaben für eine schnelle Analyse:
- Betroffene Komponente, Route oder Datei
- Erforderliche Rolle / Berechtigung und Konfigurationskontext (`APP_ENV`, Module)
- Schritt-für-Schritt-Reproduktion oder Proof-of-Concept ohne destruktive Datenzugriffe
- Einschätzung zu Auswirkung und möglichem Schutzmechanismus

## Verifizierte Sicherheitsarchitektur & Härtung

- Verbindliche Produktionshärtung (Docker, Apache, IIS, PHP, RDBMS Least-Privilege, SSRF, CSP, TLS): [`docs/hardening.md`](docs/hardening.md)
- Architektur- & Kryptografie-Vorgaben: [`docs/architecture_decisions.md`](docs/architecture_decisions.md)
- Verbindliche Code- & Agent-Regeln: [`.agents/rules/security_guidelines.md`](.agents/rules/security_guidelines.md)
- Automatisierte Verifikation: `php bin/verify_docs.php` (12 Prüfungen inkl. GUI- und Security-Invarianten) und `php bin/test.php` (inkl. `SecurityHardeningTest`, `SecurityAuditRemediationTest` und `SecurityAndPortabilityRegressionTest`)
