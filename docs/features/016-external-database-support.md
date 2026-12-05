# [F-016] Externe Unternehmens-Datenbanken (MS-SQL, PostgreSQL, MySQL/MariaDB) & Live-Migrationsassistent

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Design, Information Security Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-004 (Rollen & Rechte), F-006 (Mail Administration & Monitor), F-009 (Status-Page & Wartungsfenster)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ServiceAnker setzt standardmäßig auf eine containerisierte MySQL-8.4-Instanz im Docker Compose Verbund. In größeren Unternehmen und Enterprise-Infrastrukturen existieren jedoch strikte Sicherheits-, Compliance- und Betriebsvorgaben:
1. **Keine isolierten Container-Datenbanken:** Vorgeschriebene Nutzung zentraler, geclusterter Datenbanken (z. B. Microsoft SQL Server AlwaysOn Availability Groups, Azure SQL, PostgreSQL-HA-Cluster oder zentrale MariaDB-Galera-Cluster).
2. **Zentrale Datensicherung & Hochverfügbarkeit:** Backup- und Restore-Pläne sowie Disaster-Recovery liegen in der Verantwortung zentraler DBA-Teams.
3. **Bring Your Own Database (BYODB):** Unternehmen möchten ServiceAnker wahlweise direkt bei der Erstinstallation gegen eine bestehende Datenbank ausrollen oder zu einem späteren Zeitpunkt unterbrechungsarm von der lokalen Docker-Datenbank auf das Unternehmens-RDBMS umziehen.
4. **Maximale Transparenz für DBAs:** Datenbankadministratoren verlangen volle Einsicht in alle DDL-Statements (Tabellen, Indizes, Foreign Keys, Datentypen) im nativen Dialekt ihres Systems vor der Ausführung.

### User Stories
* **Als Systemadministrator / IT-Architekt** möchte ich beim Setup von ServiceAnker entscheiden können, ob die integrierte Docker-Datenbank genutzt wird oder ein vorhandener Microsoft SQL Server / PostgreSQL-Server angebunden werden soll.
* **Als Datenbankadministrator (DBA)** möchte ich native DDL-Migrationsskripte im Vorfeld einsehen und bei Bedarf manuell freigeben oder ausführen können.
* **Als Administrator** möchte ich im laufenden Betrieb über die WebGUI (Systemeinstellungen) den Verbindungsstatus überwachen und bei Bedarf einen geführten Umzug (Migration) von der lokalen Docker-DB auf eine externe Unternehmens-Datenbank anstoßen können.
* **Als Melder / Agent** möchte ich während einer geplanten Datenbankmigration über einen Wartungsbildschirm informiert werden, sodass zu keinem Zeitpunkt Daten verloren gehen oder inkonsistent werden.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Relevante Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Datenbank-Diagnose einsehen, Verbindungstests ausführen, Live-Migration starten | `admin.system`, `admin.database.manage` |
| **Revisor** | Lesender Prüfpfad: Vollständige Audit-Trail-Protokollierung von Konfigurations- und Migrationsschritten | `audit.view` |
| **Teamlead / Agent / Requester** | Keine administrativen Rechte. Werden während eines aktiven Migrationsvorgangs transparent in den Wartungsmodus geleitet | – |

---

## 3. Architektur & Kernkomponenten

```mermaid
flowchart TD
    subgraph Host [Host / Deployment]
        DEPLOY["deploy.sh / deploy.ps1 (Wizard)"]
        ENV[".env (DB_DRIVER, DB_HOST, DB_PORT...)"]
    end

    subgraph Compose [Docker Compose]
        C_APP["serviceanker_app (PHP 8.4)"]
        C_WORKER["serviceanker_worker"]
        C_DB["serviceanker_db (MySQL, profiles: local-db)"]
    end

    subgraph Runtime [PHP Runtime & Treiber]
        DRV_MYSQL["pdo_mysql"]
        DRV_SQLSRV["pdo_sqlsrv / msodbcsql18"]
        DRV_PGSQL["pdo_pgsql / libpq"]
        DB_CLASS["App\\Core\\Database (DSN Factory)"]
    end

    subgraph Repos [Abstraktionsschicht & Migration]
        MIG["cli/migrate.php (Dialekt-Auswahl)"]
        M_MY["database/migrations/mysql/"]
        M_MS["database/migrations/sqlsrv/"]
        M_PG["database/migrations/pgsql/"]
        REPO["App\\Repositories\\* (ANSI-SQL / Offset-Fetch)"]
    end

    subgraph GUI [WebGUI Admin & Migration-Wizard]
        SYS_SETTINGS["SystemSettingsController (Diagnose)"]
        MIG_SERVICE["DatabaseMigrationService (ETL & Chunking)"]
        API_MIG["DatabaseMigrationApiController"]
    end

    DEPLOY --> ENV
    ENV --> C_APP
    ENV --> C_WORKER
    ENV -. Profile aktiv .-> C_DB
    C_APP --> DB_CLASS
    DRV_MYSQL --> DB_CLASS
    DRV_SQLSRV --> DB_CLASS
    DRV_PGSQL --> DB_CLASS
    DB_CLASS --> MIG
    MIG --> M_MY
    MIG --> M_MS
    MIG --> M_PG
    DB_CLASS --> REPO
    SYS_SETTINGS --> DB_CLASS
    API_MIG --> MIG_SERVICE
    MIG_SERVICE --> DB_CLASS
```

---

## 4. Technische Spezifikation

### 4.1. PHP-Runtime & Dockerfile
Im [`Dockerfile`](../../Dockerfile) werden die freien Treiber für MySQL/MariaDB und PostgreSQL standardmäßig integriert; der proprietäre MS-SQL-Treiber ist als explizites Opt-in ausgelegt (100 % FOSS-Basis-Image):
* **MySQL / MariaDB:** `pdo_mysql` (standardmäßig aktiv).
* **PostgreSQL:** Installation von `libpq-dev` und `docker-php-ext-install pdo_pgsql` (standardmäßig aktiv).
* **Microsoft SQL Server (Opt-in):** Nur wenn beim eigenen Build explizit `INSTALL_MSSQL=true` und `ACCEPT_MSSQL_EULA=Y` übergeben werden (Zustimmung zur Microsoft ODBC Driver 18 EULA), werden `msodbcsql18`, `unixodbc`, `unixodbc-dev` sowie `sqlsrv` und `pdo_sqlsrv` via PECL installiert.

### 4.2. Docker Compose & Profiles
In [`docker-compose.yml`](../../docker-compose.yml):
* Der Dienst `db` wird mit `profiles: ["local-db"]` versehen.
* Standardmäßig ist in [`.env.example`](../../.env.example) `COMPOSE_PROFILES=local-db` gesetzt.
* Bei Verwendung einer externen Datenbank wird `COMPOSE_PROFILES=` geleert; Docker startet den MySQL-Container gar nicht erst.
* `depends_on` in `app` und `worker` wird so angepasst, dass die Abhängigkeit an das Profil gebunden ist oder der Entrypoint einen TCP-Socket-Check auf den konfigurierten `DB_HOST:DB_PORT` durchführt.

### 4.3. Umgebungsvariablen ([`.env.example`](../../.env.example))
```dotenv
# Datenbank-Verbindung
# Gültige Treiber: 'mysql' (Standard), 'sqlsrv' (MS-SQL), 'pgsql' (PostgreSQL)
DB_DRIVER=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=serviceanker
DB_USERNAME=serviceanker_user
DB_PASSWORD=secret_password

# Spezifische Optionen für Microsoft SQL Server (sqlsrv)
INSTALL_MSSQL=false
ACCEPT_MSSQL_EULA=N
DB_TRUST_SERVER_CERTIFICATE=true
DB_ENCRYPT=true

# Spezifische Optionen für PostgreSQL (pgsql)
DB_SSL_MODE=prefer
```

### 4.4. Transparente DDL-Migrationsstruktur
Vollständige Trennung nativer DDL-Dateien in Unterverzeichnissen:
* `database/migrations/mysql/*.sql` (MySQL 8.x / MariaDB)
* `database/migrations/sqlsrv/*.sql` (T-SQL für SQL Server 2017+)
* `database/migrations/pgsql/*.sql` (PostgreSQL 14+)

Der Migration-Runner [`cli/migrate.php`](../../cli/migrate.php) wählt anhand von `DB_DRIVER` automatisch das korrekte Verzeichnis. Die Tabelle `schema_migrations` wird dialektspezifisch angelegt.

### 4.5. ANSI-SQL Standardisierung in Repositories
Um Quellcode-Duplizierung in Repositories zu vermeiden, nutzen alle Abfragen standardkonforme SQL-Syntax:
1. **Identifier-Quoting:** Bei MS-SQL sorgt `SET QUOTED_IDENTIFIER ON` dafür, dass doppelte Anführungszeichen `"table"."column"` wie im ANSI-Standard interpretiert werden. In MySQL wird dies durch `SET sql_mode = 'ANSI_QUOTES'` bzw. strikte Feldnamen ohne Backticks ermöglicht.
2. **Pagination:** Verwendung des ANSI-Standards:
   ```sql
   ORDER BY id ASC
   OFFSET :offset ROWS
   FETCH NEXT :limit ROWS ONLY
   ```
   (Wird von MySQL 8.0+, MS-SQL 2012+ und PostgreSQL nativ unterstützt).
3. **Datums- und Zeitberechnungen:** Gemäß Architekturregel 6 werden Zeitfenster und Stichtage in PHP auf Basis von `DateTimeImmutable` und UTC errechnet und als Parameter übergeben, statt proprietäre Funktionen (`DATE_SUB`, `DATEADD`) in SQL zu nutzen.

---

## 5. WebGUI-Migrationsassistent & ETL-Transfer

Unter *Administration $\rightarrow$ Systemeinstellungen $\rightarrow$ Datenbank* wird ein interaktiver Migrations-Assistent bereitgestellt:

### Ablauf der Live-Migration:
1. **Schritt 1 – Verbindungstest:**
   * Eingabe der Ziel-Verbindungsdaten im Modal.
   * `POST /api/admin/database/test-connection` prüft DSN-Konnektivität, Authentifizierung und DDL-Rechte (`CREATE TABLE`).
2. **Schritt 2 – Wartungsmodus (Maintenance Mode):**
   * Das System aktiviert automatisch den Wartungsmodus (`app/storage/maintenance.flag`), sodass keine neuen Tickets oder Änderungen eingehen können.
3. **Schritt 3 – Schema-Erstellung:**
   * Ausführung der DDL-Dateien des Ziel-Treibers auf der neuen Datenbank.
4. **Schritt 4 – Chunked Data Transfer (ETL):**
   * Tabellenweise Datenübertragung in Batches (z. B. 500 Zeilen pro Chunk via AJAX-Loop) unter Berücksichtigung von Fremdschlüssel-Abhängigkeiten.
   * Anzeige des Fortschritts in Echtzeit (Prozentbalken, aktuelle Tabelle, kopierte Datensätze).
5. **Schritt 5 – Validierung & Umschaltung:**
   * Abgleich der Zeilenzahlen (`COUNT(*)`) zwischen Quell- und Zieltabelle.
   * Automatisches Umschreiben der `.env`-Datei auf die neue Konfiguration.
   * Deaktivierung des Wartungsmodus.
   * Dokumentation im Audit-Log (`action: database.migrated`).

---

## 6. Deployment-Skripte ([`deploy.sh`](../../deploy.sh) & [`deploy.ps1`](../../deploy.ps1))

Erweiterung des interaktiven Pre-Flight-Checks:
```text
====================================================================
               Datenbank-Konfiguration für ServiceAnker
====================================================================
 [1] Integrierte Docker-Datenbank (MySQL 8.4) verwenden [Standard]
 [2] Externe Unternehmens-Datenbank anbinden (MS-SQL, PostgreSQL, MySQL)
--------------------------------------------------------------------
Deine Auswahl [1]: 2

Wähle das Datenbanksystem:
 [1] Microsoft SQL Server (T-SQL / sqlsrv)
 [2] PostgreSQL
 [3] Externes MySQL / MariaDB

Host / IP-Adresse: sqlserver.corp.local
Port [1433]: 1433
Datenbankname [serviceanker]: serviceanker_prod
Benutzername: sa_serviceanker
Passwort: **********
Server-Zertifikat vertrauen (Self-Signed / Internal CA)? [J/n]: J
```

---

## 7. Abnahmekriterien & Testfälle

- [x] **Dockerfile:** Multi-Treiber-Build baut erfolgreich (`pdo_mysql` und `pdo_pgsql` standardmäßig; `pdo_sqlsrv` bei Opt-in mit `INSTALL_MSSQL=true` und `ACCEPT_MSSQL_EULA=Y`).
- [x] **Verbindungs-Factory:** [`App\Core\Database::getConnection()`](../../app/Core/Database.php) baut erfolgreich Verbindungen zu MySQL, MS-SQL und PostgreSQL auf.
- [x] **Migrations-Runner:** [`cli/migrate.php`](../../cli/migrate.php) führt DDLs dialektabhängig fehlerfrei aus.
- [x] **ANSI-Pagination:** Pagination in Ticket-, Audit- und CMDB-Listen funktioniert auf allen drei Datenbanksystemen.
- [x] **WebGUI-Verbindungstest:** Validiert Zugangsdaten und gibt präzise Fehlermeldungen bei Verbindungsproblemen zurück.
- [x] **ETL-Migrationsassistent:** Überträgt einen vollen Datensatz verlustfrei von Quell-DB nach Ziel-DB inklusive Fremdschlüssel-Integrität.
- [x] **Deployment-Skripte:** `deploy.sh` und `deploy.ps1` unterstützen sowohl lokale als auch externe Konfigurationen fehlerfrei.
- [x] **Audit-Trail:** Jeder DB-Wechsel wird revisionssicher im Audit-Log erfasst.
