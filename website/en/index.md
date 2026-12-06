---
title: ServiceAnker – Open-Source Enterprise ITSM, CMDB, IRM & IT Governance
description: Self-hosted, zero-dependency PHP 8.2+ ITSM, CMDB, IRM, SAM and Application Procurement platform under GNU AGPL-3.0-or-later.
hide:
  - navigation
  - toc
---

<div class="sa-hero" markdown="0">
  <div class="sa-hero-badges">
    <span class="sa-pill">GNU AGPL-3.0-or-later</span>
    <span class="sa-pill">Zero Dependencies</span>
    <span class="sa-pill">PHP 8.2+ &middot; Docker PHP 8.4</span>
    <span class="sa-pill">MySQL &middot; PostgreSQL &middot; MS SQL</span>
    <span class="sa-pill">GDPR / BSI Compliant</span>
  </div>
  <h1>ServiceAnker</h1>
  <p>
    A secure, modular, self-hosted <strong>Enterprise ITSM</strong>, <strong>CMDB &amp; SACM</strong>,
    <strong>Identity &amp; Rights Management (IRM)</strong>, <strong>Contract &amp; License Management (SAM)</strong>,
    and <strong>Application Procurement</strong> platform aligned with ITIL v4 — engineered in pure PHP 8.2+
    with zero Composer, npm, or external CDN dependencies.
  </p>
  <div class="sa-hero-actions">
    <a class="sa-btn sa-btn-primary" href="https://demo.serviceanker.org" target="_blank" rel="noopener noreferrer">
      Try Live Demo
    </a>
    <a class="sa-btn sa-btn-secondary" href="https://github.com/Hiosher/serviceanker" target="_blank" rel="noopener noreferrer">
      Source Code on GitHub
    </a>
    <a class="sa-btn sa-btn-secondary" href="../technik/TECHNICAL_DOCUMENTATION/">
      Documentation (DE)
    </a>
    <a class="sa-btn sa-btn-ghost" href="../">
      Deutsche Startseite
    </a>
  </div>
</div>

!!! note "Language Note"
    The ServiceAnker web interface and full operational manuals are currently **German-first**, tailored for DACH enterprises and public-sector organizations. All source code, architecture documentation, Docker stacks, and the live demo are publicly available under **GNU AGPL-3.0-or-later**.

## Core Modules

Every functional domain can be enabled or disabled individually via feature toggles (admin UI protected by dual control or `.env`):

<div class="sa-grid" markdown="0">
  <div class="sa-card">
    <h3>Service Desk &amp; Ticketing</h3>
    <p>Strict Incident vs. Service Request separation, dynamic service catalog, self-service orders, business-hour net SLA engine with holidays, canned responses, 1-click macros, real-time collision detection, and multi-tenant service centers with confidentiality isolation.</p>
  </div>
  <div class="sa-card">
    <h3>Change, Problem &amp; Major Incidents</h3>
    <p>Standalone Change Enablement with CAB approvals, risk matrix and change calendar; Problem Management with 5-Why RCA and KEDB; Major Incident War Room; plus an integrated status page with maintenance windows.</p>
  </div>
  <div class="sa-card">
    <h3>CMDB, SACM &amp; SAM</h3>
    <p>Dynamic CI type templates, interactive topology &amp; blast-radius visualization, printable QR/barcode labels, Discovery REST API, configuration baselines &amp; drift audits, bidirectional i-doit connector, IT contracts (90/60/30-day alerts), software license pools, and DIN-66399 disposal records.</p>
  </div>
  <div class="sa-card">
    <h3>Identity &amp; Rights Management (IRM)</h3>
    <p>Org chart, job positions, target permission blueprints, target-vs-actual reconciliation, access lifecycle workflows, recertification campaigns, LDAP provisioning, and SCIM 2.0 API.</p>
  </div>
  <div class="sa-card">
    <h3>Application Procurement</h3>
    <p>Visual DAG blueprint designer with parallel and conditional review gates (InfoSec, Data Protection, Works Council, IT), QA test protocols, vendor email threading, 1-click go-live transition, and zero-dependency native PDF compliance dossiers with SHA-256 seals.</p>
  </div>
  <div class="sa-card">
    <h3>Security, Audit &amp; On-Premise AI</h3>
    <p>Fine-grained RBAC including read-only Auditor role, append-only audit trail (<code>TIMESTAMP(3)</code>), dual control (4-eyes principle) with self-approval prevention, LDAP/AD, OIDC SSO, TOTP MFA, AES-256-GCM secrets-at-rest, GDPR anonymization, and optional local Ollama LLM assistants (strictly human-in-the-loop).</p>
  </div>
</div>

## Why ServiceAnker?

* **Zero External Dependencies:** No external PHP frameworks, no `vendor/`, no `node_modules/`, no external icon fonts or CDNs — built for air-gapped, high-security, and privacy-first deployments.
* **Portable Multi-DBMS Codebase:** Runs natively on **MySQL 8.4 / MariaDB**, **PostgreSQL 14+**, and **Microsoft SQL Server** with a guided live migration assistant and least-privilege database role generator.
* **Security by Design:** Fail-closed authentication and production secrets, centralized SSRF protection (`UrlSafetyValidator`), strict CSP (`script-src 'self'` without `'unsafe-inline'`), UUID-based attachment storage outside `public/`, and automated documentation/security CI verification (`php bin/verify_docs.php`).

## Public Live Demo

<div class="sa-demo-box" markdown="1">
Explore ServiceAnker directly in your browser at **[demo.serviceanker.org](https://demo.serviceanker.org)** with **1-click role login** across all six ITIL standard roles (*Requester, Agent, Teamlead, Approver, Auditor/Revisor, Admin*) and an in-app role switcher banner.

* **Automatic Reset:** Resets daily at 03:00 CET to a clean sample dataset.
* **Hardened Sandbox:** Outbound emails, webhooks, external integrations, demo account mutations, maintenance mode, and live DB migrations are disabled in demo mode.
</div>

## Quickstart

```bash
git clone https://github.com/Hiosher/serviceanker.git
cd serviceanker
./deploy.sh
```

For hardened production Docker deployments (read-only container filesystem behind a TLS reverse proxy):

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Native Linux Bare-Metal (`./deploy.sh --bare-metal`) and Windows Server IIS/FastCGI (`.\deploy.ps1 --iis`) setup assistants are included out of the box.

## License & Contributing

ServiceAnker is Free Software licensed under the **[GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)](../projekt/LICENSE.md)**. Contributions require a Developer Certificate of Origin sign-off (`git commit -s`) — see our [Contributing Guide](../projekt/CONTRIBUTING.md) and [Security Policy](../projekt/SECURITY.md).
