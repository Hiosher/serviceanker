# ServiceAnker

**Deutsch** | [English](README.en.md) | [Website (DE)](https://serviceanker.org) | [Website (EN)](https://serviceanker.org/en/)

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL--3.0--or--later-blue.svg)](LICENSE)
[![Website & Docs](https://img.shields.io/badge/Website%20%26%20Doku-serviceanker.org-2563eb.svg)](https://serviceanker.org)
[![Live Demo](https://img.shields.io/badge/Live--Demo-demo.serviceanker.org-16a34a.svg)](https://demo.serviceanker.org)
[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B%20%7C%20Docker%208.4-777BB4.svg)](#2-warum-serviceanker)
[![Zero Dependencies](https://img.shields.io/badge/Core-Zero%20Dependencies-16a34a.svg)](#2-warum-serviceanker)
[![Multi-DBMS](https://img.shields.io/badge/DB-MySQL%20%7C%20PostgreSQL%20%7C%20MS%20SQL-0f172a.svg)](#2-warum-serviceanker)
[![Languages](https://img.shields.io/badge/Languages-DE%20%7C%20EN-0ea5e9.svg)](README.en.md)
[![Documentation & Security CI](https://github.com/Hiosher/serviceanker/actions/workflows/documentation-check.yml/badge.svg)](.github/workflows/documentation-check.yml)

**Sicheres, modulares Enterprise-ITSM-, CMDB-, IRM-, Schwachstellenmanagement- & IT-Governance-System nach ITIL v4 – komplett ohne externe Framework-Abhängigkeiten.**

* **Projekt-Website & Online-Dokumentation:** [https://serviceanker.org](https://serviceanker.org) *(Deutsch)* · [https://serviceanker.org/en/](https://serviceanker.org/en/) *(English)*
* **Öffentliche Live-Demo:** [https://demo.serviceanker.org](https://demo.serviceanker.org) *(1-Klick-Rollen-Login für alle 6 ITIL-Rollen, DE/EN-Sprachumschaltung, täglicher automatischer Reset ca. 03:00 Uhr MEZ/MESZ)*

> **Overview (English):** ServiceAnker is a self-hosted, zero-dependency PHP 8.2+ (Docker PHP 8.4) ITSM, CMDB, Identity & Rights Management (IRM), Vulnerability Management, Software Asset Management (SAM), and Application Procurement platform designed around ITIL v4, GDPR/DSGVO, BSI IT-Grundschutz, NIS2, and audit-proof governance. It supports MySQL/MariaDB, PostgreSQL, and Microsoft SQL Server out of one portable codebase, ships with full **German (`de`) and English (`en`)** localization across UI, emails, exports, AI assistants, and manuals ([English README](README.en.md) · [English Docs](https://serviceanker.org/en/)), uses zero Composer/npm/CDN dependencies, and is released as Free Software under the **GNU AGPL-3.0-or-later**.

---

## Inhaltsverzeichnis

1. [Leistungsüberblick & Module](#1-leistungsüberblick--module)
2. [Warum ServiceAnker?](#2-warum-serviceanker)
3. [Dokumentation & Handbücher](#3-dokumentation--handbücher)
4. [Systemvoraussetzungen](#4-systemvoraussetzungen)
5. [Schnellstart & Deployment](#5-schnellstart--deployment)
6. [Erreichbarkeit & Dev-Testkonten](#6-erreichbarkeit--dev-testkonten)
7. [Qualitätssicherung & Mitwirken](#7-qualitätssicherung--mitwirken)
8. [Lizenz, Drittanbieter & Namenshinweis](#8-lizenz-drittanbieter--namenshinweis)

---

## 1. Leistungsüberblick & Module

Alle Funktionsbereiche sind modular über Feature-Toggles (Admin-UI oder `.env`) einzeln aktivier- oder deaktivierbar:

| Bereich | Kernfunktionen |
| :--- | :--- |
| **Service Desk & Ticketing** | Strikte Trennung Störung (Incident) vs. Serviceanfrage, geführte 3-stufige Störungserfassung mit CI-1st-/2nd-Level-Routing, rollenadaptive Startseite, zentraler 5-Domänen-Genehmigungs-Hub, dynamischer Service-Katalog, Self-Service-Aufträge, Mehrere Melder (Mitmelder) & „Im Auftrag melden“, Ticket-Wiedervorlagen & Snooze, Auto-Close & -Wiedereröffnung, Umklassifizierung mit Nummern-Alias, Netto-SLA (Geschäftszeiten & Feiertage), Sub-Tasks, Textbausteine/Makros, Echtzeit-Kollisionsschutz, durchgängiger 2-Stufen-Tabellenstandard mit Viewport-Paginierung & Vollbildmodus, flächendeckender Scroll-Erhalt & Service-Center-Mandantentrennung inkl. Scoped-Teamlead-Steuerung und Vertraulichkeitssperren |
| **Change, Problem & Major Incident** | Mehrstufige CAB-Genehmigungen, Risikomatrix, Change-Kalender, Root Cause Analysis (RCA), Known Error Database (KEDB), Major-Incident-War-Room & Statusseite mit Wartungsfenstern |
| **CMDB, SACM & Verträge (SAM)** | Benutzerdefinierte CI-Gerätetypen, dynamische Vorlagen & konfigurierbare Nummernkreise, hierarchische Standorte & persönliche Gerätezuordnung, Topologie-Visualisierung, QR-/Barcode-Etiketten, Discovery-API, SBOM-Software-Inventar (CycloneDX/SPDX) inkl. Zero-Dependency Linux-SBOM-Generator & Flotten-Ingest, konfigurierbare CMDB- & Vertrags-Health-Policies, SACM-Drift-Audits, bidirektionaler i-doit-Connector, IT-Verträge mit Dokumentenverwaltung (90/60/30-Tage-Fristen), Lizenzpools & DIN-66399-Ausmusterung |
| **Schwachstellenmanagement (Vulnerability Management)** | Öffentliche Feeds (CERT-Bund/BSI WID CSAF 2.0 & RSS, CISA KEV, NVD 2.0, FIRST EPSS, OSV.dev inkl. Distro-Versionsabgleich, Proxy & Air-Gap-Import), 8 externe Scanner-Adapter (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh, SARIF, CSV, JSON via Push-API/Pull/Upload), CMDB-/SBOM-/SAM-/Watchlist-Korrelation & periodische Rekorrelation, Hersteller-/Produkt-Bulk-Triage, geprüfte Ausschlussregeln, Shadow-IT-Warteschlange, Kontext-Risiko-Scoring, Remediation-SLAs, 4AP-Risikoakzeptanzen, Closed-Loop-ITSM (Changes/Incidents/Patch-Kampagnen), Risiko-Trends, ISO-32000-1 Compliance-PDF sowie OpenVEX & CSAF-2.0-VEX-Export |
| **Identity & Rights Management (IRM)** | Organigramm, Stellenprofile & JML-Workflows (Mover/Leaver), Soll-/Ist-Abgleich (Delta- & Wildwuchs-Erkennung), empfängergeführter Berechtigungsantrag, integrierter ServiceAnker-Provisionierungs-Konnektor mit 4AP-Brücke & Live-Ist-Snapshot, LDAP- & Webhook-Provisionierung, turnusgesteuerte & zweistufige Kombi-Rezertifizierung (Soll-Soll + Soll-Ist) & SCIM 2.0 |
| **Anwendungsbeschaffung & Governance** | Flexibler DAG-Blueprint-Designer, parallele/bedingte Fachprüf-Gates (ISB, DSB, Personalrat, IT), QS-Testprotokolle, Hersteller-E-Mail-Kommunikation, 1-Klick Go-Live Transition & Zero-Dependency Native PDF-Dossier (ISO 32000-1) mit SHA-256-Siegel |
| **Wissen, Kommunikation & On-Premise KI** | Wissensdatenbank mit Ticket-Deflection, Multi-Postfach-IMAP/MS-Graph-Ingest mit RFC-8601-Mail-Auth, Absender-Abrufpostfach-Prüfung & einheitlicher Ingest-Quarantäne, asynchrone SMTP-Queue, Webhooks, CSAT-Umfragen & optionale On-Premise-LLM-Assistenz (Ollama-First, Human-in-the-Loop) |
| **Sicherheit, Audit & Compliance** | 7 Standardrollen (inkl. Read-Only-Revisor & Evidence-Hub), benutzerdefinierte Rollen & feingranulares RBAC, Append-Only Audit-Trail (`TIMESTAMP(3)`), 4-Augen-Prinzip mit Selbstfreigabesperre, LDAP/AD, OIDC-SSO, TOTP-MFA, Lazy Sessions & granulare Maschinen-API-Scopes, Web-GUI-System-Log-Viewer (4AP), Dual-Mode Corporate-Design-Studio & White-Labeling, Wartungsmodus mit voraussichtlichem Ende, automatische Log-Rotation, Dateisystem-Härtungsprüfung & DSGVO-Pseudonymisierung |

---

## 2. Warum ServiceAnker?

- **Zero-Dependency Core:** Keine externen PHP-Frameworks, kein `vendor/`, kein `node_modules/`, keine externen Icon-Fonts oder CDNs – 100 % offline- und air-gapped-fähig sowie DSGVO-konform.
- **Saubere Architektur:** PHP 8.2+ (Docker-Standard PHP 8.4) mit `declare(strict_types=1)`, typisierten `readonly`-DTOs, PHP-Enums, strikter Trennung in Models, Repositories und Services sowie Vanilla ES6-JavaScript und CSS Custom Properties.
- **Multi-DBMS-Portabilität:** Einheitliche Codebasis für **MySQL 8.4 / MariaDB**, **PostgreSQL 14+** und **Microsoft SQL Server** inkl. Live-Migrationsassistent und Least-Privilege-Datenbankrollen.
- **Security by Design:** Fail-Closed-Authentifizierung & Produktions-Secrets, AES-256-GCM Secrets-at-Rest, zentraler SSRF-Schutz (`UrlSafetyValidator`), strikte CSP (`script-src 'self'` ohne `'unsafe-inline'`), `safe_href()`-Escaping und Dateispeicherung außerhalb von `public/` via UUID.
- **Documentation-as-Code & SemVer 2.0.0:** Automatisierte CI-Prüfung (`php bin/verify_docs.php`) inklusive dynamischer Zero-Dependency-SVG-Diagramme und verbindlicher SemVer-2.0.0-/Public-API-Policy stellt sicher, dass Architektur-, Admin-, Benutzer-, Berechtigungs-, GUI- und Sicherheitsdokumentation stets mit dem Code synchron bleiben.

---

## 3. Dokumentation & Handbücher

Alle Handbücher sind direkt durchsuchbar online unter **[serviceanker.org](https://serviceanker.org)** *(Deutsch)* und **[serviceanker.org/en/](https://serviceanker.org/en/)** *(English)* sowie als Markdown-Dateien im Repository verfügbar:

- **Technische Gesamtdokumentation:** Architektur, Datenmodelle, Services, Migrationen, CLI-Worker und Umgebungsvariablen – [`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](docs/en/TECHNICAL_DOCUMENTATION.md)
- **Administrator-Handbuch:** Einrichtung, RBAC, Module, Mail, CMDB, IRM, Schwachstellenmanagement, Beschaffung und Wartung – [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md) · [`docs/en/ADMIN_MANUAL.md`](docs/en/ADMIN_MANUAL.md)
- **Benutzer-Handbuch:** Leitfäden für Endanwender, Bearbeiter, Genehmigende und Revisoren – [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md) · [`docs/en/USER_MANUAL.md`](docs/en/USER_MANUAL.md)
- **Berechtigungsreferenz (RBAC):** Vollständige Rollen- und Permission-Matrix – [`docs/PERMISSIONS.md`](docs/PERMISSIONS.md) · [`docs/en/PERMISSIONS.md`](docs/en/PERMISSIONS.md)
- **Produktionshärtung & Security Policy:** Härtungsleitfaden (Docker, Apache, Nginx, IIS, RDBMS, TLS, CSP) und Responsible Disclosure – [`docs/hardening.md`](docs/hardening.md) · [`docs/en/hardening.md`](docs/en/hardening.md) & [`SECURITY.md`](SECURITY.md)
- **Architektur- & KI-Richtlinien:** [`docs/architecture_decisions.md`](docs/architecture_decisions.md), [`docs/gui_guidelines.md`](docs/gui_guidelines.md), [`docs/ai_guidelines.md`](docs/ai_guidelines.md), [`docs/roadmap.md`](docs/roadmap.md) & [`CHANGELOG.md`](CHANGELOG.md)

---

## 4. Systemvoraussetzungen

### Allgemeine Voraussetzungen (Docker)
- **Docker & Docker Compose:** Docker Engine 24+ oder Docker Desktop 4.20+ mit Docker Compose v2 (`docker compose`).
- **Hardware-Ressourcen:** Mind. 2 GB freier RAM (4 GB empfohlen) sowie ca. 2 GB freier Festplattenspeicher für Container-Images und Datenbank-Volumes.
- **Netzwerk:** Standardmäßig `8080` (Web-App), `3306` (MySQL) sowie im Dev-Profil `8025`/`1025` (Mailpit). Port-Konflikte fangen die Deployment-Skripte automatisch ab.

### Plattformspezifische Hinweise
| Plattform | Voraussetzungen & Besonderheiten |
| :--- | :--- |
| **Linux** (Debian, Ubuntu, RHEL/Rocky, Fedora, Arch) | Docker Engine & Compose Plugin (`docker compose version`), Benutzer in der Gruppe `docker`, `bash` und `chmod +x deploy.sh` |
| **macOS** (Intel & Apple Silicon) | Docker Desktop für Mac gestartet, Standard-Terminal (`zsh` oder `bash`) |
| **Windows 10/11** | Docker Desktop für Windows mit WSL 2 (empfohlen) oder Hyper-V, PowerShell 5.1 oder 7+ (`deploy.bat` / `deploy.ps1` ohne Admin-Rechte ausführbar) |
| **WSL 2** | Linux-Distribution mit aktivierter Docker-Desktop-WSL-Integration – Ausführung wie unter nativem Linux |

---

## 5. Schnellstart & Deployment

### One-Command-Start mit Docker (Zero-Touch Deployment)

**Linux / macOS / WSL2:**
```bash
./deploy.sh
```

**Windows (Explorer oder PowerShell):**
- Per Doppelklick auf `deploy.bat`, oder im Terminal:
```powershell
.\deploy.ps1
```

Die Deployment-Skripte unterstützen vollständig **Deutsch und Englisch** (Auswahl direkt beim Start oder via `--locale=de|en` / `--lang=de|en` bzw. `APP_LOCALE`), prüfen vorab belegte Host-Ports, richten Datenbank-Zugangsdaten sowie einen sicheren `APP_KEY` ein und starten anschließend `docker compose up -d --build`.

### Produktivbetrieb (gehärtetes Compose-Override)
Für Produktivsysteme hinter einem TLS-terminierenden Reverse Proxy (Caddy, Traefik, Nginx) existiert ein gehärtetes Produktions-Override ohne Quellcode-Bind-Mount und mit `read_only`-Container-Dateisystem:
```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```
Siehe dazu verbindlich [`docs/hardening.md`](docs/hardening.md).

### Hinweis zu Microsoft SQL Server (`sqlsrv`) im Docker-Build
Das Standard-Docker-Image besteht zu **100 % aus freier Software** und unterstützt out-of-the-box **MySQL/MariaDB**, **PostgreSQL** und **SQLite**. Der proprietäre Microsoft ODBC Driver 18 (`msodbcsql18`) ist standardmäßig deaktiviert. Wenn du ServiceAnker im Docker-Container gegen Microsoft SQL Server betreiben möchtest, aktiviere den Treiber im eigenen Build explizit (in `.env` oder über `deploy.sh` / `deploy.ps1` mit Zustimmung zur Microsoft ODBC EULA):
```bash
INSTALL_MSSQL=true ACCEPT_MSSQL_EULA=Y docker compose build
```

### Native / Bare-Metal Installation (ohne Docker)
Für den nativen Betrieb auf Linux-Servern oder VMs (Debian, Ubuntu, RHEL/Rocky Linux):
```bash
# Geführter interaktiver Setup-Assistent:
./deploy.sh --bare-metal

# Oder direkt via CLI:
php cli/setup_baremetal.php

# Pre-Flight-Systemprüfung ohne Änderungen:
php cli/setup_baremetal.php --check
```
Der Assistent validiert PHP (mind. 8.2), Datenbanktreiber und Extensions, führt Migrationen aus und generiert gehärtete Konfigurationen für Apache 2.4, Nginx sowie Systemd-Worker-Units in `storage/install/`.

### Nützliche CLI-Befehle
```bash
# Logs von Web-App und Hintergrund-Worker verfolgen
docker compose logs -f app worker

# Migrationen oder Seeder manuell ausführen
docker compose exec app php cli/migrate.php
docker compose exec app php cli/seed.php
```

---

## 6. Erreichbarkeit & Dev-Testkonten

- **ServiceAnker Web-App:** http://localhost:8080
- **Mailpit (Webmail-Testoberfläche bei `COMPOSE_PROFILES=dev`):** http://localhost:8025
- **MySQL (lokal via DBeaver / TablePlus / DataGrip bei `COMPOSE_PROFILES=local-db`):** `127.0.0.1:3306`, Datenbank `serviceanker`, User `serviceanker_user`

> [!WARNING]
> **Nur für lokale Entwicklung (`APP_ENV=local` & `SEED_TEST_DATA=true`):** Die Werte `secret_password`, `root_secret` und `Password123!` sind reine Entwicklungs-Platzhalter. Im Produktivbetrieb (`APP_ENV=production`) verweigern Container-Entrypoint, Datenbankverbindung und Seeder den Start mit Standard-Passwörtern oder fehlendem `APP_KEY` strikt ([`docs/hardening.md`](docs/hardening.md)). Ohne gesetztes `ADMIN_INITIAL_PASSWORD` erzeugt das Seeding automatisch ein zufälliges Einmalpasswort.

| Rolle | Benutzername | E-Mail (Dev-Testdaten) |
| :--- | :--- | :--- |
| **Admin** | `admin` | `admin@serviceanker.local` |
| **Revisor (Read-Only)** | `revisor` | `revisor@serviceanker.local` |
| **Teamlead** | `teamlead` | `teamlead@serviceanker.local` |
| **Agent** | `agent` | `agent@serviceanker.local` |
| **Approver / CAB** | `approver` | `approver@serviceanker.local` |
| **Requester** | `requester` | `requester@serviceanker.local` |

---

## 7. Qualitätssicherung & Mitwirken

Beiträge aus der Community sind herzlich willkommen! Details zum Ablauf, zum verpflichtenden **Developer Certificate of Origin (`git commit -s`)** und zu unseren Architekturstandards findest du in [`CONTRIBUTING.md`](CONTRIBUTING.md) und [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md).

```bash
# Git-Pre-Commit-Hook aktivieren (verhindert unsynchronisierte Commits)
git config core.hooksPath .githooks

# Alle 15 Dokumentations-, GUI-, i18n-, Header- und Security-Prüfungen ausführen
php bin/verify_docs.php

# Gesamte Unit- & Security-Testsuite ausführen
php bin/test.php
```

- **Bugfixes & Doku-Korrekturen:** Direkt als Pull Request (mit DCO-Signatur `git commit -s`).
- **Größere neue Features:** Bitte vorab per [Feature-Issue](.github/ISSUE_TEMPLATE/feature_request.yml) abstimmen.
- **Sicherheitslücken:** Ausschließlich vertraulich über [GitHub Security Advisories](https://github.com/Hiosher/serviceanker/security/advisories/new) gemäß [`SECURITY.md`](SECURITY.md).

---

## 8. Lizenz, Drittanbieter & Namenshinweis

- **Lizenz:** Copyright © 2026 Sven Stutmann and ServiceAnker Contributors. ServiceAnker ist Freie Software unter der **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** – vollständiger Lizenztext in [`LICENSE`](LICENSE).
- **Netzwerkbetrieb modifizierter Instanzen (AGPL § 13):** Wenn du eine modifizierte Version von ServiceAnker über ein Netzwerk bereitstellst, musst du den Nutzern Zugang zum entsprechenden Quellcode bieten. Über die Umgebungsvariable `APP_SOURCE_URL` in `.env` lässt sich der Quellcode-Link im Anwendungs- und Login-Footer direkt auf dein eigenes Repository setzen (ergänzbar um `APP_HOMEPAGE_URL`, `APP_IMPRINT_URL` und `APP_PRIVACY_URL`).
- **Drittanbieter-Hinweise:** Attributionen für eingebettete SVG-Icons (Lucide / Feather) sowie Hinweise zu optionalen externen Komponenten stehen in [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md).
- **Namens- & Fork-Hinweis:** Der Projektname **„ServiceAnker“** bezeichnet das offizielle Originalprojekt dieses Repositories. Wenn du einen modifizierten Fork veröffentlichst oder als eigenen Dienst betreibst, mach deine Änderungen und die eigenständige Herkunft bitte deutlich kenntlich und erwecke nicht den Eindruck eines offiziellen ServiceAnker-Angebots.
- **Gewährleistung:** Die Software wird gemäß Abschnitten 15 und 16 der AGPL-3.0 ohne jegliche Gewährleistung („AS IS“) bereitgestellt.
