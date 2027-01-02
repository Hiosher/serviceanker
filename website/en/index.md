---
title: ServiceAnker – Open-Source Enterprise ITSM, CMDB, IRM, Vulnerability Management & IT Governance
description: Self-hosted, zero-dependency PHP 8.2+ ITSM, CMDB, IRM, Vulnerability Management, SAM and Application Procurement platform under GNU AGPL-3.0-or-later.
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
    <span class="sa-pill">Multilingual (DE &amp; EN)</span>
    <span class="sa-pill">GDPR, NIS2 &amp; BSI Compliant</span>
  </div>
  <h1>ServiceAnker</h1>
  <p>
    A secure, modular, self-hosted <strong>Enterprise ITSM</strong>, <strong>CMDB &amp; SACM</strong>,
    <strong>Vulnerability Management</strong>, <strong>Identity &amp; Rights Management (IRM)</strong>,
    <strong>Contract &amp; License Management (SAM)</strong>, and <strong>Application Procurement</strong> platform
    aligned with ITIL v4 — engineered in pure PHP 8.2+ with zero Composer, npm, or external CDN dependencies.
  </p>
  <div class="sa-hero-actions">
    <a class="sa-btn sa-btn-primary" href="https://demo.serviceanker.org" target="_blank" rel="noopener noreferrer">
      Try Live Demo
    </a>
    <a class="sa-btn sa-btn-secondary" href="manual/user/USER_MANUAL/">
      Online Documentation
    </a>
    <a class="sa-btn sa-btn-secondary" href="https://github.com/Hiosher/serviceanker" target="_blank" rel="noopener noreferrer">
      Source Code on GitHub
    </a>
    <a class="sa-btn sa-btn-ghost" href="/">
      Deutsche Version
    </a>
  </div>
</div>

## Core Modules

Every functional domain can be enabled or disabled individually via feature toggles (admin UI protected by dual control or `.env`):

<div class="sa-grid" markdown="0">
  <div class="sa-card">
    <h3>Service Desk &amp; Ticketing</h3>
    <p>Strict Incident vs. Service Request separation, guided 3-step incident intake with CI 1st/2nd-level routing, role-adaptive dashboard, central 5-domain approval hub, dynamic service catalog, self-service orders, co-requesters &amp; on-behalf-of reporting, follow-ups &amp; snooze, auto-close, reclassification with number aliases, business-hour net SLA engine with holidays, canned responses, 1-click macros, real-time collision detection, unified 2-tier table standard with adaptive viewport pagination &amp; fullscreen mode, universal scroll preservation, and multi-tenant service centers with scoped teamlead governance and confidentiality isolation.</p>
  </div>
  <div class="sa-card">
    <h3>Change, Problem &amp; Major Incidents</h3>
    <p>Standalone Change Enablement with CAB approvals, risk matrix and change calendar; Problem Management with 5-Why RCA and KEDB; Major Incident War Room; plus an integrated status page with maintenance windows.</p>
  </div>
  <div class="sa-card">
    <h3>CMDB, SACM &amp; SAM</h3>
    <p>Custom CI device types, dynamic templates &amp; configurable numbering schemes, hierarchical locations &amp; personal device assignments, interactive topology &amp; blast-radius visualization, printable QR/barcode labels, Discovery REST API, SBOM software inventory (CycloneDX/SPDX) with Linux SBOM generator &amp; fleet ingest, configurable CMDB &amp; contract health policies, baselines &amp; drift audits, bidirectional i-doit connector, IT contracts with document management (90/60/30-day alerts), software license pools, and DIN-66399 disposal records.</p>
  </div>
  <div class="sa-card">
    <h3>Vulnerability Management</h3>
    <p>Public feeds (CERT-Bund/BSI WID CSAF 2.0 &amp; RSS, CISA KEV, NVD 2.0, FIRST EPSS, OSV.dev with distro-aware version matching &amp; air-gap offline bundles), 8 external scanner adapters (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh, SARIF, CSV, JSON), CMDB/SBOM/watchlist correlation &amp; recorrelation, vendor/product bulk triage, time-bound exclusion rules, shadow-IT queue, context risk scoring, remediation SLAs, 4-eyes exceptions, closed-loop ITSM, compliance PDF, and OpenVEX/CSAF VEX exports.</p>
  </div>
  <div class="sa-card">
    <h3>Identity &amp; Rights Management (IRM)</h3>
    <p>Org chart, job positions &amp; JML workflows (Mover/Leaver), target permission blueprints, target-vs-actual reconciliation, recipient-first access requests, centrally controllable business-owner self-grant with forced manual fulfillment tickets, built-in ServiceAnker connector with 4-eyes bridge &amp; live actual snapshot, scheduled &amp; two-phase combined recertification campaigns with Soll-Soll capture, LDAP &amp; webhook provisioning, and SCIM 2.0 API.</p>
  </div>
  <div class="sa-card">
    <h3>Application Procurement</h3>
    <p>Visual DAG blueprint designer with parallel and conditional review gates (InfoSec, Data Protection, Works Council, IT), QA test protocols, vendor email threading, 1-click go-live transition, and zero-dependency native PDF compliance dossiers with SHA-256 seals.</p>
  </div>
  <div class="sa-card">
    <h3>Knowledge, Email &amp; On-Premise AI</h3>
    <p>Knowledge Base with live ticket deflection, multi-mailbox ingest (IMAP &amp; MS Graph) with RFC 8601 mail auth, default sender mailbox check &amp; ingest quarantine, asynchronous SMTP queue with multilingual system templates, webhooks, CSAT feedback loops, and optional on-premise LLM assistants (Ollama-first, human-in-the-loop).</p>
  </div>
  <div class="sa-card">
    <h3>Security, Audit &amp; Compliance</h3>
    <p>Fine-grained RBAC including read-only Auditor &amp; Evidence Hub, central Access &amp; Organization Governance Overview (360° user inspector, impact analysis &amp; conflict diagnostics), standalone custom groups &amp; bulk role assignment, append-only audit trail (<code>TIMESTAMP(3)</code>), dual control (4-eyes principle) with self-approval prevention, LDAP/AD, OIDC SSO, TOTP MFA, AES-256-GCM secrets-at-rest, lazy sessions &amp; granular machine API scopes, Web GUI system log viewer (4-eyes), dual-mode Corporate Design Studio &amp; white-labeling, automatic log rotation, read-only hardening diagnostics, and GDPR anonymization.</p>
  </div>
  <div class="sa-card">
    <h3>Zero-Dependency, Multi-DBMS &amp; Data Packages</h3>
    <p>Zero external frameworks, no <code>vendor/</code>, no <code>node_modules/</code>, no external CDNs — including dynamic SVG diagrams, a binding SemVer 2.0.0 / Public API policy, and cross-domain Import/Export across all 7 domains (16 target entities) with granular target-object permissions, 1-click samples, and portable ZIP/JSON data packages. One fully air-gapped-ready codebase for MySQL/MariaDB, PostgreSQL, and MS SQL Server with native German &amp; English UI, emails, exports, AI prompts, and manuals.</p>
  </div>
</div>

## Public Live Demo

<div class="sa-demo-box" markdown="1">
Explore ServiceAnker directly in your browser at **[demo.serviceanker.org](https://demo.serviceanker.org)** with **1-click role login** across all six ITIL standard roles (*Requester, Agent, Teamlead, Approver, Auditor/Revisor, Admin*), an in-app role switcher banner, and instant **DE / EN language switching**.

* **Automatic Reset:** Resets daily around 03:00 CET/CEST to a clean sample dataset.
* **Hardened Sandbox:** Outbound emails, webhooks, external integrations, demo account mutations, maintenance mode, and live DB migrations are disabled in demo mode.
</div>

## Quickstart (Self-Hosting)

=== "Docker (Linux / macOS / WSL2)"

    ```bash
    git clone https://github.com/Hiosher/serviceanker.git
    cd serviceanker
    ./deploy.sh
    ```

=== "Docker Production Override"

    ```bash
    docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
    ```

=== "Windows (Docker or IIS/FastCGI)"

    ```powershell
    git clone https://github.com/Hiosher/serviceanker.git
    cd serviceanker
    .\deploy.ps1
    ```

=== "Native Linux (Bare-Metal)"

    ```bash
    ./deploy.sh --bare-metal
    # or directly via CLI (supports --locale=en):
    php cli/setup_baremetal.php --locale=en
    ```

All details on system requirements, reverse-proxy setup, least-privilege database role separation (3-user model), and operations are covered in the **[Technical Documentation](architecture/TECHNICAL_DOCUMENTATION.md)** and the **[Production Hardening Guide](architecture/hardening.md)**.

## Quick Links to Documentation

| Section | Content | Entry Point |
| :--- | :--- | :--- |
| **User & Role Manuals** | Guides for requesters, agents, approvers, auditors & all 16 modules | [Open User Manual](manual/user/USER_MANUAL.md) |
| **Administrator Manual** | Setup, RBAC, modules, email, CMDB, vulnerability management, IRM, procurement & maintenance | [Open Admin Manual](manual/admin/ADMIN_MANUAL.md) |
| **Architecture, RBAC & Hardening** | Architecture, services, migrations, permission matrix & hardening | [Open Technical Docs](architecture/TECHNICAL_DOCUMENTATION.md) |
| **Contributing & License** | Contributing (DCO & Translation-as-Code), Security Policy & GNU AGPL-3.0 | [Open License & Legal](project/LICENSE.md) |

## Free Software & Community

ServiceAnker is Free Software licensed under the **[GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)](project/LICENSE.md)**. Contributions require a Developer Certificate of Origin sign-off (`git commit -s`) — see our [Contributing Guide](project/CONTRIBUTING.md) and [Security Policy](project/SECURITY.md).
