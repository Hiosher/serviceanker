# ServiceAnker – Schnellstart & Deployment (Docker)

#### Projektübersicht  
Dieses Projekt implementiert ein ITSM/CMDB-System mit Fokus auf **Sicherheit**, **Offenheit** und **Skalierbarkeit**. Es basiert auf einer strikten Architektur, die im Detail in der [Vollständigen Technischen Dokumentation](docs/TECHNICAL_DOCUMENTATION.md), den [Spezifikationen](docs/specifications_v3.md) sowie den [Architekturregeln](docs/architecture_decisions.md) definiert ist.

---

## 📚 Technische Dokumentation & Entwickler-Tools

* **Gesamtdokumentation:** Die vollständige Architektur, Datenmodelle, APIs, Sicherheitskonzepte und CLI-Worker sind dokumentiert in:  
  👉 **[`docs/TECHNICAL_DOCUMENTATION.md`](docs/TECHNICAL_DOCUMENTATION.md)**
* **Administrator-Handbuch:** Ein umfassender Leitfaden zur Konfiguration, Benutzer- und Rollenverwaltung, ESM, IRM, CMDB, E-Mail und Systemwartung:  
  👉 **[`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md)**
* **Benutzer-Handbuch:** Ausführliche Anleitung für Endanwender (Störungen, Serviceanfragen, CSAT), Bearbeiter (Tickets, SLAs, CIs), Genehmigende (CAB, Anträge) und Revisoren:  
  👉 **[`docs/USER_MANUAL.md`](docs/USER_MANUAL.md)**
* **Sicherheits- & Härtungsleitfaden:** Produktionshärtung (Docker, Apache/IIS, RDBMS Least-Privilege, SSRF, CSP, TLS) und Meldung von Sicherheitslücken:  
  👉 **[`docs/hardening.md`](docs/hardening.md)** & **[`SECURITY.md`](SECURITY.md)**
* **Documentation-as-Code & Security-Validierung:**  
  Das Repository erzwingt, dass Gesamtdokumentation, Handbücher, GUI-Richtlinien und zentrale Sicherheits-Invarianten bei Code-Änderungen stets aktuell gehalten werden:
  ```bash
  # Dokumentations-Integrität validieren (prüft Tech-Doku, Admin-Handbuch & Benutzer-Handbuch)
  php bin/verify_docs.php

  # Gesamte Test-Suite ausführen
  php bin/test.php

  # Git-Hooks aktivieren (verhindert undokumentierte Commits)
  git config core.hooksPath .githooks
  ```

---

## 1. Systemvoraussetzungen

Bevor Sie das Deployment starten, stellen Sie sicher, dass die Voraussetzungen für Ihr Betriebssystem erfüllt sind:

### Allgemeine Voraussetzungen
* **Docker & Docker Compose:** Docker Engine 24+ oder Docker Desktop 4.20+ mit Docker Compose v2 (`docker compose`).
* **Hardware-Ressourcen:** Mind. 2 GB freier RAM (4 GB empfohlen) sowie ca. 2 GB freier Festplattenspeicher für Container-Images & Datenbank-Volumes.
* **Netzwerk:** Standardmäßig `8080` (Web-App), `3306` (MySQL) sowie `8025`/`1025` (Mailpit). *(Eventuelle Port-Konflikte werden von den Deployment-Skripten automatisch abgefangen).*

### Plattformspezifische Voraussetzungen
| Plattform | Voraussetzungen & Besonderheiten |
| :--- | :--- |
| **Linux** (Ubuntu, Debian, Fedora, Arch etc.) | • Docker Engine & Docker Compose Plugin installiert (`docker compose version`)<br>• Benutzer in der Docker-Gruppe (`sudo usermod -aG docker $USER`), um Befehle ohne `sudo` auszuführen<br>• `bash` und gesetzte Ausführungsrechte (`chmod +x deploy.sh`) |
| **macOS** (Intel & Apple Silicon M1/M2/M3/M4) | • **Docker Desktop für Mac** installiert und gestartet<br>• Standard-Terminal (`zsh` oder `bash`) |
| **Windows** (Windows 10 ab Build 19041 / Windows 11) | • **Docker Desktop für Windows** installiert und gestartet<br>• Windows-Features: WSL 2 (empfohlen) oder Hyper-V aktiviert<br>• PowerShell 5.1 oder 7+ (auf Windows 10/11 standardmäßig vorinstalliert)<br>• Keine Admin-Rechte für `deploy.bat` erforderlich |
| **WSL 2** (Windows Subsystem for Linux) | • Linux-Distribution (z. B. Ubuntu 22.04 / 24.04 LTS)<br>• In Docker Desktop aktiviert: *Settings → Resources → WSL Integration → [x] Enable integration with default / distro*<br>• Ausführung erfolgt transparent wie unter nativem Linux |

---

## 2. One-Command-Start (Zero-Touch Deployment)

### Linux / macOS / WSL2:
```bash
./deploy.sh
```

### Windows (Eingabeaufforderung / PowerShell / Explorer):
* **Per Doppelklick:** Einfach `deploy.bat` im Datei-Explorer doppelklicken.
* **Oder im Terminal:**
  ```powershell
  .\deploy.ps1
  ```
---

Die Deployment-Skripte führen vorab automatische Pre-Flight-Checks durch:
* **Port-Konflikt-Prüfung:** Erkennt belegte Host-Ports (Web-App, MySQL, Mailpit) und schlägt automatisch freie Ausweich-Ports vor.
* **Sicherheits-Setup:** Ermöglicht die interaktive Vergabe eines individuellen Datenbank-Passworts oder das Beibehalten der Standard-Vorgaben.
* **Automatisierter Start:** Startet anschließend `docker compose up -d --build`.

*(Alternativ weiterhin manuell startbar via `docker compose up -d --build`)*

### Native / Bare-Metal Installation (ohne Docker)
Für den nativen Betrieb auf Linux-Servern oder VMs ohne Docker (Debian, Ubuntu, RHEL/Rocky Linux):
```bash
# Geführter interaktiver Setup-Assistent:
./deploy.sh --bare-metal

# Oder direkt via CLI:
php cli/setup_baremetal.php

# Pre-Flight-Systemprüfung ohne Änderungen ausführen:
php cli/setup_baremetal.php --check
```
Der Assistent validiert die PHP-Laufzeit (mind. PHP 8.2), prüft alle Datenbanktreiber & Extensions, testet die Datenbankverbindung, führt Migrationen durch und generiert gehärtete VirtualHost-Dateien für Apache 2.4, Nginx sowie Systemd-Worker-Units in `storage/install/`.

Beim Start erledigt der Container-Entrypoint automatisch:
1. Warten auf den MySQL-Healthcheck (`service_healthy`).
2. Setzen der Schreibberechtigungen für `storage/attachments`, `storage/exports` und `storage/logs`.
3. Ausführen aller neuen SQL-Migrationen (`cli/migrate.php`, gesteuert über `AUTO_MIGRATE=true`).
4. Synchronisieren der 7 ITIL-Standardrollen, Berechtigungen und optionalen Test-Benutzer (`cli/seed.php`, gesteuert über `AUTO_SEED=true` und `SEED_TEST_DATA`).
5. Starten des Hintergrund-Workers (`serviceanker_worker`) für SLA-Überwachung, IMAP-Ingest, SMTP-Queue und DSGVO-Bereinigung.

---

## 3. Erreichbarkeit & Zugangsdaten

* **ServiceAnker Web-App:** [http://localhost:8080](http://localhost:8080)
* **Mailpit (Webmail-Testoberfläche):** [http://localhost:8025](http://localhost:8025)
* **MySQL (extern z. B. via DBeaver / TablePlus / DataGrip):**
  * **Host:** `127.0.0.1` | **Port:** `3306`
  * **Datenbank:** `serviceanker`
  * **User:** `serviceanker_user` | **Dev-Passwort:** `secret_password`

> [!WARNING]
> **Nur für lokale Entwicklung (`APP_ENV=local` & `SEED_TEST_DATA=true`):** Die Werte `secret_password`, `root_secret` und `Password123!` sind reine Entwicklungs-Defaults. Im Produktivbetrieb (`APP_ENV=production`) verweigern Container-Entrypoint, Datenbankverbindung und Seeder den Start mit Standard-Passwörtern oder fehlendem `APP_KEY` strikt (`docs/hardening.md`). Ohne gesetztes `ADMIN_INITIAL_PASSWORD` generiert das Seeding automatisch ein zufälliges Einmalpasswort.

### Standard-Testkonten (nur aktiv bei `SEED_TEST_DATA=true`, Dev-Passwort: `Password123!`)
| Rolle | Benutzername | E-Mail |
| :--- | :--- | :--- |
| **Admin** | `admin` | `admin@serviceanker.local` |
| **Revisor (Read-Only)** | `revisor` | `revisor@serviceanker.local` |
| **Teamlead** | `teamlead` | `teamlead@serviceanker.local` |
| **Agent** | `agent` | `agent@serviceanker.local` |
| **Approver / CAB** | `approver` | `approver@serviceanker.local` |
| **Requester** | `requester` | `requester@serviceanker.local` |

---

## 4. Nützliche CLI-Befehle (optional)

```bash
# Logs von Web-App und Hintergrund-Worker verfolgen
docker compose logs -f app worker

# Migrationen oder Seeder manuell ausführen
docker compose exec app php cli/migrate.php
docker compose exec app php cli/seed.php
```

---

#### Technische Architektur  
- **Backend:** PHP 8.4 (Docker-Standard) / PHP 8.2+ mit strikter Typisierung, PSR-Standards und einer MVC-Architektur mit eigenständigem Service-Layer.  
- **Datenbank:** MySQL 8.4 LTS (InnoDB-Engine, JSON-Spalten für flexible Formulare, Fulltext-Indizes).  
- **Frontend:** HTML5, CSS (Custom Properties), Vanilla JS (ES6+) und Fetch API für Echtzeit-Interaktionen.  
- **Infrastruktur:** CLI-basierte PHP-Worker für SLA-Überwachung, E-Mail-Ingest (IMAP) und asynchronen E-Mail-Versand über eine SMTP-Queue.  

---

#### Sicherheitskonzepte  
- **Dateispeicherung:** Dateien werden außerhalb des `public/`-Webroots unter einem zufälligen UUID-Dateinamen gespeichert. Der Original-Name wird nur in der Datenbank gehalten.  
- **Controller-basierte Abrufe:** Dateien werden über authentifizierte Controller-Endpoints mit sicheren Headern (`Content-Disposition`, `X-Content-Type-Options: nosniff`) abgerufen.  
- **XSS-Schutz:** Dynamische Ausgaben in HTML-Templates werden zentral über `e($value)` escaped (`htmlspecialchars`). Für JavaScript-Kontext wird `json_encode` mit Flags verwendet.  
- **DSGVO-Konformität:** Automatisierte Pseudonymisierungs-Routinen für Altdaten.  

---

#### Meilensteine & Features  
- **Compliance-Basis:** Relationales MySQL-Schema (3NF), Authentifizierung, RBAC-Rollenmodell (*Requester, Agent, Admin*) und zentraler Router.  
- **Enterprise-Funktionen:** Echtzeit-KPI-Dashboards (MTTR, SLA-Erfüllungsgrad), Revisor-Ansicht (Read-Only) und Berichte in PDF/CSV.  
- **Architektur:** Strikte Trennung von Models, Repositories und Services.  

---

#### Hinweise  
- **Zukünftige Erweiterungen:** Durch die modulare Architektur und den Einsatz von PHP-Workers ist Skalierbarkeit gewährleistet.  
