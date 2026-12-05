# Changelog

Alle wesentlichen Änderungen an **ServiceAnker** werden in dieser Datei dokumentiert.

Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und dieses Projekt folgt [Semantic Versioning](https://semver.org/lang/de/).

---

## [Unreleased]

- Noch keine unveröffentlichten Änderungen.

---

## [1.0.0] – 2026-12-05

Erstes öffentliches Open-Source-Release von **ServiceAnker** unter der **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)**.

### Hinzugefügt – Open-Source-Veröffentlichung & Governance
- **Lizenzierung & Compliance:** [`LICENSE`](LICENSE) (`AGPL-3.0-or-later`), [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md) (Lucide/Feather SVG-Attribution & Hinweise zu optionalen Komponenten) sowie konfigurierbarer AGPL-§13-Quellcode-Link (`APP_SOURCE_URL`) im Anwendungs- und Login-Footer.
- **FOSS-sauberer Container-Build:** Proprietärer Microsoft-SQL-Server-Treiber (`msodbcsql18` / `sqlsrv` / `pdo_sqlsrv`) im [`Dockerfile`](Dockerfile) auf explizites Opt-in (`INSTALL_MSSQL=true` & `ACCEPT_MSSQL_EULA=Y`) umgestellt; Standard-Build unterstützt MySQL/MariaDB, PostgreSQL und SQLite vollständig ohne proprietäre Komponenten.
- **Community & Sicherheit:** [`CONTRIBUTING.md`](CONTRIBUTING.md) (inkl. DCO `Signed-off-by` und `verify_docs.php`-Workflow), [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md), GitHub Issue-/PR-Templates, automatischer DCO-Workflow (`.github/workflows/dco-check.yml`) sowie Umstellung von [`SECURITY.md`](SECURITY.md) auf GitHub Private Vulnerability Reporting.

### Kernumfang von ServiceAnker 1.0.0
- **Zero-Dependency-Architektur:** Reines PHP 8.2+ (Docker-Standard PHP 8.4) mit `declare(strict_types=1)`, typisierten `readonly`-DTOs, PHP-Enums, strikter MVC-/Service-/Repository-Trennung, Vanilla ES6-JS, CSS Custom Properties und Offline-SVG-Icons (keine externen CDNs oder Frameworks).
- **Multi-DBMS-Portabilität:** Einheitliche Unterstützung von MySQL 8.4 / MariaDB, PostgreSQL 14+ und Microsoft SQL Server (plus SQLite für Tests) inkl. Live-Migrationsassistent und Least-Privilege-Datenbankrollen.
- **Sicherheit, Identität & Revisionssicherheit:** Feingranulares RBAC (7 Standardrollen inkl. Read-Only-Revisor), Append-Only Audit-Trail (`TIMESTAMP(3)`), 4-Augen-Prinzip mit Selbstfreigabesperre, LDAP/Active Directory, OIDC-SSO, TOTP-MFA, SCIM 2.0, AES-256-GCM Secrets-at-Rest, SSRF-Schutz (`UrlSafetyValidator`), strikte CSP (`script-src 'self'`) und DSGVO-Pseudonymisierung.
- **ITSM, ESM & Service Desk:** Störungen (Incidents), Serviceanfragen, dynamischer Service-Katalog, Self-Service-Aufträge, konfigurierbare Netto-SLA-Profile (Geschäftszeiten & Feiertage), Eskalationen, Textbausteine/Makros, Echtzeit-Kollisionsschutz, mehrstufige Freigaben (CAB), Problem Management (RCA & KEDB), Major Incident War-Room sowie Service-Center-Mandantentrennung inkl. Vertraulichkeitssperren.
- **CMDB, SACM & Verträge:** Dynamische CI-Typen, Topologie-Visualisierung, QR-/Barcode-Etiketten, Discovery-API, SACM-Drift-Audits, bidirektionaler i-doit-Connector, IT-Vertragsmanagement (90/60/30-Tage-Fristen), Software Asset Management (SAM) und DIN-66399-Ausmusterungsnachweise.
- **Identity & Rights Management (IRM):** Organigramm, Stellenprofile, Soll-/Ist-Abgleich (Delta-Analyse & Wildwuchs-Erkennung), Berechtigungs-Lifecycle und Rezertifizierung.
- **Anwendungsbeschaffung & Governance:** Flexibler DAG-Blueprint-Designer, parallele/bedingte Fachprüf-Gates (ISB, DSB, Personalrat, IT), QS-Testprotokolle, herstellerseitige E-Mail-Kommunikation, 1-Klick Go-Live Transition und Zero-Dependency Native PDF-Dossier (ISO 32000-1) mit SHA-256-Integritätssiegel.
- **Kommunikation, Wissen & On-Premise KI:** Multi-Postfach-IMAP/MS-Graph-Ingest, asynchrone SMTP-Queue, Webhooks, Statusseite, Wissensdatenbank mit Ticket-Deflection, CSAT-Umfragen und optionale On-Premise-LLM-Assistenz (Ollama-First, Human-in-the-Loop).
- **Betrieb & Dokumentation:** Zero-Touch Docker-Deployment (`deploy.sh`, `deploy.ps1`, `deploy.bat`), Bare-Metal-Installationsassistent (`cli/setup_baremetal.php`), modulare Feature-Toggles, komplettes Admin-/Benutzer-/Technik-Handbuch-Ökosystem und automatisierte Documentation-as-Code-Prüfung (`php bin/verify_docs.php`).
