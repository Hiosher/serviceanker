# [F-059] Natives Windows Server Deployment mit IIS 10+, PHP-FastCGI & Windows Task Scheduler

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Release & Deployment Management, Service Design, Service Configuration Management, Information Security Management
* **Verwandte Features:** F-016 (Externe Unternehmens-Datenbanken), F-020 (Nativer Bare-Metal- & On-Premises-Setup-Assistent), F-030 (Datenbank-Privilegien-Trennung & Audit-Härtung), F-034 (SCIM 2.0 Provisioning API)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Viele Unternehmen, Behörden und Gesundheitseinrichtungen betreiben ihre Serverinfrastruktur homogen auf **Microsoft Windows Server (2019 / 2022 / 2025)** mit **Internet Information Services (IIS 10+)**, Active Directory / Entra ID und Microsoft SQL Server. In diesen Umgebungen ist der Betrieb von Docker Desktop auf Windows Server aus Lizenz-, Support- und Sicherheitsgründen häufig untersagt, während Linux-VMs zusätzlichen Betriebsaufwand bedeuten würden.

Da ServiceAnker im Backend-Kern konsequent als Zero-Dependency-Architektur aufgebaut ist und Microsoft SQL Server (`pdo_sqlsrv`), PostgreSQL (`pdo_pgsql`) sowie MySQL (`pdo_mysql`) bereits nativ unterstützt, soll neben dem Linux-Bare-Metal-Stack (`F-020`) ein vollwertiges, gehärtetes **Windows Server Deployment mit IIS und PHP (Non-Thread-Safe via FastCGI)** bereitgestellt werden.

### User Stories
* **Als Windows-Systemadministrator** möchte ich in `deploy.ps1` (bzw. `deploy.bat`) direkt zwischen einem Docker-Deployment und einer nativen Windows-Server-Installation (IIS & FastCGI) wählen können, damit ich ServiceAnker ohne Docker-Abhängigkeit auf einem Windows Server in Betrieb nehmen kann.
* **Als IT-Sicherheitsbeauftragter (ISB)** möchte ich eine produktionsfertig gehärtete `public/web.config` (mit URL-Rewrite, Request-Filtering, Sperre sensibler Dateierweiterungen/Verzeichnisse, Deaktivierung des `Server`-Headers und vollständigen Security-Headern analog zu `public/.htaccess` und `docker/apache-security.conf`) sowie ein isoliertes Berechtigungskonzept (`IIS AppPool\<SiteName>`, Read-Only auf Code, Schreibzugriff nur auf `storage\`), damit alle BSI-/CIS-Härtungsvorgaben auch unter IIS erfüllt werden.
* **Als DevOps-/Plattform-Engineer** möchte ich, dass der Setup-Assistent (`BareMetalSetupService` / `cli/setup_baremetal.php`) neben den Linux-Artefakten auch direkt ausführbare Windows-/IIS-Konfigurationsdateien in `storage/install/` erzeugt (`serviceanker-iis-setup.ps1`, `serviceanker-windows-worker-tasks.ps1`, `serviceanker-php-iis.ini`, `serviceanker-web.config`) und `bin/worker.php` sowohl einen Einmaldurchlauf (`run-all`) für die Windows-Aufgabenplanung als auch einen Dauerläufer-Modus (`daemon`) für Windows-Dienste unterstützt.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen in der Datenbank eingeführt, da das Deployment auf Betriebssystem-/CLI-Ebene stattfindet:

| Rolle / Kontext | Berechtigung / Ausführung | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Systemadministrator (Windows Host / CLI)** | Ausführung von `deploy.ps1` / `cli/setup_baremetal.php` sowie der generierten PowerShell-Provisioning-Skripte (`Run as Administrator`) | – |
| **Admin (WebGUI)** | Überwachung von Webserver-SAPI (`cgi-fcgi`), PHP-Runtime, Datenbank und Hintergrund-Workern unter `/admin/system` (`SystemHealthService`) | – |
| **Teamlead / Agent / Approver / Requester / Revisor** | Keine Änderung | – |

---

## 3. Datenbank-Design & Migrationen

Es sind keine neuen SQL-Migrationen erforderlich. Die bestehende Multi-RDBMS-Schicht (`mysql`, `pgsql`, `sqlsrv`) sowie der SQL-Grant-Generator (`bin/generate_db_grants.php --driver=sqlsrv`) werden unverändert genutzt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`, typisierte `readonly class` DTOs):

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `BareMetalSetupConfigDto`: Erweiterung um optionale Windows-/IIS-Parameter mit abwärtskompatiblen Standardwerten:
    * `string $phpCgiPath = 'C:\Program Files\PHP\v8.4\php-cgi.exe'` (Pfad zur `php-cgi.exe` für das IIS-FastCGI-Mapping)
    * `string $iisSiteName = 'ServiceAnker'` (Name der IIS-Website und des zugehörigen Application Pools)
    * `string $iisCertThumbprint = ''` (Optionaler Zertifikats-Thumbprint aus `Cert:\LocalMachine\My` für direktes HTTPS-Binding im IIS)
  * `GeneratedConfigFilesDto`: Erweiterung um die generierten Windows-/IIS-Konfigurationsinhalte:
    * `string $iisWebConfig` (`serviceanker-web.config` – gehärtete IIS-Konfiguration für `public/web.config`)
    * `string $iisProvisioningScript` (`serviceanker-iis-setup.ps1` – PowerShell-Skript für IIS-AppPool, FastCGI-Pool-Tuning, Site-Binding, URL-Rewrite-Servervariablen und `icacls` NTFS-Härtung)
    * `string $windowsWorkerTaskScript` (`serviceanker-windows-worker-tasks.ps1` – PowerShell-Skript zur Registrierung der geplanten Aufgaben im Windows Task Scheduler)
    * `string $phpWindowsIni` (`serviceanker-php-iis.ini` – gehärtetes PHP-INI-Profil für Windows/FastCGI inkl. `cgi.force_redirect=0`, `fastcgi.impersonate=1`, `fastcgi.logging=0`, `open_basedir`, `disable_functions`)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffene Services & Core-Komponenten:**
  * `App\Core\Request`:
    * Robuste Auswertung von Request-URIs und Headern unter IIS/FastCGI (`HTTP_X_ORIGINAL_URL`, `UNENCODED_URL` als Fallback in `path()`, `REDIRECT_HTTP_*` als Fallback in `header()`, damit u. a. `Authorization: Bearer ...` für SCIM 2.0 unter IIS/FastCGI zuverlässig aufgelöst wird).
  * `App\Services\BareMetalSetupService`:
    * `detectPhpCgiPath(): string`: Automatische Erkennung von `php-cgi.exe` relativ zu `PHP_BINARY` bzw. in typischen Windows-Installationspfaden (`C:\Program Files\PHP\v8.4\php-cgi.exe`, `C:\PHP\php-cgi.exe`).
    * `generateConfigurations(BareMetalSetupConfigDto $config): GeneratedConfigFilesDto`: Erzeugt neben Apache, Nginx, Systemd, Cron und Logrotate nun auch die vier Windows-Server-/IIS-Artefakte (`iisWebConfig`, `iisProvisioningScript`, `windowsWorkerTaskScript`, `phpWindowsIni`).
    * `writeConfigFiles(...)`: Schreibt alle 9 Konfigurationsdateien nach `storage/install/`.
    * `createInstallationReport(...)`: Berücksichtigt bei `webServerType === 'iis'` die Windows-Server-/IIS-spezifischen Inbetriebnahmeschritte im generierten Installationsbericht (`installation_report.md` / `.json`).
  * `App\Services\SystemHealthService`:
    * Saubere Erkennung von Microsoft-IIS (`$_SERVER['SERVER_SOFTWARE']`) und `cgi-fcgi` in der Systemdiagnose.

---

## 6. Controller, Views, CLI & Deployment-Artefakte

* **Gehärtete IIS-Konfiguration (`public/web.config`):**
  * Deaktiviert Verzeichnislisting (`<directoryBrowse enabled="false" />`).
  * Entfernt `Server`-Header (`<requestFiltering removeServerHeader="true">`) und `X-Powered-By`.
  * Begrenzt Request-Größe auf 25 MB (`maxAllowedContentLength="26214400"`).
  * Erlaubt ausschließlich die HTTP-Methoden `GET, POST, HEAD, OPTIONS, PUT, PATCH, DELETE`.
  * Blockiert sensible Dateierweiterungen (`.env`, `.sql`, `.bak`, `.old`, `.orig`, `.swp`, `.log`, `.lock`, `.md`, `.dist`, `.ini`, `.yml`, `.yaml`, `.sh`, `.ps1`, `.bat`) und versteckte Segmente (`storage`, `app`, `database`, `cli`, `bin`, `tests`, `docs`, `views`, `.git`, `.svn`, `.hg`).
  * Definiert URL-Rewrite-Regeln zum Durchreichen von `HTTP_AUTHORIZATION`, zum Sperren von Dotfiles (`^\.(?!well-known)`) und zum Front-Controller-Routing auf `index.php`.
  * Setzt alle verbindlichen Security-Header (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, `Content-Security-Policy`).
* **Universal Worker (`bin/worker.php`):**
  * Neue Kommandos `run-all` (führt alle periodischen Cron-Worker in einem Durchlauf aus, inkl. Prüfung auf `storage/maintenance.flag` – ideal für den 1-Minuten-Takt der Windows-Aufgabenplanung), `daemon` (Endlosschleife mit konfigurierbarem `WORKER_INTERVAL_SECONDS` und 24h-DSGVO-Zyklus für Windows-Dienste oder Systemd) sowie Einzelkommandos für `contract:monitor`, `cmdb:sync`, `sacm:audit` und `procurement:sla`.
* **CLI-Assistent (`cli/setup_baremetal.php`) & Windows-Deployer (`deploy.ps1`):**
  * `cli/setup_baremetal.php` bietet die Auswahl des Ziel-Webservers (`apache`, `nginx`, `iis`), erkennt unter Windows automatisch `php-cgi.exe`, fragt IIS-Site-Name und optionalen Zertifikats-Thumbprint ab und gibt maßgeschneiderte PowerShell-Befehle zur Inbetriebnahme aus.
  * `deploy.ps1` unterstützt den Schalter `-BareMetal` (`--bare-metal`) sowie eine interaktive Auswahl zwischen `[1] Docker Compose Deployment (Docker Desktop)` und `[2] Native Windows Server / IIS & FastCGI Installation (Guided Wizard)`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten und neuen PHP-Dateien.
- [x] `public/web.config` ist valides XML und enthält alle Rewrite-, Request-Filtering- und Security-Header-Direktiven analog zu `.htaccess` und `docker/apache-security.conf`.
- [x] `BareMetalSetupService` generiert und persistiert die IIS-/Windows-Konfigurationsdateien (`serviceanker-web.config`, `serviceanker-iis-setup.ps1`, `serviceanker-windows-worker-tasks.ps1`, `serviceanker-php-iis.ini`).
- [x] `bin/worker.php` unterstützt `run-all` und `daemon` inkl. Wartungsmodus-Prüfung (`storage/maintenance.flag`).
- [x] `Request::path()` und `Request::header()` lösen IIS/FastCGI-Servervariablen (`HTTP_X_ORIGINAL_URL`, `UNENCODED_URL`, `REDIRECT_HTTP_AUTHORIZATION`) zuverlässig auf.
- [x] Automatisierte Unit-Tests (`tests/Unit/BareMetalSetupServiceTest.php`, `tests/Unit/RequestTest.php`) und `php bin/verify_docs.php` laufen fehlerfrei durch.
