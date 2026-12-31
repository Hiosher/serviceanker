# ServiceAnker

[Deutsch](README.md) | **English** | [Website (EN)](https://serviceanker.org/en/) | [Website (DE)](https://serviceanker.org)

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL--3.0--or--later-blue.svg)](LICENSE)
[![Website & Docs](https://img.shields.io/badge/Website%20%26%20Docs-serviceanker.org%2Fen-2563eb.svg)](https://serviceanker.org/en/)
[![Live Demo](https://img.shields.io/badge/Live--Demo-demo.serviceanker.org-16a34a.svg)](https://demo.serviceanker.org)
[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B%20%7C%20Docker%208.4-777BB4.svg)](#2-why-serviceanker)
[![Zero Dependencies](https://img.shields.io/badge/Core-Zero%20Dependencies-16a34a.svg)](#2-why-serviceanker)
[![Multi-DBMS](https://img.shields.io/badge/DB-MySQL%20%7C%20PostgreSQL%20%7C%20MS%20SQL-0f172a.svg)](#2-why-serviceanker)
[![Languages](https://img.shields.io/badge/Languages-DE%20%7C%20EN-0ea5e9.svg)](README.md)
[![Documentation & Security CI](https://github.com/Hiosher/serviceanker/actions/workflows/documentation-check.yml/badge.svg)](.github/workflows/documentation-check.yml)

**Secure, modular Enterprise ITSM, CMDB, IRM, Vulnerability Management & IT Governance platform aligned with ITIL v4 — engineered in pure PHP with zero external framework dependencies.**

* **Project Website & Online Documentation:** [https://serviceanker.org/en/](https://serviceanker.org/en/) *(searchable English manuals, architecture & quickstart)* · [https://serviceanker.org](https://serviceanker.org) *(German)*
* **Public Live Demo:** [https://demo.serviceanker.org](https://demo.serviceanker.org) *(1-click role login for all 6 ITIL standard roles, live DE/EN language switcher, daily automatic reset around 03:00 CET/CEST)*

---

## Table of Contents

1. [Capabilities & Modules](#1-capabilities--modules)
2. [Why ServiceAnker?](#2-why-serviceanker)
3. [Documentation & Manuals](#3-documentation--manuals)
4. [System Requirements](#4-system-requirements)
5. [Quickstart & Deployment](#5-quickstart--deployment)
6. [Local URLs & Dev Test Accounts](#6-local-urls--dev-test-accounts)
7. [Quality Assurance & Contributing](#7-quality-assurance--contributing)
8. [License, Third-Party Notices & Naming](#8-license-third-party-notices--naming)

---

## 1. Capabilities & Modules

Every functional domain can be enabled or disabled individually via feature toggles (Admin UI protected by dual control or `.env`):

| Domain | Core Capabilities |
| :--- | :--- |
| **Service Desk & Ticketing** | Strict Incident vs. Service Request separation, guided 3-step incident intake with CI 1st/2nd-level routing, role-adaptive dashboard, central 5-domain approval hub, dynamic Service Catalog, Self-Service Orders, co-requesters & on-behalf-of reporting, ticket follow-ups & snooze, auto-close & auto-reopen, reclassification with number aliases, business-hour Net SLA engine with regional holidays, Sub-Tasks, Canned Responses & 1-Click Macros, real-time collision detection, unified 2-tier table standard with adaptive viewport pagination & fullscreen mode, universal scroll preservation, and multi-tenant Service Centers with scoped teamlead governance and confidentiality isolation |
| **Change, Problem & Major Incident** | Multi-stage CAB approvals, risk matrix, Change Calendar, Root Cause Analysis (RCA / 5-Why), Known Error Database (KEDB), Major Incident War Room, and public Status Page with maintenance windows |
| **CMDB, SACM & Contracts (SAM)** | Custom CI device types, dynamic templates & configurable numbering schemes, hierarchical locations & personal device assignments, interactive topology & blast-radius visualization, printable QR/barcode labels, Discovery REST API, SBOM software inventory (CycloneDX/SPDX) with zero-dependency Linux SBOM generator & fleet ingest API, configurable CMDB & contract health policies, SACM configuration baselines & drift audits, bidirectional i-doit connector, IT contracts with document management (90/60/30-day alerts), software license pools, and DIN-66399 disposal records |
| **Vulnerability Management** | Public feeds (CERT-Bund/BSI WID CSAF 2.0 & RSS, CISA KEV, NVD 2.0, FIRST EPSS, OSV.dev with distro-aware version matching, corporate proxy & air-gap offline bundles), 8 external scanner adapters (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh, SARIF, CSV, JSON via push API/pull/dry-run upload), automated CMDB/SBOM/SAM/watchlist correlation & periodic recorrelation, vendor/product bulk triage, time-bound exclusion rules, shadow-IT triage queue, context-aware risk scoring, remediation SLAs, 4-eyes risk acceptances, closed-loop ITSM (Changes, Incidents & patch campaigns), multi-tenant risk trends, ISO 32000-1 compliance PDF, and OpenVEX / CSAF 2.0 VEX exports |
| **Identity & Rights Management (IRM)** | Org chart, job positions & JML workflows (Mover/Leaver), application target permission blueprints, target-vs-actual reconciliation (delta & privilege-creep detection), recipient-first access requests, built-in ServiceAnker provisioning connector with 4-eyes bridge & live actual snapshot, scheduled & two-phase combined recertification campaigns, LDAP & webhook provisioning, and SCIM 2.0 API |
| **Application Procurement & Governance** | Visual DAG blueprint designer with parallel and conditional review gates (InfoSec, Data Protection, Works Council, IT), QA test protocols, vendor email communication, 1-click go-live transition, and zero-dependency native PDF compliance dossier (ISO 32000-1) with SHA-256 seal |
| **Knowledge, Email & On-Premise AI** | Knowledge Base with live ticket deflection, multi-mailbox ingest (IMAP & MS Graph) with RFC 8601 mail auth, default sender mailbox check & unified ingest quarantine, asynchronous SMTP queue with multilingual templates, webhooks, CSAT surveys, and optional on-premise LLM assistants (Ollama-first, human-in-the-loop) |
| **Security, Audit & Compliance** | 7 standard roles (including read-only Auditor & Evidence Hub), custom role management & fine-grained RBAC, append-only audit trail (`TIMESTAMP(3)`), dual control (4-eyes principle) with self-approval prevention, LDAP/AD, OIDC SSO, TOTP MFA, lazy sessions & granular machine API scopes, Web GUI system log viewer (4-eyes), dual-mode Corporate Design Studio & white-labeling, maintenance mode with ETA, automatic log rotation, filesystem hardening diagnostics, and GDPR anonymization |

---

## 2. Why ServiceAnker?

- **Zero-Dependency Core:** No external PHP frameworks, no `vendor/`, no `node_modules/`, no external icon fonts or CDNs — 100% air-gapped capable and GDPR-friendly.
- **Clean Architecture:** PHP 8.2+ (Docker default PHP 8.4) with `declare(strict_types=1)`, typed `readonly` DTOs, PHP Backed Enums, strict Model / Repository / Service separation, Vanilla ES6 JavaScript, and CSS Custom Properties.
- **Multi-DBMS Portability:** One unified codebase for **MySQL 8.4 / MariaDB**, **PostgreSQL 14+**, and **Microsoft SQL Server**, including a live database migration wizard and least-privilege 3-user database roles.
- **Native Multilingual Support (DE & EN):** Full German and English localization across the web UI, email templates, PDF/CSV exports, AI assistant prompts, CLI setup wizard (`--locale=en`), and in-app Documentation Center (`docs/en/`), extensible via community language packs (`lang/{locale}/`).
- **Security by Design:** Fail-closed authentication and production secrets, AES-256-GCM secrets-at-rest, centralized SSRF protection (`UrlSafetyValidator`), strict CSP (`script-src 'self'` without `'unsafe-inline'`), `safe_href()` escaping, and UUID file storage outside `public/`.
- **Documentation-as-Code & SemVer 2.0.0:** Automated CI verification (`php bin/verify_docs.php`) including dynamic zero-dependency SVG diagrams and a binding SemVer 2.0.0 / Public API policy keeps technical docs, German & English manuals, RBAC permissions, GUI guidelines, i18n language packs, and security invariants permanently in sync with code.

---

## 3. Documentation & Manuals

All manuals are searchable online at **[serviceanker.org/en/](https://serviceanker.org/en/)** *(English)* and **[serviceanker.org](https://serviceanker.org)** *(German)* as well as directly inside the repository:

- **Technical Documentation:** Architecture, data models, services, migrations, CLI workers, and environment variables — [`docs/en/TECHNICAL_DOCUMENTATION.md`](docs/en/TECHNICAL_DOCUMENTATION.md)
- **Administrator Manual:** Setup, RBAC, module configuration, email, CMDB, IRM, vulnerability management, procurement, and maintenance — [`docs/en/ADMIN_MANUAL.md`](docs/en/ADMIN_MANUAL.md)
- **User Manual:** Guides for Requesters, Agents, Approvers/CAB, ITIL Specialists, and Auditors — [`docs/en/USER_MANUAL.md`](docs/en/USER_MANUAL.md)
- **RBAC Permissions Reference:** Complete role and permission matrix — [`docs/en/PERMISSIONS.md`](docs/en/PERMISSIONS.md)
- **Production Hardening & Security Policy:** Hardening guide (Docker, Apache, Nginx, IIS, RDBMS, TLS, CSP) and Responsible Disclosure — [`docs/en/hardening.md`](docs/en/hardening.md) & [`SECURITY.md`](SECURITY.md)
- **Architecture, GUI & AI Guidelines (DE):** [`docs/architecture_decisions.md`](docs/architecture_decisions.md), [`docs/gui_guidelines.md`](docs/gui_guidelines.md), [`docs/ai_guidelines.md`](docs/ai_guidelines.md), [`docs/roadmap.md`](docs/roadmap.md) & [`CHANGELOG.md`](CHANGELOG.md)

---

## 4. System Requirements

### General Requirements (Docker)
- **Docker & Docker Compose:** Docker Engine 24+ or Docker Desktop 4.20+ with Docker Compose v2 (`docker compose`).
- **Hardware Resources:** At least 2 GB free RAM (4 GB recommended) and approx. 2 GB free disk space for container images and database volumes.
- **Networking:** Defaults to `8080` (web app), `3306` (MySQL), and `8025`/`1025` (Mailpit in `dev` profile). Deployment scripts automatically detect and resolve port conflicts.

### Platform Notes
| Platform | Prerequisites & Notes |
| :--- | :--- |
| **Linux** (Debian, Ubuntu, RHEL/Rocky, Fedora, Arch) | Docker Engine & Compose plugin (`docker compose version`), user in `docker` group, `bash`, and `chmod +x deploy.sh` |
| **macOS** (Intel & Apple Silicon) | Docker Desktop for Mac running, standard terminal (`zsh` or `bash`) |
| **Windows 10/11** | Docker Desktop for Windows with WSL 2 (recommended) or Hyper-V, PowerShell 5.1 or 7+ (`deploy.bat` / `deploy.ps1` run without admin privileges) |
| **WSL 2** | Linux distribution with Docker Desktop WSL integration enabled — run like native Linux |

---

## 5. Quickstart & Deployment

### One-Command Start with Docker (Zero-Touch Deployment)

**Linux / macOS / WSL2:**
```bash
./deploy.sh
```

**Windows (Explorer or PowerShell):**
- Double-click `deploy.bat`, or run in PowerShell:
```powershell
.\deploy.ps1
```

The deployment scripts fully support **English and German** (interactive language selection right at startup or via `--locale=en` / `--lang=en` / `APP_LOCALE=en`), check occupied host ports, generate database credentials and a cryptographically secure `APP_KEY`, and launch `docker compose up -d --build`. The chosen language is automatically written to `.env` (`APP_LOCALE`) and applied to initial seeding (and you can switch anytime via the in-app header menu or admin settings).

### Production Deployment (Hardened Compose Override)
For production systems behind a TLS-terminating reverse proxy (Caddy, Traefik, Nginx), use the hardened production override without source bind mounts and with a `read_only` container filesystem:
```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```
See [`docs/en/hardening.md`](docs/en/hardening.md) for mandatory production hardening steps.

### Note on Microsoft SQL Server (`sqlsrv`) in Docker Builds
The default Docker image consists of **100% Free Software** and supports **MySQL/MariaDB**, **PostgreSQL**, and **SQLite** out of the box. The proprietary Microsoft ODBC Driver 18 (`msodbcsql18`) is disabled by default. To run ServiceAnker inside Docker against Microsoft SQL Server, explicitly enable the driver in your build (in `.env` or via `deploy.sh` / `deploy.ps1` with consent to the Microsoft ODBC EULA):
```bash
INSTALL_MSSQL=true ACCEPT_MSSQL_EULA=Y docker compose build
```

### Native / Bare-Metal Installation (Without Docker)
For native deployment on Linux servers or VMs (Debian, Ubuntu, RHEL/Rocky Linux):
```bash
# Guided interactive setup wizard:
./deploy.sh --bare-metal

# Or run directly via CLI in English:
php cli/setup_baremetal.php --locale=en

# Pre-flight system check without changes:
php cli/setup_baremetal.php --locale=en --check
```
The wizard validates PHP (8.2+), database drivers, and extensions, runs migrations, and generates hardened Apache 2.4, Nginx, and systemd worker unit configurations in `storage/install/`.

### Useful CLI Commands
```bash
# Follow logs of web app and background worker
docker compose logs -f app worker

# Run migrations or seeder manually
docker compose exec app php cli/migrate.php
docker compose exec app php cli/seed.php
```

---

## 6. Local URLs & Dev Test Accounts

- **ServiceAnker Web App:** http://localhost:8080
- **Mailpit (webmail test UI with `COMPOSE_PROFILES=dev`):** http://localhost:8025
- **MySQL (local access with `COMPOSE_PROFILES=local-db`):** `127.0.0.1:3306`, database `serviceanker`, user `serviceanker_user`

> [!WARNING]
> **Local development only (`APP_ENV=local` & `SEED_TEST_DATA=true`):** Values like `secret_password`, `root_secret`, and `Password123!` are development placeholders only. In production (`APP_ENV=production`), the container entrypoint, database connector, and seeder strictly refuse to start with default passwords or a missing `APP_KEY` ([`docs/en/hardening.md`](docs/en/hardening.md)). If `ADMIN_INITIAL_PASSWORD` is unset, seeding automatically generates a random one-time password.

| Role | Username | Email (Dev Test Data) |
| :--- | :--- | :--- |
| **Admin** | `admin` | `admin@serviceanker.local` |
| **Auditor / Revisor (Read-Only)** | `revisor` | `revisor@serviceanker.local` |
| **Teamlead** | `teamlead` | `teamlead@serviceanker.local` |
| **Agent** | `agent` | `agent@serviceanker.local` |
| **Approver / CAB** | `approver` | `approver@serviceanker.local` |
| **Requester** | `requester` | `requester@serviceanker.local` |

---

## 7. Quality Assurance & Contributing

Community contributions — including new language packs under `lang/{locale}/` — are warmly welcome! Details on our workflow, the mandatory **Developer Certificate of Origin (`git commit -s`)**, Translation-as-Code rules, and architecture standards are documented in [`CONTRIBUTING.md`](CONTRIBUTING.md) and [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md).

```bash
# Enable the Git pre-commit hook (prevents out-of-sync commits)
git config core.hooksPath .githooks

# Run all 15 documentation, GUI, i18n, header, and security verification checks
php bin/verify_docs.php

# Run the complete unit & security test suite
php bin/test.php
```

- **Bug Fixes, Translations & Docs:** Submit directly as a Pull Request (with DCO sign-off `git commit -s`).
- **Larger New Features:** Please align upfront via a [Feature Issue](.github/ISSUE_TEMPLATE/feature_request.yml).
- **Security Vulnerabilities:** Report confidentially via [GitHub Security Advisories](https://github.com/Hiosher/serviceanker/security/advisories/new) according to [`SECURITY.md`](SECURITY.md).

---

## 8. License, Third-Party Notices & Naming

- **License:** Copyright © 2026 Sven Stutmann and ServiceAnker Contributors. ServiceAnker is Free Software licensed under the **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** — full license text in [`LICENSE`](LICENSE).
- **Network Operation of Modified Instances (AGPL § 13):** If you operate a modified version of ServiceAnker over a network, you must offer users access to the corresponding source code. Use `APP_SOURCE_URL` in `.env` to point the application and login footer directly to your repository (complemented by `APP_HOMEPAGE_URL`, `APP_IMPRINT_URL`, and `APP_PRIVACY_URL`).
- **Third-Party Notices:** Attributions for embedded SVG icons (Lucide / Feather) and notes on optional external components are listed in [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md).
- **Naming & Fork Notice:** The project name **"ServiceAnker"** identifies the official upstream project of this repository. If you publish a modified fork or operate it as your own service, please clearly label your modifications and independent origin.
- **Warranty:** This software is provided "AS IS" without warranty of any kind in accordance with Sections 15 and 16 of the GNU AGPL-3.0.
